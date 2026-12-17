<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Form to configure and apply a course template inside a Moodle course.
 *
 * @package    local_coursedesignfree
 * @copyright  2026 Carlos Zevallos
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_coursedesignfree\form;

use context_course;
use context_user;
use local_coursedesignfree\template_manager;
use moodleform;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Moodle form for applying a course template.
 */
class apply_form extends moodleform {
    /**
     * Form definition.
     *
     * @return void
     */
    protected function definition(): void {
        $mform = $this->_form;
        $course = $this->_customdata['course'];
        $templates = $this->_customdata['templates'] ?? [];
        $selectedtemplate = $this->_customdata['selectedtemplate'];
        $hasexisting = !empty($this->_customdata['hasexisting']);
        $teachers = $this->_customdata['teachers'] ?? [];
        $hasmultipleteachers = !empty($this->_customdata['hasmultipleteachers']);
        $aiavailable = (!$hasmultipleteachers && !empty($this->_customdata['aiavailable']));
        $availableformats = $this->_customdata['availableformats'] ?? ['onetopic' => false, 'tiles' => false];
        $coursecontext = context_course::instance($course->id);

        $mform->addElement('hidden', 'id', $course->id);
        $mform->setType('id', PARAM_INT);

        // Optional saved template selector if templates exist.
        if (!empty($templates)) {
            $mform->addElement('header', 'templateselectionhdr', get_string('selecttemplateheader', 'local_coursedesignfree'));
            $options = [];
            foreach ($templates as $tpl) {
                $label = format_string($tpl->name);
                if (!empty($tpl->isdefault)) {
                    $label .= ' (' . get_string('defaultbadge', 'local_coursedesignfree') . ')';
                }
                $options[$tpl->id] = $label;
            }
            $mform->addElement('select', 'templateid', get_string('savedtemplate', 'local_coursedesignfree'), $options, [
                'data-coursedesignfree-selector' => '1',
            ]);
            $mform->setDefault('templateid', $selectedtemplate->id ?? 0);
            $mform->addHelpButton('templateid', 'savedtemplate', 'local_coursedesignfree');
        } else {
            $mform->addElement('hidden', 'templateid', 0);
            $mform->setType('templateid', PARAM_INT);
        }

        // Section structure configuration:
        // - Single teacher: Por semanas (17) o Por unidades.
        // - Multiple teachers (>1): ONLY Pestaña o Mosaico.
        $mform->addElement('header', 'structurehdr', get_string('structureheader', 'local_coursedesignfree'));

        if ($hasmultipleteachers) {
            $teachernames = array_map(static function ($t) {
                return s($t->fullname);
            }, $teachers);
            $mform->addElement(
                'static',
                'multipleteachersnotice',
                get_string('multipleteacherslabel', 'local_coursedesignfree'),
                '<div class="alert alert-success mb-0">'
                . get_string('multipleteachersdesc', 'local_coursedesignfree', (object) [
                    'count' => count($teachers),
                    'names' => implode(', ', $teachernames),
                ])
                . '</div>'
            );

            $structureoptions = [
                template_manager::STRUCTURE_TABS => get_string('structuretabs', 'local_coursedesignfree'),
                template_manager::STRUCTURE_TILES => get_string('structuretiles', 'local_coursedesignfree'),
            ];
            $defaultstructure = $this->_customdata['defaultmultistructure'] ?? template_manager::STRUCTURE_TABS;
        } else {
            $structureoptions = [
                template_manager::STRUCTURE_WEEKS => get_string('structureweeks', 'local_coursedesignfree'),
                template_manager::STRUCTURE_UNITS => get_string('structureunits', 'local_coursedesignfree'),
            ];
            $defaultstructure = $selectedtemplate->structuretype ?? template_manager::STRUCTURE_WEEKS;
        }

        $mform->addElement('select', 'structuretype', get_string('structuretype', 'local_coursedesignfree'), $structureoptions);
        $mform->setDefault('structuretype', $defaultstructure);
        $mform->addHelpButton('structuretype', 'structuretype', 'local_coursedesignfree');

        if ($hasmultipleteachers) {
            $tabsengine = !empty($availableformats['onetopic'])
                ? get_string('engine_onetopic', 'local_coursedesignfree')
                : get_string('engine_builtin_tabs', 'local_coursedesignfree');
            $mform->addElement(
                'static',
                'tabsinfo',
                get_string('tabsautocreatedlabel', 'local_coursedesignfree'),
                '<div class="alert alert-info mb-0">'
                . get_string('tabsautocreateddesc', 'local_coursedesignfree', (object) [
                    'count' => count($teachers),
                    'weeks' => template_manager::DEFAULT_WEEKS,
                    'engine' => $tabsengine,
                ])
                . '</div>'
            );
            $mform->hideIf('tabsinfo', 'structuretype', 'neq', template_manager::STRUCTURE_TABS);

            $tilesengine = get_string('engine_builtin_tiles', 'local_coursedesignfree');
            $mform->addElement(
                'static',
                'tilesinfo',
                get_string('tilesautocreatedlabel', 'local_coursedesignfree'),
                '<div class="alert alert-info mb-0">'
                . get_string('tilesautocreateddesc', 'local_coursedesignfree', (object) [
                    'count' => count($teachers),
                    'weeks' => template_manager::DEFAULT_WEEKS,
                    'engine' => $tilesengine,
                ])
                . '</div>'
            );
            $mform->hideIf('tilesinfo', 'structuretype', 'neq', template_manager::STRUCTURE_TILES);

            // Second selector inside Pestaña/Mosaico: Por semanas (17 automáticas) o Por unidades (4 por defecto).
            $suboptions = [
                template_manager::STRUCTURE_WEEKS => get_string('structureweeks', 'local_coursedesignfree'),
                template_manager::STRUCTURE_UNITS => get_string(
                    'structureunitsdefault',
                    'local_coursedesignfree',
                    template_manager::DEFAULT_UNITS
                ),
            ];
            $mform->addElement(
                'select',
                'substructuretype',
                get_string('substructuretype', 'local_coursedesignfree'),
                $suboptions
            );
            $mform->setDefault('substructuretype', $this->_customdata['defaultsubstructure'] ?? template_manager::STRUCTURE_WEEKS);
            $mform->addHelpButton('substructuretype', 'substructuretype', 'local_coursedesignfree');

            $mform->addElement(
                'static',
                'multiweeksinfo',
                get_string('weeksautocreatedlabel', 'local_coursedesignfree'),
                '<div class="alert alert-info mb-0">'
                . get_string('multiweeksautocreateddesc', 'local_coursedesignfree', template_manager::DEFAULT_WEEKS)
                . '</div>'
            );
            $mform->hideIf('multiweeksinfo', 'substructuretype', 'neq', template_manager::STRUCTURE_WEEKS);

            $mform->addElement('text', 'unitcount', get_string('unitcount', 'local_coursedesignfree'), ['size' => 4]);
            $mform->setType('unitcount', PARAM_INT);
            $mform->setDefault('unitcount', $this->_customdata['defaultunitcount'] ?? template_manager::DEFAULT_UNITS);
            $mform->addHelpButton('unitcount', 'unitcount', 'local_coursedesignfree');
            $mform->hideIf('unitcount', 'substructuretype', 'neq', template_manager::STRUCTURE_UNITS);
        } else {
            $mform->addElement(
                'static',
                'weeksinfo',
                get_string('weeksautocreatedlabel', 'local_coursedesignfree'),
                '<div class="alert alert-info mb-0">'
                . get_string('weeksautocreateddesc', 'local_coursedesignfree', template_manager::DEFAULT_WEEKS)
                . '</div>'
            );
            $mform->hideIf('weeksinfo', 'structuretype', 'neq', template_manager::STRUCTURE_WEEKS);

            $mform->addElement('advcheckbox', 'nameweeks', get_string('nameweeks', 'local_coursedesignfree'));
            $mform->setDefault('nameweeks', 1);
            $mform->addHelpButton('nameweeks', 'nameweeks', 'local_coursedesignfree');
            $mform->hideIf('nameweeks', 'structuretype', 'neq', template_manager::STRUCTURE_WEEKS);

            $mform->addElement('text', 'unitcount', get_string('unitcount', 'local_coursedesignfree'), ['size' => 4]);
            $mform->setType('unitcount', PARAM_INT);
            $mform->setDefault('unitcount', $selectedtemplate->unitcount ?? template_manager::DEFAULT_UNITS);
            $mform->addHelpButton('unitcount', 'unitcount', 'local_coursedesignfree');
            $mform->hideIf('unitcount', 'structuretype', 'neq', template_manager::STRUCTURE_UNITS);
        }

        // Item 1: Editable "Bienvenidos al curso" announcement with institutional and school logo boxes.
        $mform->addElement('header', 'welcomehdr', get_string('welcomeheader', 'local_coursedesignfree'));

        if (template_manager::are_logos_enabled()) {
            $previewboxstyle = 'width: 140px; height: 90px; background: #fff; border: 2px dashed #6c9bd2; '
                . 'border-radius: 6px; padding: 6px; display: flex; align-items: center; justify-content: center; '
                . 'text-align: center;';
            $mform->addElement(
                'static',
                'welcomelogopreview',
                get_string('welcomelogoslayout', 'local_coursedesignfree'),
                '<div class="local-cdf-form-logo-preview p-3 bg-light border rounded">'
                . '<div class="d-flex justify-content-between align-items-center mb-2" style="gap: 1rem;">'
                . '<div class="local-cdf-logo-box" style="' . $previewboxstyle . '">'
                . '<span class="small text-muted">' . s(get_string('addinstitutionallogo', 'local_coursedesignfree')) . '</span>'
                . '</div>'
                . '<div class="local-cdf-logo-box" style="' . $previewboxstyle . '">'
                . '<span class="small text-muted">' . s(get_string('addschoollogo', 'local_coursedesignfree')) . '</span>'
                . '</div>'
                . '</div>'
                . '<div class="text-center small text-muted">'
                . s(get_string('welcomelogoslayoutdesc', 'local_coursedesignfree'))
                . '</div>'
                . '</div>'
            );

            $logofileoptions = [
                'subdirs' => 0,
                'maxbytes' => $course->maxbytes ?? 0,
                'maxfiles' => 1,
                'accepted_types' => ['web_image'],
            ];
            $mform->addElement(
                'filemanager',
                'logoinstitutional',
                get_string('logoinstitutional', 'local_coursedesignfree'),
                null,
                $logofileoptions
            );
            $mform->addHelpButton('logoinstitutional', 'logoinstitutional', 'local_coursedesignfree');

            $mform->addElement(
                'filemanager',
                'logoschool',
                get_string('logoschool', 'local_coursedesignfree'),
                null,
                $logofileoptions
            );
            $mform->addHelpButton('logoschool', 'logoschool', 'local_coursedesignfree');
        }

        $mform->addElement('text', 'welcometitle', get_string('welcometitle', 'local_coursedesignfree'), ['size' => 60]);
        $mform->setType('welcometitle', PARAM_TEXT);
        $mform->addRule('welcometitle', get_string('required'), 'required', null, 'client');
        $mform->setDefault(
            'welcometitle',
            $selectedtemplate->welcometitle ?? get_string('defaultwelcometitle', 'local_coursedesignfree')
        );

        $editoroptions = [
            'maxfiles' => EDITOR_UNLIMITED_FILES,
            'maxbytes' => $course->maxbytes ?? 0,
            'trusttext' => false,
            'context' => $coursecontext,
            'noclean' => true,
        ];
        $mform->addElement(
            'editor',
            'welcomecontent_editor',
            get_string('welcomecontent', 'local_coursedesignfree'),
            ['rows' => 8],
            $editoroptions
        );
        $mform->setType('welcomecontent_editor', PARAM_RAW);
        $mform->addHelpButton('welcomecontent_editor', 'welcomecontent', 'local_coursedesignfree');

        // Item 2: "Sílabo" file resource.
        $mform->addElement('header', 'syllabushdr', get_string('syllabusheader', 'local_coursedesignfree'));

        $mform->addElement('text', 'syllabustitle', get_string('syllabustitle', 'local_coursedesignfree'), ['size' => 60]);
        $mform->setType('syllabustitle', PARAM_TEXT);
        $mform->addRule('syllabustitle', get_string('required'), 'required', null, 'client');
        $mform->setDefault(
            'syllabustitle',
            $selectedtemplate->syllabustitle ?? get_string('defaultsyllabustitle', 'local_coursedesignfree')
        );

        $mform->addElement(
            'textarea',
            'syllabusintro',
            get_string('syllabusintro', 'local_coursedesignfree'),
            ['rows' => 3, 'cols' => 60]
        );
        $mform->setType('syllabusintro', PARAM_RAW);
        $mform->setDefault(
            'syllabusintro',
            strip_tags((string) ($selectedtemplate->syllabusintro ?? get_string('defaultsyllabusintro', 'local_coursedesignfree')))
        );

        $filemanageroptions = [
            'subdirs' => 0,
            'maxbytes' => $course->maxbytes ?? 0,
            'maxfiles' => 1,
            'accepted_types' => '*',
        ];
        $mform->addElement(
            'filemanager',
            'syllabusfile',
            get_string('syllabusfile', 'local_coursedesignfree'),
            null,
            $filemanageroptions
        );
        $mform->addRule('syllabusfile', get_string('errorsyllabusrequired', 'local_coursedesignfree'), 'required', null, 'client');
        $mform->addHelpButton('syllabusfile', 'syllabusfile', 'local_coursedesignfree');

        if ($aiavailable) {
            $mform->addElement(
                'static',
                'aicoursehint',
                get_string('aicoursebuilderlabel', 'local_coursedesignfree'),
                '<div class="alert alert-success mb-0">'
                . get_string('aicoursebuilderdesc', 'local_coursedesignfree')
                . '</div>'
            );
            $mform->addElement(
                'submit',
                'createwithai',
                get_string('createcoursewithai', 'local_coursedesignfree'),
                ['class' => 'btn btn-success local-cdf-ai-btn']
            );
        }

        if ($hasexisting) {
            $mform->addElement('header', 'existinghdr', get_string('existingheader', 'local_coursedesignfree'));
            $existingoptions = [
                'update' => get_string('existingactionupdate', 'local_coursedesignfree'),
                'append' => get_string('existingactionappend', 'local_coursedesignfree'),
            ];
            $mform->addElement(
                'select',
                'existingaction',
                get_string('existingaction', 'local_coursedesignfree'),
                $existingoptions
            );
            $mform->setDefault('existingaction', 'update');
        } else {
            $mform->addElement('hidden', 'existingaction', 'update');
            $mform->setType('existingaction', PARAM_ALPHA);
        }

        $this->add_action_buttons(true, get_string('applytemplatebtn', 'local_coursedesignfree'));
    }

    /**
     * Validates unit count and mandatory syllabus upload across all formats.
     *
     * @param array $data Form data.
     * @param array $files Uploaded files.
     * @return array Validation errors.
     */
    public function validation($data, $files): array {
        global $USER;

        $errors = parent::validation($data, $files);
        $hasmultipleteachers = !empty($this->_customdata['hasmultipleteachers']);
        $structuretype = (string) ($data['structuretype'] ?? '');
        $substructuretype = (string) ($data['substructuretype'] ?? template_manager::STRUCTURE_WEEKS);

        if ($hasmultipleteachers) {
            if ($structuretype !== template_manager::STRUCTURE_TABS
                && $structuretype !== template_manager::STRUCTURE_TILES) {
                $errors['structuretype'] = get_string('required');
            }
            if ($substructuretype !== template_manager::STRUCTURE_WEEKS
                && $substructuretype !== template_manager::STRUCTURE_UNITS) {
                $errors['substructuretype'] = get_string('required');
            }
            if ($substructuretype === template_manager::STRUCTURE_UNITS) {
                $unitcount = (int) ($data['unitcount'] ?? 0);
                if ($unitcount < 1 || $unitcount > 30) {
                    $errors['unitcount'] = get_string('errorunitcount', 'local_coursedesignfree');
                }
            }
        } else if ($structuretype === template_manager::STRUCTURE_UNITS) {
            $unitcount = (int) ($data['unitcount'] ?? 0);
            if ($unitcount < 1 || $unitcount > 30) {
                $errors['unitcount'] = get_string('errorunitcount', 'local_coursedesignfree');
            }
        }

        if (trim((string) ($data['welcomecontent_editor']['text'] ?? '')) === '') {
            $errors['welcomecontent_editor'] = get_string('required');
        }

        $draftitemid = (int) ($data['syllabusfile'] ?? 0);
        $hasfile = false;
        if ($draftitemid > 0 && !empty($USER->id)) {
            $fs = get_file_storage();
            $usercontext = context_user::instance($USER->id);
            $draftfiles = $fs->get_area_files($usercontext->id, 'user', 'draft', $draftitemid, 'id', false);
            $hasfile = !empty($draftfiles);
        }
        if (!$hasfile) {
            $errors['syllabusfile'] = get_string('errorsyllabusrequired', 'local_coursedesignfree');
        }

        return $errors;
    }
}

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
 * Page for applying a course template inside a Moodle course.
 *
 * @package    local_coursedesignfree
 * @copyright  2026 Carlos Zevallos
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_coursedesignfree\form\apply_form;
use local_coursedesignfree\template_manager;

$courseid = required_param('id', PARAM_INT);
$templateid = optional_param('templateid', 0, PARAM_INT);

$course = get_course($courseid);
require_login($course);

$context = context_course::instance($course->id);
require_capability('local/coursedesignfree:apply', $context);

$pageurl = new moodle_url('/local/coursedesignfree/apply.php', ['id' => $course->id]);
if ($templateid > 0) {
    $pageurl->param('templateid', $templateid);
}

$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('applypagetitle', 'local_coursedesignfree', format_string($course->shortname)));
$PAGE->set_heading(format_string($course->fullname));

$templates = template_manager::get_templates();
$selectedtemplate = null;
if ($templateid > 0) {
    $selectedtemplate = template_manager::get_template($templateid);
}
if (!$selectedtemplate) {
    $selectedtemplate = template_manager::get_default_template();
}

$teachers = template_manager::get_course_teachers($course);
$hasmultipleteachers = count($teachers) > 1;
$availableformats = template_manager::get_available_formats();
$existinglayout = template_manager::get_course_layout((int) $course->id);
$defaultmultistructure = ($existinglayout && $existinglayout->displaymode === template_manager::STRUCTURE_TILES)
    ? template_manager::STRUCTURE_TILES
    : template_manager::STRUCTURE_TABS;
$defaultsubstructure = template_manager::STRUCTURE_WEEKS;
$defaultmultiunitcount = template_manager::DEFAULT_UNITS;
if ($existinglayout && !empty($existinglayout->layoutjson)) {
    $decodedgroups = json_decode((string) $existinglayout->layoutjson, true);
    if (is_array($decodedgroups) && !empty($decodedgroups[0]['substructuretype'])) {
        $defaultsubstructure = ($decodedgroups[0]['substructuretype'] === template_manager::STRUCTURE_UNITS)
            ? template_manager::STRUCTURE_UNITS
            : template_manager::STRUCTURE_WEEKS;
        if ($defaultsubstructure === template_manager::STRUCTURE_UNITS && !empty($decodedgroups[0]['childcount'])) {
            $defaultmultiunitcount = (int) $decodedgroups[0]['childcount'];
        }
    }
}

$hasexisting = false;
if (!($course->format === 'tiles' && !class_exists('Mustache_Engine'))) {
    [$existingwelcome0, $existingsyllabus0] = template_manager::find_existing_section_items(
        $course,
        0,
        (string) $selectedtemplate->welcometitle,
        (string) $selectedtemplate->syllabustitle
    );
    [$existingwelcome1, $existingsyllabus1] = template_manager::find_existing_section_items(
        $course,
        1,
        (string) $selectedtemplate->welcometitle,
        (string) $selectedtemplate->syllabustitle
    );
    $hasexisting = ($existingwelcome0 !== null || $existingsyllabus0 !== null
        || $existingwelcome1 !== null || $existingsyllabus1 !== null);
}

$customdata = [
    'course' => $course,
    'templates' => $templates,
    'selectedtemplate' => $selectedtemplate,
    'hasexisting' => $hasexisting,
    'teachers' => $teachers,
    'hasmultipleteachers' => $hasmultipleteachers,
    'availableformats' => $availableformats,
    'defaultmultistructure' => $defaultmultistructure,
    'defaultsubstructure' => $defaultsubstructure,
    'defaultunitcount' => $defaultmultiunitcount,
];

$mform = new apply_form(null, $customdata);
$courseurl = new moodle_url('/course/view.php', ['id' => $course->id]);

if ($mform->is_cancelled()) {
    redirect($courseurl);
}

if ($data = $mform->get_data()) {
    $syllabusintro = trim((string) ($data->syllabusintro ?? ''));
    $syllabusintrohtml = $syllabusintro !== ''
        ? '<p>' . nl2br(s($syllabusintro)) . '</p>'
        : '';

    $result = template_manager::apply_to_course($course, [
        'structuretype' => $data->structuretype,
        'substructuretype' => $data->substructuretype ?? template_manager::STRUCTURE_WEEKS,
        'unitcount' => $data->unitcount ?? template_manager::DEFAULT_UNITS,
        'nameweeks' => $data->nameweeks ?? 1,
        'welcometitle' => $data->welcometitle,
        'welcomecontent' => $data->welcomecontent_editor['text'] ?? '',
        'welcomecontentformat' => $data->welcomecontent_editor['format'] ?? FORMAT_HTML,
        'welcomeitemid' => $data->welcomecontent_editor['itemid'] ?? 0,
        'instlogodraftitemid' => $data->logoinstitutional ?? 0,
        'schoollogodraftitemid' => $data->logoschool ?? 0,
        'syllabustitle' => $data->syllabustitle,
        'syllabusintro' => $syllabusintrohtml,
        'syllabusdraftitemid' => $data->syllabusfile ?? 0,
        'existingaction' => $data->existingaction ?? 'update',
    ]);

    if ($result['structuretype'] === template_manager::STRUCTURE_TABS) {
        $childdesc = (($result['substructuretype'] ?? template_manager::STRUCTURE_WEEKS) === template_manager::STRUCTURE_UNITS)
            ? get_string('appliedunitsmsg', 'local_coursedesignfree', $result['childcount'])
            : get_string('appliedweeksmsg', 'local_coursedesignfree', $result['childcount']);
        $successmsg = get_string('appliedtabsmsg', 'local_coursedesignfree', (object) [
            'teachers' => $result['teachers'],
            'children' => $childdesc,
        ]);
    } else if ($result['structuretype'] === template_manager::STRUCTURE_TILES) {
        $childdesc = (($result['substructuretype'] ?? template_manager::STRUCTURE_WEEKS) === template_manager::STRUCTURE_UNITS)
            ? get_string('appliedunitsmsg', 'local_coursedesignfree', $result['childcount'])
            : get_string('appliedweeksmsg', 'local_coursedesignfree', $result['childcount']);
        $successmsg = get_string('appliedtilesmsg', 'local_coursedesignfree', (object) [
            'teachers' => $result['teachers'],
            'children' => $childdesc,
        ]);
    } else {
        $structuremsg = ($result['structuretype'] === template_manager::STRUCTURE_WEEKS)
            ? get_string('appliedweeksmsg', 'local_coursedesignfree', $result['sections'])
            : get_string('appliedunitsmsg', 'local_coursedesignfree', $result['sections']);
        $successmsg = get_string('templateappliedsuccess', 'local_coursedesignfree', $structuremsg);
    }

    redirect(
        $courseurl,
        $successmsg,
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$draftitemid = file_get_submitted_draft_itemid('syllabusfile');
if (!$draftitemid) {
    $draftitemid = file_get_unused_draft_itemid();
}
template_manager::prepare_existing_syllabus_draft(
    $course,
    $draftitemid,
    (string) $selectedtemplate->syllabustitle
);

$instdraftid = 0;
$schooldraftid = 0;
if (template_manager::are_logos_enabled()) {
    $instdraftid = file_get_submitted_draft_itemid('logoinstitutional');
    if (!$instdraftid) {
        $instdraftid = file_get_unused_draft_itemid();
    }
    $schooldraftid = file_get_submitted_draft_itemid('logoschool');
    if (!$schooldraftid) {
        $schooldraftid = file_get_unused_draft_itemid();
    }
    template_manager::prepare_welcome_logo_drafts(
        $course,
        $instdraftid,
        $schooldraftid,
        (string) $selectedtemplate->welcometitle
    );
}

$defaultstructure = $hasmultipleteachers
    ? $defaultmultistructure
    : ($selectedtemplate->structuretype ?? template_manager::STRUCTURE_WEEKS);

$defaultdata = (object) [
    'id' => $course->id,
    'templateid' => $selectedtemplate->id ?? 0,
    'structuretype' => $defaultstructure,
    'substructuretype' => $defaultsubstructure,
    'unitcount' => $hasmultipleteachers
        ? $defaultmultiunitcount
        : ($selectedtemplate->unitcount ?? template_manager::DEFAULT_UNITS),
    'nameweeks' => 1,
    'welcometitle' => $selectedtemplate->welcometitle,
    'welcomecontent_editor' => [
        'text' => template_manager::extract_welcome_body_html((string) $selectedtemplate->welcomecontent),
        'format' => $selectedtemplate->welcomecontentformat ?? FORMAT_HTML,
    ],
    'logoinstitutional' => $instdraftid,
    'logoschool' => $schooldraftid,
    'syllabustitle' => $selectedtemplate->syllabustitle,
    'syllabusintro' => trim(strip_tags((string) ($selectedtemplate->syllabusintro ?? ''))),
    'syllabusfile' => $draftitemid,
    'existingaction' => 'update',
];
$mform->set_data($defaultdata);

$switchurl = new moodle_url('/local/coursedesignfree/apply.php', ['id' => $course->id]);
$PAGE->requires->js_call_amd('local_coursedesignfree/course_button', 'initTemplateSwitcher', [$switchurl->out(false)]);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('applyheading', 'local_coursedesignfree'));

if (has_capability('local/coursedesignfree:manage', context_system::instance())) {
    $manageurl = new moodle_url('/local/coursedesignfree/manage.php');
    echo html_writer::div(
        html_writer::link($manageurl, get_string('managetemplates', 'local_coursedesignfree'), [
            'class' => 'btn btn-outline-secondary btn-sm',
        ]),
        'mb-3 text-right text-end'
    );
}

echo html_writer::div(get_string('applyintro', 'local_coursedesignfree'), 'alert alert-secondary mb-4');

$mform->display();

echo $OUTPUT->footer();

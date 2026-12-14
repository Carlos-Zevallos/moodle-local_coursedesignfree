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
 * Create or edit a reusable course template.
 *
 * @package    local_coursedesignfree
 * @copyright  2026 Carlos Zevallos
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_coursedesignfree\form\template_form;
use local_coursedesignfree\template_manager;

admin_externalpage_setup('local_coursedesignfree_manage');

$id = optional_param('id', 0, PARAM_INT);
$manageurl = new moodle_url('/local/coursedesignfree/manage.php');

$template = null;
if ($id > 0) {
    $template = template_manager::get_template($id);
    if (!$template) {
        throw new moodle_exception('templatenotfound', 'local_coursedesignfree');
    }
}

$PAGE->set_url(new moodle_url('/local/coursedesignfree/edit.php', ['id' => $id]));
$PAGE->set_title($id > 0
    ? get_string('edittemplate', 'local_coursedesignfree')
    : get_string('createtemplate', 'local_coursedesignfree'));

$mform = new template_form();

if ($mform->is_cancelled()) {
    redirect($manageurl);
}

if ($data = $mform->get_data()) {
    $syllabusintro = trim((string) ($data->syllabusintro ?? ''));
    $record = (object) [
        'id' => (int) ($data->id ?? 0),
        'name' => $data->name,
        'description' => $data->description ?? '',
        'structuretype' => $data->structuretype,
        'unitcount' => $data->unitcount ?? template_manager::DEFAULT_UNITS,
        'weekcount' => template_manager::DEFAULT_WEEKS,
        'welcometitle' => $data->welcometitle,
        'welcomecontent' => $data->welcomecontent_editor['text'] ?? '',
        'welcomecontentformat' => $data->welcomecontent_editor['format'] ?? FORMAT_HTML,
        'syllabustitle' => $data->syllabustitle,
        'syllabusintro' => $syllabusintro !== '' ? '<p>' . nl2br(s($syllabusintro)) . '</p>' : '',
        'isdefault' => !empty($data->isdefault) ? 1 : 0,
    ];

    template_manager::save_template($record);
    redirect($manageurl, get_string('templatesaved', 'local_coursedesignfree'), null, \core\output\notification::NOTIFY_SUCCESS);
}

if ($template) {
    $formdata = (object) [
        'id' => $template->id,
        'name' => $template->name,
        'description' => $template->description,
        'isdefault' => $template->isdefault,
        'structuretype' => $template->structuretype,
        'unitcount' => $template->unitcount,
        'welcometitle' => $template->welcometitle,
        'welcomecontent_editor' => [
            'text' => template_manager::extract_welcome_body_html((string) $template->welcomecontent),
            'format' => $template->welcomecontentformat ?? FORMAT_HTML,
        ],
        'syllabustitle' => $template->syllabustitle,
        'syllabusintro' => trim(strip_tags((string) ($template->syllabusintro ?? ''))),
    ];
} else {
    $formdata = (object) [
        'id' => 0,
        'structuretype' => template_manager::STRUCTURE_WEEKS,
        'unitcount' => template_manager::DEFAULT_UNITS,
        'welcometitle' => get_string('defaultwelcometitle', 'local_coursedesignfree'),
        'welcomecontent_editor' => [
            'text' => template_manager::get_default_welcome_html(),
            'format' => FORMAT_HTML,
        ],
        'syllabustitle' => get_string('defaultsyllabustitle', 'local_coursedesignfree'),
        'syllabusintro' => trim(strip_tags(get_string('defaultsyllabusintro', 'local_coursedesignfree'))),
    ];
}
$mform->set_data($formdata);

echo $OUTPUT->header();
echo $OUTPUT->heading($id > 0
    ? get_string('edittemplate', 'local_coursedesignfree')
    : get_string('createtemplate', 'local_coursedesignfree'));
$mform->display();
echo $OUTPUT->footer();

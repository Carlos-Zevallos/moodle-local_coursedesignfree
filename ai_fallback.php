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
 * AJAX fallback endpoint creating a syllabus-grounded Moodle Page if YachAI skips a section.
 *
 * @package    local_coursedesignfree
 * @copyright  2026 Carlos Zevallos
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->libdir . '/resourcelib.php');

use local_coursedesignfree\ai_course_builder;
use local_coursedesignfree\template_manager;

$courseid = required_param('courseid', PARAM_INT);
$sectionnum = required_param('sectionnum', PARAM_INT);
$name = required_param('name', PARAM_TEXT);
$intro = optional_param('intro', '', PARAM_CLEANHTML);
$content = optional_param('content', '', PARAM_CLEANHTML);

$course = get_course($courseid);
require_login($course);
require_sesskey();

$context = context_course::instance($course->id);
require_capability('local/coursedesignfree:apply', $context);

header('Content-Type: application/json; charset=utf-8');

if (count(template_manager::get_course_teachers($course)) > 1) {
    http_response_code(403);
    echo json_encode([
        'ok' => false,
        'error' => get_string('erroraimultiteacherblocked', 'local_coursedesignfree'),
    ]);
    exit;
}

if ($sectionnum < 1) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid section']);
    exit;
}

$modules = $DB->get_records_menu('modules', [], '', 'name, id');
$cmid = ai_course_builder::create_section_activity($course, $sectionnum, [
    'type' => 'page',
    'name' => $name,
    'intro' => $intro,
    'content' => $content !== '' ? $content : $intro,
], $modules);

rebuild_course_cache($course->id, true);

echo json_encode([
    'ok' => !empty($cmid),
    'cmid' => (int) ($cmid ?? 0),
]);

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
 * AJAX endpoint for drag-and-drop institutional and school logo uploads on the welcome banner.
 *
 * @package    local_coursedesignfree
 * @copyright  2026 Carlos Zevallos
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../config.php');

use local_coursedesignfree\template_manager;

$courseid = required_param('courseid', PARAM_INT);
$cmid = required_param('cmid', PARAM_INT);
$slot = required_param('slot', PARAM_ALPHA);

$course = get_course($courseid);
require_login($course);
require_sesskey();

$context = context_course::instance($course->id);
require_capability('local/coursedesignfree:apply', $context);

header('Content-Type: application/json; charset=utf-8');

if (!template_manager::are_logos_enabled()) {
    http_response_code(403);
    echo json_encode([
        'ok' => false,
        'error' => get_string('errorlogosdisabled', 'local_coursedesignfree'),
    ]);
    exit;
}

// phpcs:ignore moodle.Security.NonceVerification
$uploaded = $_FILES['logo'] ?? null;
if (!is_array($uploaded)
    || ($uploaded['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
    || empty($uploaded['tmp_name'])
    || !is_uploaded_file($uploaded['tmp_name'])) {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => get_string('errorinvalidlogoimage', 'local_coursedesignfree'),
    ]);
    exit;
}

$safefilename = clean_param((string) ($uploaded['name'] ?? 'logo.png'), PARAM_FILE);

try {
    $url = template_manager::save_course_welcome_logo(
        $course,
        $cmid,
        $slot,
        $uploaded['tmp_name'],
        $safefilename
    );
    echo json_encode([
        'ok' => true,
        'url' => $url,
    ]);
} catch (\Throwable $e) {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => $e->getMessage(),
    ]);
}

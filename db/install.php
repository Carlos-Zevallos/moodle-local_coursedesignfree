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
 * Post-installation script for local_coursedesignfree.
 *
 * @package    local_coursedesignfree
 * @copyright  2026 Carlos Zevallos
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Seeds the default course template and initial configuration on plugin installation.
 *
 * @return void
 */
function xmldb_local_coursedesignfree_install(): void {
    global $DB, $USER;

    $now = time();
    if (get_config('local_coursedesignfree', 'enablelogos') === false) {
        set_config('enablelogos', 1, 'local_coursedesignfree');
    }

    if ($DB->record_exists('local_coursedesignfree', [])) {
        return;
    }

    $defaulttemplate = (object) [
        'name' => get_string('defaulttemplatename', 'local_coursedesignfree'),
        'description' => get_string('defaulttemplatedesc', 'local_coursedesignfree'),
        'structuretype' => 'weeks',
        'unitcount' => 4,
        'weekcount' => 17,
        'welcometitle' => get_string('defaultwelcometitle', 'local_coursedesignfree'),
        'welcomecontent' => \local_coursedesignfree\template_manager::get_default_welcome_html(),
        'welcomecontentformat' => FORMAT_HTML,
        'syllabustitle' => get_string('defaultsyllabustitle', 'local_coursedesignfree'),
        'syllabusintro' => get_string('defaultsyllabusintro', 'local_coursedesignfree'),
        'isdefault' => 1,
        'usermodified' => $USER->id ?? 0,
        'timecreated' => $now,
        'timemodified' => $now,
    ];

    $DB->insert_record('local_coursedesignfree', $defaulttemplate);
}

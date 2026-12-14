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
 * Privacy API provider for local_coursedesignfree.
 *
 * @package    local_coursedesignfree
 * @copyright  2026 Carlos Zevallos
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_coursedesignfree\privacy;

use context;
use context_course;
use context_system;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy Subsystem implementation for local_coursedesignfree.
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {

    /**
     * Returns metadata about user data stored by this plugin.
     *
     * @param collection $collection Metadata collection.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(
            'local_coursedesignfree',
            [
                'usermodified' => 'privacy:metadata:local_coursedesignfree:usermodified',
                'timecreated' => 'privacy:metadata:local_coursedesignfree:timecreated',
                'timemodified' => 'privacy:metadata:local_coursedesignfree:timemodified',
            ],
            'privacy:metadata:local_coursedesignfree'
        );

        $collection->add_database_table(
            'local_coursedesignfree_crs',
            [
                'courseid' => 'privacy:metadata:local_coursedesignfree_crs:courseid',
                'layoutjson' => 'privacy:metadata:local_coursedesignfree_crs:layoutjson',
                'timemodified' => 'privacy:metadata:local_coursedesignfree_crs:timemodified',
            ],
            'privacy:metadata:local_coursedesignfree_crs'
        );

        return $collection;
    }

    /**
     * Get the list of contexts containing user information for the specified user.
     *
     * @param int $userid User ID.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;

        $contextlist = new contextlist();
        if ($DB->record_exists('local_coursedesignfree', ['usermodified' => $userid])) {
            $contextlist->add_system_context();
        }

        $courselayouts = $DB->get_records('local_coursedesignfree_crs');
        foreach ($courselayouts as $layout) {
            $groups = json_decode((string) $layout->layoutjson, true);
            if (!is_array($groups)) {
                continue;
            }
            foreach ($groups as $grp) {
                if (!empty($grp['userid']) && (int) $grp['userid'] === $userid) {
                    $sql = 'SELECT ctx.id
                              FROM {context} ctx
                             WHERE ctx.contextlevel = :contextlevel
                               AND ctx.instanceid = :instanceid';
                    $contextlist->add_from_sql($sql, [
                        'contextlevel' => CONTEXT_COURSE,
                        'instanceid' => (int) $layout->courseid,
                    ]);
                    break;
                }
            }
        }

        return $contextlist;
    }

    /**
     * Get the list of users who have data within a context.
     *
     * @param userlist $userlist User list.
     * @return void
     */
    public static function get_users_in_context(userlist $userlist): void {
        global $DB;

        $context = $userlist->get_context();
        if ($context instanceof context_system) {
            $sql = 'SELECT usermodified FROM {local_coursedesignfree} WHERE usermodified > 0';
            $userlist->add_from_sql('usermodified', $sql, []);
            return;
        }

        if ($context instanceof context_course) {
            $layout = $DB->get_record('local_coursedesignfree_crs', ['courseid' => (int) $context->instanceid]);
            if ($layout && !empty($layout->layoutjson)) {
                $groups = json_decode((string) $layout->layoutjson, true);
                if (is_array($groups)) {
                    $userids = [];
                    foreach ($groups as $grp) {
                        if (!empty($grp['userid'])) {
                            $userids[] = (int) $grp['userid'];
                        }
                    }
                    if (!empty($userids)) {
                        $userlist->add_users($userids);
                    }
                }
            }
        }
    }

    /**
     * Export all user data for the specified user in the specified contexts.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;

        if ($contextlist->is_empty()) {
            return;
        }

        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel == CONTEXT_SYSTEM) {
                $records = $DB->get_records('local_coursedesignfree', ['usermodified' => $userid]);
                if (!empty($records)) {
                    $data = [];
                    foreach ($records as $record) {
                        $data[] = [
                            'name' => $record->name,
                            'structuretype' => $record->structuretype,
                            'timecreated' => transform::datetime($record->timecreated),
                            'timemodified' => transform::datetime($record->timemodified),
                        ];
                    }
                    writer::with_context($context)->export_data(
                        [get_string('pluginname', 'local_coursedesignfree')],
                        (object) ['templates' => $data]
                    );
                }
            } else if ($context->contextlevel == CONTEXT_COURSE) {
                $layout = $DB->get_record('local_coursedesignfree_crs', ['courseid' => (int) $context->instanceid]);
                if ($layout && !empty($layout->layoutjson)) {
                    $groups = json_decode((string) $layout->layoutjson, true);
                    if (is_array($groups)) {
                        $matched = [];
                        foreach ($groups as $grp) {
                            if (!empty($grp['userid']) && (int) $grp['userid'] === $userid) {
                                $matched[] = $grp;
                            }
                        }
                        if (!empty($matched)) {
                            writer::with_context($context)->export_data(
                                [get_string('pluginname', 'local_coursedesignfree')],
                                (object) [
                                    'displaymode' => $layout->displaymode,
                                    'teachergroups' => $matched,
                                    'timemodified' => transform::datetime($layout->timemodified),
                                ]
                            );
                        }
                    }
                }
            }
        }
    }

    /**
     * Delete all data for all users in the specified context.
     *
     * @param context $context Context.
     * @return void
     */
    public static function delete_data_for_all_users_in_context(context $context): void {
        global $DB;

        if ($context->contextlevel == CONTEXT_SYSTEM) {
            $DB->set_field('local_coursedesignfree', 'usermodified', 0);
        } else if ($context->contextlevel == CONTEXT_COURSE) {
            $DB->delete_records('local_coursedesignfree_crs', ['courseid' => (int) $context->instanceid]);
        }
    }

    /**
     * Delete all user data for the specified user in the specified contexts.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;

        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel == CONTEXT_SYSTEM) {
                $DB->set_field('local_coursedesignfree', 'usermodified', 0, ['usermodified' => $userid]);
            } else if ($context->contextlevel == CONTEXT_COURSE) {
                self::redact_users_in_course_layout((int) $context->instanceid, [$userid]);
            }
        }
    }

    /**
     * Delete multiple users within a single context.
     *
     * @param approved_userlist $userlist Approved userlist.
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;

        $context = $userlist->get_context();
        $userids = array_map('intval', $userlist->get_userids());
        if (empty($userids)) {
            return;
        }

        if ($context->contextlevel == CONTEXT_SYSTEM) {
            [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
            $DB->set_field_select('local_coursedesignfree', 'usermodified', 0, "usermodified $insql", $params);
        } else if ($context->contextlevel == CONTEXT_COURSE) {
            self::redact_users_in_course_layout((int) $context->instanceid, $userids);
        }
    }

    /**
     * Redacts user identifiers and names from stored course layout JSON for deleted users.
     *
     * @param int $courseid Course ID.
     * @param int[] $userids User IDs to redact.
     * @return void
     */
    protected static function redact_users_in_course_layout(int $courseid, array $userids): void {
        global $DB;

        $layout = $DB->get_record('local_coursedesignfree_crs', ['courseid' => $courseid]);
        if (!$layout || empty($layout->layoutjson)) {
            return;
        }

        $groups = json_decode((string) $layout->layoutjson, true);
        if (!is_array($groups)) {
            return;
        }

        $changed = false;
        foreach ($groups as &$grp) {
            if (!empty($grp['userid']) && in_array((int) $grp['userid'], $userids, true)) {
                $grp['userid'] = 0;
                $grp['fullname'] = get_string('deleteduser', 'moodle');
                $changed = true;
            }
        }
        unset($grp);

        if ($changed) {
            $DB->set_field(
                'local_coursedesignfree_crs',
                'layoutjson',
                json_encode($groups, JSON_UNESCAPED_UNICODE),
                ['id' => $layout->id]
            );
        }
    }
}

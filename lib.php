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
 * Navigation hooks and callbacks for local_coursedesignfree.
 *
 * @package    local_coursedesignfree
 * @copyright  2026 Carlos Zevallos
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Adds "Use template" to course navigation, injects the course button,
 * and binds drag-and-drop welcome logo boxes.
 *
 * @param navigation_node $navigation Course navigation node.
 * @param stdClass $course Course record.
 * @param context_course $context Course context.
 * @return void
 */
function local_coursedesignfree_extend_navigation_course(
    navigation_node $navigation,
    stdClass $course,
    context_course $context
): void {
    global $PAGE;

    if (!isloggedin() || isguestuser()) {
        return;
    }

    $oncourseview = isset($PAGE->course->id)
        && (int) $PAGE->course->id === (int) $course->id
        && strpos((string) $PAGE->pagetype, 'course-view-') === 0;

    // Render built-in Pestañas / Mosaicos view for multi-teacher courses when native onetopic/tiles is absent.
    if ($oncourseview && $course->format === 'topics' && !$PAGE->user_is_editing()) {
        $layout = \local_coursedesignfree\template_manager::get_course_layout((int) $course->id);
        if ($layout && empty($layout->nativeformat) && !empty($layout->layoutjson)) {
            $groups = json_decode((string) $layout->layoutjson, true);
            if (is_array($groups) && count($groups) > 1) {
                $strings = [
                    'backtotiles' => get_string('backtotiles', 'local_coursedesignfree'),
                    'allweeks' => get_string('allweeks', 'local_coursedesignfree'),
                    'allunits' => get_string('allunits', 'local_coursedesignfree'),
                    'weeklabelprefix' => get_string('weekprefix', 'local_coursedesignfree'),
                    'unitlabelprefix' => get_string('unitprefix', 'local_coursedesignfree'),
                    'tilemetaweeks' => get_string('appliedweeksmsg', 'local_coursedesignfree', '{count}'),
                    'tilemetaunits' => get_string('appliedunitsmsg', 'local_coursedesignfree', '{count}'),
                    'opentile' => get_string('opentile', 'local_coursedesignfree'),
                ];
                $PAGE->requires->js_call_amd(
                    'local_coursedesignfree/multiteacher_view',
                    'init',
                    [(int) $course->id, (string) $layout->displaymode, $groups, $strings]
                );
            }
        }
    }

    $logosenabled = \local_coursedesignfree\template_manager::are_logos_enabled();
    $logocfg = [
        'logosEnabled' => $logosenabled,
        'canEditLogos' => $logosenabled,
    ];
    $ainoticecfg = null;
    if ($oncourseview && \local_coursedesignfree\template_manager::can_view_ai_verification_notice($course, $context)) {
        $noticetoken = trim((string) get_config('local_coursedesignfree', 'ainotice_pending_' . $course->id));
        if ($noticetoken !== '') {
            $ainoticecfg = [
                'token' => $noticetoken,
                'title' => get_string('aiverificationnoticetitle', 'local_coursedesignfree'),
                'message' => get_string('aiverificationnotice', 'local_coursedesignfree'),
                'ackLabel' => get_string('aiverificationack', 'local_coursedesignfree'),
            ];
        }
    }

    if (!has_capability('local/coursedesignfree:apply', $context)) {
        if ($oncourseview) {
            $PAGE->requires->js_call_amd(
                'local_coursedesignfree/course_button',
                'initWelcomeLayout',
                [$logosenabled]
            );
            if ($ainoticecfg !== null) {
                $PAGE->requires->js_call_amd(
                    'local_coursedesignfree/course_button',
                    'initAiNoticeModal',
                    [(int) $course->id, $ainoticecfg]
                );
            }
        }
        return;
    }

    $applyurl = new moodle_url('/local/coursedesignfree/apply.php', ['id' => $course->id]);

    $navigation->add(
        get_string('usetemplate', 'local_coursedesignfree'),
        $applyurl,
        navigation_node::TYPE_SETTING,
        null,
        'local_coursedesignfree_apply',
        new pix_icon('i/settings', '')
    );

    if ($oncourseview) {
        $uploadurl = $logosenabled
            ? (new moodle_url('/local/coursedesignfree/upload_logo.php'))->out(false)
            : '';
        $extracfg = array_merge($logocfg, [
            'uploadUrl' => $uploadurl,
            'courseId' => (int) $course->id,
            'sesskey' => sesskey(),
            'dropHint' => get_string('logodrophint', 'local_coursedesignfree'),
            'invalidImage' => get_string('errorinvalidlogoimage', 'local_coursedesignfree'),
            'aiNotice' => $ainoticecfg,
        ]);

        $PAGE->requires->js_call_amd(
            'local_coursedesignfree/course_button',
            'init',
            [
                $applyurl->out(false),
                get_string('usetemplatebutton', 'local_coursedesignfree'),
                $extracfg,
            ]
        );
    }
}

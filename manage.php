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
 * Administration page to manage reusable course templates.
 *
 * @package    local_coursedesignfree
 * @copyright  2026 Carlos Zevallos
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_coursedesignfree\template_manager;

admin_externalpage_setup('local_coursedesignfree_manage');

$action = optional_param('action', '', PARAM_ALPHA);
$id = optional_param('id', 0, PARAM_INT);

$manageurl = new moodle_url('/local/coursedesignfree/manage.php');

if ($action === 'delete' && $id > 0) {
    require_sesskey();
    template_manager::delete_template($id);
    redirect($manageurl, get_string('templatedeleted', 'local_coursedesignfree'), null, \core\output\notification::NOTIFY_SUCCESS);
}

if ($action === 'setdefault' && $id > 0) {
    require_sesskey();
    $tpl = template_manager::get_template($id);
    if ($tpl) {
        $tpl->isdefault = 1;
        template_manager::save_template($tpl);
        redirect(
            $manageurl,
            get_string('templatedefaultset', 'local_coursedesignfree'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
}

if ($action === 'enablelogos') {
    require_sesskey();
    set_config('enablelogos', 1, 'local_coursedesignfree');
    redirect(
        $manageurl,
        get_string('logosstatusenabledmsg', 'local_coursedesignfree'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

if ($action === 'disablelogos') {
    require_sesskey();
    set_config('enablelogos', 0, 'local_coursedesignfree');
    redirect(
        $manageurl,
        get_string('logosstatusdisabledmsg', 'local_coursedesignfree'),
        null,
        \core\output\notification::NOTIFY_INFO
    );
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('managetemplates', 'local_coursedesignfree'));

$logosenabled = template_manager::are_logos_enabled();
if ($logosenabled) {
    $logosclass = 'alert alert-secondary d-flex align-items-center justify-content-between';
    $logostext = get_string('logosstatusenabled', 'local_coursedesignfree');
    $logosurl = new moodle_url('/local/coursedesignfree/manage.php', ['action' => 'disablelogos', 'sesskey' => sesskey()]);
    $logoslabel = get_string('disablelogosbtn', 'local_coursedesignfree');
    $logosbtnclass = 'btn btn-sm btn-outline-danger';
} else {
    $logosclass = 'alert alert-secondary d-flex align-items-center justify-content-between';
    $logostext = get_string('logosstatusdisabled', 'local_coursedesignfree');
    $logosurl = new moodle_url('/local/coursedesignfree/manage.php', ['action' => 'enablelogos', 'sesskey' => sesskey()]);
    $logoslabel = get_string('enablelogosbtn', 'local_coursedesignfree');
    $logosbtnclass = 'btn btn-sm btn-outline-primary';
}

echo html_writer::div(
    html_writer::span($logostext) . ' ' . html_writer::link($logosurl, $logoslabel, ['class' => $logosbtnclass]),
    $logosclass . ' mb-3'
);

echo html_writer::div(
    html_writer::link(
        new moodle_url('/local/coursedesignfree/edit.php'),
        get_string('createtemplate', 'local_coursedesignfree'),
        ['class' => 'btn btn-primary']
    ),
    'mb-3'
);

$templates = template_manager::get_templates();

if (empty($templates)) {
    echo $OUTPUT->notification(get_string('notemplates', 'local_coursedesignfree'), \core\output\notification::NOTIFY_INFO);
} else {
    $table = new html_table();
    $table->head = [
        get_string('templatename', 'local_coursedesignfree'),
        get_string('structuretype', 'local_coursedesignfree'),
        get_string('welcometitle', 'local_coursedesignfree'),
        get_string('syllabustitle', 'local_coursedesignfree'),
        get_string('actions'),
    ];
    $table->attributes['class'] = 'generaltable table table-striped';

    foreach ($templates as $tpl) {
        $namehtml = format_string($tpl->name);
        if (!empty($tpl->isdefault)) {
            $namehtml .= ' ' . html_writer::tag('span', get_string('defaultbadge', 'local_coursedesignfree'), [
                'class' => 'badge badge-success bg-success text-white',
            ]);
        }

        if ($tpl->structuretype === template_manager::STRUCTURE_WEEKS) {
            $structuredesc = get_string('structureweekssummary', 'local_coursedesignfree', template_manager::DEFAULT_WEEKS);
        } else {
            $structuredesc = get_string('structureunitssummary', 'local_coursedesignfree', (int) $tpl->unitcount);
        }

        $actions = [];
        $actions[] = html_writer::link(
            new moodle_url('/local/coursedesignfree/edit.php', ['id' => $tpl->id]),
            get_string('edit'),
            ['class' => 'btn btn-sm btn-outline-primary mr-1 me-1']
        );

        if (empty($tpl->isdefault)) {
            $actions[] = html_writer::link(
                new moodle_url('/local/coursedesignfree/manage.php', [
                    'action' => 'setdefault',
                    'id' => $tpl->id,
                    'sesskey' => sesskey(),
                ]),
                get_string('makedefault', 'local_coursedesignfree'),
                ['class' => 'btn btn-sm btn-outline-secondary mr-1 me-1']
            );
        }

        $deleteurl = new moodle_url('/local/coursedesignfree/manage.php', [
            'action' => 'delete',
            'id' => $tpl->id,
            'sesskey' => sesskey(),
        ]);
        $confirmaction = new confirm_action(get_string('confirmdelete', 'local_coursedesignfree'));
        $actions[] = $OUTPUT->action_link(
            $deleteurl,
            get_string('delete'),
            $confirmaction,
            ['class' => 'btn btn-sm btn-outline-danger']
        );

        $table->data[] = [
            $namehtml,
            s($structuredesc),
            format_string($tpl->welcometitle),
            format_string($tpl->syllabustitle),
            implode(' ', $actions),
        ];
    }

    echo html_writer::table($table);
}

echo $OUTPUT->footer();

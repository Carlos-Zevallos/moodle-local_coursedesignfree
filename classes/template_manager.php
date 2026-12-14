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
 * Core template management and course application logic.
 *
 * @package    local_coursedesignfree
 * @copyright  2026 Carlos Zevallos
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_coursedesignfree;

use context_course;
use context_module;
use context_user;
use core_component;
use core_text;
use course_modinfo;
use moodle_exception;
use moodle_url;
use stdClass;

/**
 * Manages course templates and applies them to Moodle courses.
 */
class template_manager {
    /** @var string Structure type for weekly format (17 weeks). */
    public const STRUCTURE_WEEKS = 'weeks';

    /** @var string Structure type for unit/topic format. */
    public const STRUCTURE_UNITS = 'units';

    /** @var string Structure type for multi-teacher tabbed layout ("Pestaña"). */
    public const STRUCTURE_TABS = 'tabs';

    /** @var string Structure type for multi-teacher tiled layout ("Mosaico"). */
    public const STRUCTURE_TILES = 'tiles';

    /** @var int Automatic number of weeks when weekly/tabs/tiles structure is chosen. */
    public const DEFAULT_WEEKS = 17;

    /** @var int Default number of units when unit structure is chosen. */
    public const DEFAULT_UNITS = 4;

    /** @var string CSS marker class to identify the template welcome announcement. */
    public const WELCOME_MARKER = 'local-coursedesignfree-welcome';

    /**
     * Returns all saved course templates ordered by default flag and name.
     *
     * @return stdClass[]
     */
    public static function get_templates(): array {
        global $DB;
        return $DB->get_records('local_coursedesignfree', [], 'isdefault DESC, name ASC');
    }

    /**
     * Fetches a single template by ID.
     *
     * @param int $id Template ID.
     * @return stdClass|null
     */
    public static function get_template(int $id): ?stdClass {
        global $DB;
        $record = $DB->get_record('local_coursedesignfree', ['id' => $id]);
        return $record ?: null;
    }

    /**
     * Returns the default template or a sensible in-memory fallback.
     *
     * @return stdClass
     */
    public static function get_default_template(): stdClass {
        global $DB;

        $template = $DB->get_record('local_coursedesignfree', ['isdefault' => 1], '*', IGNORE_MULTIPLE);
        if ($template) {
            return $template;
        }

        $first = $DB->get_records('local_coursedesignfree', [], 'id ASC', '*', 0, 1);
        if (!empty($first)) {
            return reset($first);
        }

        return (object) [
            'id' => 0,
            'name' => get_string('defaulttemplatename', 'local_coursedesignfree'),
            'description' => get_string('defaulttemplatedesc', 'local_coursedesignfree'),
            'structuretype' => self::STRUCTURE_WEEKS,
            'unitcount' => self::DEFAULT_UNITS,
            'weekcount' => self::DEFAULT_WEEKS,
            'welcometitle' => get_string('defaultwelcometitle', 'local_coursedesignfree'),
            'welcomecontent' => self::get_default_welcome_html(),
            'welcomecontentformat' => FORMAT_HTML,
            'syllabustitle' => get_string('defaultsyllabustitle', 'local_coursedesignfree'),
            'syllabusintro' => get_string('defaultsyllabusintro', 'local_coursedesignfree'),
            'isdefault' => 1,
        ];
    }

    /**
     * Returns whether institutional/school logo boxes are enabled by site administrator.
     *
     * @return bool
     */
    public static function are_logos_enabled(): bool {
        $val = get_config('local_coursedesignfree', 'enablelogos');
        if ($val === false) {
            return true;
        }
        return !empty($val);
    }

    /**
     * Default editable HTML body for the "Bienvenidos al curso" announcement.
     *
     * @return string
     */
    public static function get_default_welcome_html(): string {
        return '<p>' . get_string('defaultwelcomebody', 'local_coursedesignfree') . '</p>'
            . '<p class="mb-0"><em>' . get_string('defaultwelcomehint', 'local_coursedesignfree') . '</em></p>';
    }

    /**
     * Builds the inner HTML for either the left (institutional) or right (school) logo slot.
     *
     * @param string $slot 'institutional' or 'school'.
     * @param string|null $filename Stored filename in mod_label intro area, or null for drop placeholder.
     * @return string
     */
    public static function build_logo_slot_html(string $slot, ?string $filename = null): string {
        $ischool = ($slot === 'school');
        $alt = $ischool
            ? s(get_string('schoollogoalt', 'local_coursedesignfree'))
            : s(get_string('institutionallogoalt', 'local_coursedesignfree'));

        if ($filename !== null && $filename !== '') {
            return '<img src="@@PLUGINFILE@@/' . rawurlencode($filename) . '" alt="' . $alt . '" '
                . 'class="local-cdf-logo-img" style="width: 100%; height: 100%; object-fit: contain; display: block;">';
        }

        $label = $ischool
            ? s(get_string('addschoollogo', 'local_coursedesignfree'))
            : s(get_string('addinstitutionallogo', 'local_coursedesignfree'));

        return '<div class="local-cdf-logo-placeholder">'
            . '<span class="local-cdf-logo-plus">+</span>'
            . '<span class="local-cdf-logo-label">' . $label . '</span>'
            . '</div>';
    }

    /**
     * Builds the welcome banner with left institutional logo slot,
     * right school logo slot, and welcome message underneath.
     *
     * @param string $title Welcome heading.
     * @param string $bodyhtml Welcome message HTML.
     * @param string|null $instfilename Stored institutional logo filename.
     * @param string|null $schoolfilename Stored school logo filename.
     * @return string
     */
    public static function build_welcome_banner_html(
        string $title,
        string $bodyhtml,
        ?string $instfilename = null,
        ?string $schoolfilename = null
    ): string {
        $cleanbody = self::extract_welcome_body_html($bodyhtml);

        if (!self::are_logos_enabled()) {
            return '<div class="' . self::WELCOME_MARKER . ' alert alert-info p-4">'
                . '<div class="local-cdf-welcome-center">'
                . '<h3 class="mb-2">' . s($title) . '</h3>'
                . '<div class="local-cdf-welcome-body">' . $cleanbody . '</div>'
                . '</div>'
                . '</div>';
        }

        $instslot = self::build_logo_slot_html('institutional', $instfilename);
        $schoolslot = self::build_logo_slot_html('school', $schoolfilename);

        return '<div class="' . self::WELCOME_MARKER . ' alert alert-info p-4">'
            . '<div class="local-cdf-welcome-row d-flex justify-content-between align-items-center mb-3" style="gap: 1rem;">'
            . '<div class="local-cdf-logo-box local-cdf-logo-left" data-slot="institutional" '
            . 'style="width: 160px; height: 120px; background: #ffffff; border: 2px dashed #6c9bd2; '
            . 'border-radius: 8px; padding: 8px; display: flex; align-items: center; justify-content: center; '
            . 'overflow: hidden; flex-shrink: 0; text-align: center;">'
            . $instslot
            . '</div>'
            . '<div class="local-cdf-logo-box local-cdf-logo-right" data-slot="school" '
            . 'style="width: 160px; height: 120px; background: #ffffff; border: 2px dashed #6c9bd2; '
            . 'border-radius: 8px; padding: 8px; display: flex; align-items: center; justify-content: center; '
            . 'overflow: hidden; flex-shrink: 0; text-align: center;">'
            . $schoolslot
            . '</div>'
            . '</div>'
            . '<div class="local-cdf-welcome-center">'
            . '<h3 class="mb-2">' . s($title) . '</h3>'
            . '<div class="local-cdf-welcome-body">' . $cleanbody . '</div>'
            . '</div>'
            . '</div>';
    }

    /**
     * Extracts clean welcome body HTML, stripping any legacy banner wrapper or old logo markup.
     *
     * @param string $html Raw HTML.
     * @return string
     */
    public static function extract_welcome_body_html(string $html): string {
        if (strpos($html, 'local-cdf-welcome-body') !== false && class_exists('\DOMDocument')) {
            $dom = new \DOMDocument();
            @$dom->loadHTML('<?xml encoding="utf-8" ?><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
            $xpath = new \DOMXPath($dom);
            $nodes = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " local-cdf-welcome-body ")]');
            if ($nodes && $nodes->length > 0) {
                $inner = '';
                foreach ($nodes->item(0)->childNodes as $child) {
                    $inner .= $dom->saveHTML($child);
                }
                if (trim($inner) !== '') {
                    return $inner;
                }
            }
        }

        return $html;
    }

    /**
     * Detects active enrolled users who hold a teacher role in the course.
     *
     * @param stdClass $course Course record.
     * @return stdClass[] List of unique active teacher objects ({id, fullname, email}).
     */
    public static function get_course_teachers(stdClass $course): array {
        global $DB;

        $context = context_course::instance($course->id);
        $teacherroles = $DB->get_records_list('role', 'archetype', ['editingteacher', 'teacher'], '', 'id, shortname, archetype');
        if (empty($teacherroles)) {
            return [];
        }

        $roleids = array_keys($teacherroles);
        $users = get_role_users(
            $roleids,
            $context,
            false,
            'ra.id, u.id, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename, u.email',
            'u.lastname ASC, u.firstname ASC'
        );

        if (empty($users)) {
            return [];
        }

        $teachers = [];
        foreach ($users as $user) {
            if (isset($teachers[$user->id])) {
                continue;
            }
            if (!is_enrolled($context, $user->id, '', true)) {
                continue;
            }
            $teachers[$user->id] = (object) [
                'id' => (int) $user->id,
                'fullname' => fullname($user),
                'email' => $user->email ?? '',
            ];
        }

        return array_values($teachers);
    }

    /**
     * Checks which optional third-party course formats (onetopic, tiles) are installed.
     *
     * @return array{onetopic: bool, tiles: bool}
     */
    public static function get_available_formats(): array {
        $formats = core_component::get_plugin_list('format');
        return [
            'onetopic' => isset($formats['onetopic']),
            'tiles' => isset($formats['tiles']),
        ];
    }

    /**
     * Retrieves saved multi-teacher layout metadata for a course.
     *
     * @param int $courseid Course ID.
     * @return stdClass|null
     */
    public static function get_course_layout(int $courseid): ?stdClass {
        global $DB;

        try {
            $record = $DB->get_record('local_coursedesignfree_crs', ['courseid' => $courseid]);
            return $record ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Saves or updates multi-teacher layout metadata for a course.
     *
     * @param int $courseid Course ID.
     * @param string $displaymode 'tabs' or 'tiles'.
     * @param bool $nativeformat Whether native onetopic/tiles plugin is used.
     * @param array $groups Teacher section group metadata.
     * @return void
     */
    protected static function save_course_layout(int $courseid, string $displaymode, bool $nativeformat, array $groups): void {
        global $DB;

        $existing = $DB->get_record('local_coursedesignfree_crs', ['courseid' => $courseid]);
        $record = (object) [
            'courseid' => $courseid,
            'displaymode' => $displaymode,
            'nativeformat' => $nativeformat ? 1 : 0,
            'layoutjson' => json_encode($groups, JSON_UNESCAPED_UNICODE),
            'timemodified' => time(),
        ];

        if ($existing) {
            $record->id = $existing->id;
            $DB->update_record('local_coursedesignfree_crs', $record);
        } else {
            $DB->insert_record('local_coursedesignfree_crs', $record);
        }
    }

    /**
     * Deletes any multi-teacher layout metadata for a course.
     *
     * @param int $courseid Course ID.
     * @return void
     */
    protected static function delete_course_layout(int $courseid): void {
        global $DB;

        try {
            $DB->delete_records('local_coursedesignfree_crs', ['courseid' => $courseid]);
        } catch (\Throwable $e) {
            // Ignore if table does not exist yet during partial upgrade.
        }
    }

    /**
     * Inserts or updates a saved course template.
     *
     * @param stdClass $data Template data.
     * @return int Saved template ID.
     */
    public static function save_template(stdClass $data): int {
        global $DB, $USER;

        $now = time();
        $transaction = $DB->start_delegated_transaction();

        $structuretype = ($data->structuretype === self::STRUCTURE_UNITS)
            ? self::STRUCTURE_UNITS
            : self::STRUCTURE_WEEKS;

        $record = (object) [
            'name' => trim((string) $data->name),
            'description' => (string) ($data->description ?? ''),
            'structuretype' => $structuretype,
            'unitcount' => max(1, min(30, (int) ($data->unitcount ?? self::DEFAULT_UNITS))),
            'weekcount' => self::DEFAULT_WEEKS,
            'welcometitle' => trim((string) ($data->welcometitle ?? get_string('defaultwelcometitle', 'local_coursedesignfree'))),
            'welcomecontent' => (string) ($data->welcomecontent ?? self::get_default_welcome_html()),
            'welcomecontentformat' => (int) ($data->welcomecontentformat ?? FORMAT_HTML),
            'syllabustitle' => trim((string) (
                $data->syllabustitle ?? get_string('defaultsyllabustitle', 'local_coursedesignfree')
            )),
            'syllabusintro' => (string) ($data->syllabusintro ?? get_string('defaultsyllabusintro', 'local_coursedesignfree')),
            'isdefault' => !empty($data->isdefault) ? 1 : 0,
            'usermodified' => (int) ($USER->id ?? 0),
            'timemodified' => $now,
        ];

        if ($record->isdefault === 1) {
            $DB->set_field('local_coursedesignfree', 'isdefault', 0);
        }

        if (!empty($data->id)) {
            $record->id = (int) $data->id;
            $DB->update_record('local_coursedesignfree', $record);
            $id = $record->id;
        } else {
            $record->timecreated = $now;
            $id = (int) $DB->insert_record('local_coursedesignfree', $record);
        }

        $transaction->allow_commit();
        return $id;
    }

    /**
     * Deletes a saved template by ID.
     *
     * @param int $id Template ID.
     * @return bool
     */
    public static function delete_template(int $id): bool {
        global $DB;
        return $DB->delete_records('local_coursedesignfree', ['id' => $id]);
    }

    /**
     * Applies the chosen template structure and initial resources to a course.
     *
     * @param stdClass $course Course record.
     * @param array $options Application options.
     * @return array Summary of applied changes.
     */
    public static function apply_to_course(stdClass $course, array $options): array {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->libdir . '/filelib.php');
        require_once($CFG->libdir . '/resourcelib.php');

        $structuretype = (string) ($options['structuretype'] ?? self::STRUCTURE_WEEKS);
        $allowedtypes = [self::STRUCTURE_WEEKS, self::STRUCTURE_UNITS, self::STRUCTURE_TABS, self::STRUCTURE_TILES];
        if (!in_array($structuretype, $allowedtypes, true)) {
            $structuretype = self::STRUCTURE_WEEKS;
        }

        $welcometitle = trim((string) ($options['welcometitle'] ?? get_string('defaultwelcometitle', 'local_coursedesignfree')));
        if ($welcometitle === '') {
            $welcometitle = get_string('defaultwelcometitle', 'local_coursedesignfree');
        }
        $welcomeitemid = (int) ($options['welcomeitemid'] ?? 0);
        $instdraftid = (int) ($options['instlogodraftitemid'] ?? 0);
        $schooldraftid = (int) ($options['schoollogodraftitemid'] ?? 0);
        [$welcomehtml, $welcomeitemid] = self::prepare_welcome_intro_with_logos(
            $welcometitle,
            (string) ($options['welcomecontent'] ?? self::get_default_welcome_html()),
            $welcomeitemid,
            $instdraftid,
            $schooldraftid
        );
        $welcomeformat = (int) ($options['welcomecontentformat'] ?? FORMAT_HTML);

        $syllabustitle = trim((string) (
            $options['syllabustitle'] ?? get_string('defaultsyllabustitle', 'local_coursedesignfree')
        ));
        if ($syllabustitle === '') {
            $syllabustitle = get_string('defaultsyllabustitle', 'local_coursedesignfree');
        }
        $syllabusintro = (string) ($options['syllabusintro'] ?? get_string('defaultsyllabusintro', 'local_coursedesignfree'));
        $syllabusdraftitemid = (int) ($options['syllabusdraftitemid'] ?? 0);
        if (!self::draft_has_files($syllabusdraftitemid)) {
            throw new moodle_exception('errorsyllabusrequired', 'local_coursedesignfree');
        }
        $existingaction = ($options['existingaction'] ?? 'update') === 'append' ? 'append' : 'update';

        // Multi-teacher formats ("Pestaña" / "Mosaico").
        if ($structuretype === self::STRUCTURE_TABS || $structuretype === self::STRUCTURE_TILES) {
            return self::apply_multiteacher_to_course($course, [
                'structuretype' => $structuretype,
                'substructuretype' => (string) ($options['substructuretype'] ?? self::STRUCTURE_WEEKS),
                'unitcount' => (int) ($options['unitcount'] ?? self::DEFAULT_UNITS),
                'welcometitle' => $welcometitle,
                'welcomehtml' => $welcomehtml,
                'welcomeformat' => $welcomeformat,
                'welcomeitemid' => $welcomeitemid,
                'syllabustitle' => $syllabustitle,
                'syllabusintro' => $syllabusintro,
                'syllabusdraftitemid' => $syllabusdraftitemid,
                'existingaction' => $existingaction,
            ]);
        }

        // Standard single-structure modes ("Por semanas" -> 17 weeks, or "Por unidades").
        self::delete_course_layout($course->id);

        $targetformat = ($structuretype === self::STRUCTURE_WEEKS) ? 'weeks' : 'topics';
        $targetsections = ($structuretype === self::STRUCTURE_WEEKS)
            ? self::DEFAULT_WEEKS
            : max(1, min(30, (int) ($options['unitcount'] ?? self::DEFAULT_UNITS)));
        $nameweeks = !isset($options['nameweeks']) || !empty($options['nameweeks']);

        if ($course->format !== $targetformat || (int) $course->newsitems !== 0) {
            $courseupdate = clone $course;
            $courseupdate->format = $targetformat;
            $courseupdate->newsitems = 0;
            update_course($courseupdate);
            $course = get_course($course->id);
        }

        course_create_sections_if_missing($course, range(0, $targetsections));
        $sections = $DB->get_records('course_sections', ['course' => $course->id], 'section ASC');

        foreach ($sections as $section) {
            $secnum = (int) $section->section;
            if ($secnum >= 1 && $secnum <= $targetsections) {
                if ($structuretype === self::STRUCTURE_WEEKS) {
                    if ($nameweeks) {
                        $label = get_string('weeklabel', 'local_coursedesignfree', $secnum);
                        course_update_section($course, $section, ['name' => $label]);
                    } else if ($section->name !== null
                        && preg_match('/^(Semana|Week|Unidad|Unit)\s+\d+$/i', trim($section->name))) {
                        course_update_section($course, $section, ['name' => null]);
                    }
                } else {
                    $label = get_string('unitlabel', 'local_coursedesignfree', $secnum);
                    course_update_section($course, $section, ['name' => $label]);
                }
            }
        }

        self::delete_trailing_empty_sections($course, $sections, $targetsections);

        $existingwelcome = null;
        $existingsyllabus = null;
        if ($existingaction === 'update') {
            [$existingwelcome, $existingsyllabus] = self::find_existing_section_items(
                $course,
                0,
                $welcometitle,
                $syllabustitle
            );
        }

        [$welcomecmid, $welcomestatus, $syllabuscmid, $syllabusstatus, $hasuserfile] = self::upsert_section_starter_items(
            $course,
            0,
            $existingwelcome,
            $existingsyllabus,
            $welcometitle,
            $welcomehtml,
            $welcomeformat,
            $welcomeitemid,
            $syllabustitle,
            $syllabusintro,
            $syllabusdraftitemid
        );

        rebuild_course_cache($course->id, true);

        return [
            'format' => $targetformat,
            'structuretype' => $structuretype,
            'sections' => $targetsections,
            'teachers' => 1,
            'nativeformat' => true,
            'welcomecmid' => $welcomecmid,
            'welcomestatus' => $welcomestatus,
            'syllabuscmid' => $syllabuscmid,
            'syllabusstatus' => $syllabusstatus,
            'syllabusuploaded' => $hasuserfile,
        ];
    }

    /**
     * Applies a multi-teacher "Pestaña" (tabs) or "Mosaico" (tiles) layout where Section 0
     * holds the single Welcome announcement and single Syllabus, and each teacher gets
     * a main tab/tile with their name containing either 17 weeks (automatic) or N units (default 4).
     *
     * @param stdClass $course Course record.
     * @param array $params Normalized parameters.
     * @return array Summary of applied changes.
     */
    protected static function apply_multiteacher_to_course(stdClass $course, array $params): array {
        global $DB;

        $teachers = self::get_course_teachers($course);
        if (count($teachers) < 2) {
            throw new moodle_exception('errormultiteacherrequired', 'local_coursedesignfree');
        }

        $structuretype = $params['structuretype'];
        $substructuretype = (($params['substructuretype'] ?? self::STRUCTURE_WEEKS) === self::STRUCTURE_UNITS)
            ? self::STRUCTURE_UNITS
            : self::STRUCTURE_WEEKS;
        $childcount = ($substructuretype === self::STRUCTURE_WEEKS)
            ? self::DEFAULT_WEEKS
            : max(1, min(30, (int) ($params['unitcount'] ?? self::DEFAULT_UNITS)));

        $available = self::get_available_formats();
        if ($structuretype === self::STRUCTURE_TABS) {
            $native = $available['onetopic'];
            $targetformat = $native ? 'onetopic' : 'topics';
        } else {
            // Mosaico uses topics + built-in tile grid per teacher (17 weeks or N units per tile),
            // avoiding format_tiles Mustache_Engine incompatibilities and supporting nested weeks/units.
            $native = false;
            $targetformat = 'topics';
        }

        if ($course->format !== $targetformat || (int) $course->newsitems !== 0) {
            $courseupdate = clone $course;
            $courseupdate->format = $targetformat;
            $courseupdate->newsitems = 0;
            update_course($courseupdate);
            $course = get_course($course->id);
        }

        if (class_exists('\core_courseformat\base') && method_exists('\core_courseformat\base', 'reset_course_cache')) {
            \core_courseformat\base::reset_course_cache($course->id);
        }

        $sectionsperteacher = 1 + $childcount; // 1 teacher main section + 17 weeks or N units.
        $totalsections = count($teachers) * $sectionsperteacher;

        course_create_sections_if_missing($course, range(0, $totalsections));
        $sections = $DB->get_records('course_sections', ['course' => $course->id], 'section ASC');
        $sectionsbynum = [];
        foreach ($sections as $sec) {
            $sectionsbynum[(int) $sec->section] = $sec;
        }

        // Create/update the single Welcome announcement (1st) and single Syllabus (2nd) in General (Section 0).
        $existingwelcome = null;
        $existingsyllabus = null;
        if ($params['existingaction'] === 'update') {
            [$existingwelcome, $existingsyllabus] = self::find_existing_section_items(
                $course,
                0,
                $params['welcometitle'],
                $params['syllabustitle']
            );
        }

        [, , , , $hasuserfile] = self::upsert_section_starter_items(
            $course,
            0,
            $existingwelcome,
            $existingsyllabus,
            $params['welcometitle'],
            $params['welcomehtml'],
            $params['welcomeformat'],
            $params['welcomeitemid'],
            $params['syllabustitle'],
            $params['syllabusintro'],
            $params['syllabusdraftitemid']
        );

        $formatobj = course_get_format($course);
        if ($targetformat === 'onetopic' && isset($sectionsbynum[0])) {
            self::set_onetopic_section_level($course->id, (int) $sectionsbynum[0]->id, 0);
            if (method_exists($formatobj, 'update_section_format_options')) {
                $formatobj->update_section_format_options(['id' => $sectionsbynum[0]->id, 'level' => 0]);
            }
        }

        $groups = [];
        foreach (array_values($teachers) as $idx => $teacher) {
            $mainsecnum = 1 + ($idx * $sectionsperteacher);
            $mainsection = $sectionsbynum[$mainsecnum];

            // Main tab/tile uses only the teacher's full name.
            $teacherlabel = get_string('teachersectiontitle', 'local_coursedesignfree', $teacher->fullname);
            course_update_section($course, $mainsection, ['name' => $teacherlabel]);

            if ($targetformat === 'onetopic') {
                self::set_onetopic_section_level($course->id, (int) $mainsection->id, 0);
                if (method_exists($formatobj, 'update_section_format_options')) {
                    $formatobj->update_section_format_options(['id' => $mainsection->id, 'level' => 0]);
                }
            }

            for ($c = 1; $c <= $childcount; $c++) {
                $childsecnum = $mainsecnum + $c;
                $childsection = $sectionsbynum[$childsecnum];

                $childlabel = ($substructuretype === self::STRUCTURE_UNITS)
                    ? get_string('unitlabel', 'local_coursedesignfree', $c)
                    : get_string('weeklabel', 'local_coursedesignfree', $c);

                course_update_section($course, $childsection, ['name' => $childlabel]);

                if ($targetformat === 'onetopic') {
                    self::set_onetopic_section_level($course->id, (int) $childsection->id, 1);
                    if (method_exists($formatobj, 'update_section_format_options')) {
                        $formatobj->update_section_format_options(['id' => $childsection->id, 'level' => 1]);
                    }
                }
            }

            $groups[] = [
                'userid' => $teacher->id,
                'fullname' => $teacher->fullname,
                'substructuretype' => $substructuretype,
                'childcount' => $childcount,
                'mainsection' => $mainsecnum,
                'startsection' => $mainsecnum,
                'endsection' => $mainsecnum + $childcount,
            ];
        }

        self::delete_trailing_empty_sections($course, $sections, $totalsections);
        self::save_course_layout($course->id, $structuretype, $native, $groups);

        if (class_exists('\core_courseformat\base') && method_exists('\core_courseformat\base', 'reset_course_cache')) {
            \core_courseformat\base::reset_course_cache($course->id);
        }
        rebuild_course_cache($course->id, true);

        return [
            'format' => $targetformat,
            'structuretype' => $structuretype,
            'substructuretype' => $substructuretype,
            'childcount' => $childcount,
            'sections' => $totalsections,
            'teachers' => count($teachers),
            'nativeformat' => $native,
            'syllabusuploaded' => $hasuserfile,
        ];
    }

    /**
     * Persists the hierarchical tab level (0 = principal, 1 = child) for format_onetopic.
     *
     * @param int $courseid Course ID.
     * @param int $sectionid Section DB ID.
     * @param int $level 0 for principal tab, 1 for child subtab.
     * @return void
     */
    protected static function set_onetopic_section_level(int $courseid, int $sectionid, int $level): void {
        global $DB;

        $existing = $DB->get_record('course_format_options', [
            'courseid' => $courseid,
            'format' => 'onetopic',
            'sectionid' => $sectionid,
            'name' => 'level',
        ]);

        if ($existing) {
            if ((int) $existing->value !== $level) {
                $DB->set_field('course_format_options', 'value', (string) $level, ['id' => $existing->id]);
            }
        } else {
            $DB->insert_record('course_format_options', (object) [
                'courseid' => $courseid,
                'format' => 'onetopic',
                'sectionid' => $sectionid,
                'name' => 'level',
                'value' => (string) $level,
            ]);
        }
    }

    /**
     * Deletes trailing empty sections beyond $maxsection in descending order.
     *
     * @param stdClass $course Course record.
     * @param array $sections Section records.
     * @param int $maxsection Maximum retained section number.
     * @return void
     */
    protected static function delete_trailing_empty_sections(stdClass $course, array $sections, int $maxsection): void {
        foreach (array_reverse($sections) as $section) {
            $secnum = (int) $section->section;
            if ($secnum > $maxsection) {
                $hasmodules = trim((string) $section->sequence) !== '';
                $hassummary = trim(strip_tags((string) $section->summary)) !== '';
                if (!$hasmodules && !$hassummary) {
                    course_delete_section($course, $section, false);
                }
            }
        }
    }

    /**
     * Creates or updates the welcome announcement and syllabus resource inside a given section,
     * placing them 1st and 2nd in that section.
     *
     * @param stdClass $course Course record.
     * @param int $sectionnum Section number.
     * @param \cm_info|null $existingwelcome Existing welcome label module, or null.
     * @param \cm_info|null $existingsyllabus Existing syllabus resource module, or null.
     * @param string $welcometitle Welcome heading.
     * @param string $welcomehtml Welcome HTML body.
     * @param int $welcomeformat Welcome content format.
     * @param int $welcomeitemid Editor draft item ID.
     * @param string $syllabustitle Syllabus resource title.
     * @param string $syllabusintro Syllabus intro HTML.
     * @param int $syllabusdraftitemid Draft item ID containing the syllabus file.
     * @return array{0: int, 1: string, 2: int, 3: string, 4: bool}
     */
    protected static function upsert_section_starter_items(
        stdClass $course,
        int $sectionnum,
        ?\cm_info $existingwelcome,
        ?\cm_info $existingsyllabus,
        string $welcometitle,
        string $welcomehtml,
        int $welcomeformat,
        int $welcomeitemid,
        string $syllabustitle,
        string $syllabusintro,
        int $syllabusdraftitemid
    ): array {
        $welcomestatus = 'created';
        if ($existingwelcome) {
            self::update_welcome_label(
                $course,
                (int) $existingwelcome->id,
                (int) $existingwelcome->instance,
                $welcometitle,
                $welcomehtml,
                $welcomeformat,
                $welcomeitemid
            );
            $welcomecmid = (int) $existingwelcome->id;
            $welcomestatus = 'updated';
        } else {
            $welcomecmid = self::create_welcome_label(
                $course,
                $welcometitle,
                $welcomehtml,
                $welcomeformat,
                $welcomeitemid,
                $sectionnum
            );
        }

        $hasuserfile = self::draft_has_files($syllabusdraftitemid);
        $syllabusstatus = 'created';
        if ($existingsyllabus) {
            self::update_syllabus_resource(
                $course,
                (int) $existingsyllabus->id,
                (int) $existingsyllabus->instance,
                $syllabustitle,
                $syllabusintro,
                $hasuserfile ? $syllabusdraftitemid : 0
            );
            $syllabuscmid = (int) $existingsyllabus->id;
            $syllabusstatus = $hasuserfile ? 'updated' : 'preserved';
        } else {
            if (!$hasuserfile) {
                throw new moodle_exception('errorsyllabusrequired', 'local_coursedesignfree');
            }
            $syllabuscmid = self::create_syllabus_resource(
                $course,
                $syllabustitle,
                $syllabusintro,
                $syllabusdraftitemid,
                $sectionnum
            );
        }

        self::reorder_section_top_items($course->id, $sectionnum, $welcomecmid, $syllabuscmid);

        return [$welcomecmid, $welcomestatus, $syllabuscmid, $syllabusstatus, $hasuserfile];
    }

    /**
     * Checks whether a section already contains template starter items.
     *
     * @param stdClass $course Course record.
     * @param int $sectionnum Section number.
     * @param string $welcometitle Expected welcome title.
     * @param string $syllabustitle Expected syllabus title.
     * @return array{0: ?\cm_info, 1: ?\cm_info} [welcome_cm, syllabus_cm]
     */
    public static function find_existing_section_items(
        stdClass $course,
        int $sectionnum = 0,
        string $welcometitle = '',
        string $syllabustitle = ''
    ): array {
        $modinfo = get_fast_modinfo($course);
        $secitems = $modinfo->sections[$sectionnum] ?? [];

        if ($welcometitle === '') {
            $welcometitle = get_string('defaultwelcometitle', 'local_coursedesignfree');
        }
        if ($syllabustitle === '') {
            $syllabustitle = get_string('defaultsyllabustitle', 'local_coursedesignfree');
        }

        $welcomecm = null;
        $syllabuscm = null;
        $targetwelcome = core_text::strtolower(trim($welcometitle));
        $targetsyllabus = core_text::strtolower(trim($syllabustitle));

        foreach ($secitems as $cmid) {
            if (!isset($modinfo->cms[$cmid])) {
                continue;
            }
            $cm = $modinfo->cms[$cmid];
            if ($cm->deletioninprogress) {
                continue;
            }

            if ($cm->modname === 'label' && $welcomecm === null) {
                $content = (string) $cm->content;
                $name = core_text::strtolower(trim((string) $cm->name));
                if (strpos($content, self::WELCOME_MARKER) !== false
                    || ($targetwelcome !== '' && strpos($name, $targetwelcome) !== false)
                    || strpos($name, 'bienvenidos') !== false
                    || strpos($name, 'welcome') !== false) {
                    $welcomecm = $cm;
                }
            } else if ($cm->modname === 'resource' && $syllabuscm === null) {
                $name = core_text::strtolower(trim((string) $cm->name));
                if ($name === $targetsyllabus || $name === 'sílabo' || $name === 'silabo' || $name === 'syllabus') {
                    $syllabuscm = $cm;
                }
            }
        }

        return [$welcomecm, $syllabuscm];
    }

    /**
     * Backward-compatible alias for checking Section 0 starter items.
     *
     * @param stdClass $course Course record.
     * @param string $welcometitle Expected welcome title.
     * @param string $syllabustitle Expected syllabus title.
     * @return array{0: ?\cm_info, 1: ?\cm_info}
     */
    public static function find_existing_section0_items(
        stdClass $course,
        string $welcometitle = '',
        string $syllabustitle = ''
    ): array {
        return self::find_existing_section_items($course, 0, $welcometitle, $syllabustitle);
    }

    /**
     * Wraps welcome HTML in the marker container if not already present.
     *
     * @param string $html Raw HTML.
     * @return string
     */
    protected static function ensure_welcome_wrapper(string $html): string {
        if (strpos($html, self::WELCOME_MARKER) !== false) {
            return $html;
        }
        return '<div class="' . self::WELCOME_MARKER . ' alert alert-info p-4">' . $html . '</div>';
    }

    /**
     * Creates the editable "Bienvenidos al curso" mod_label in the specified section.
     *
     * @param stdClass $course Course record.
     * @param string $title Activity title.
     * @param string $html HTML body.
     * @param int $format Text format.
     * @param int $draftitemid Optional editor draft item ID.
     * @param int $sectionnum Target section number.
     * @return int Course module ID.
     */
    protected static function create_welcome_label(
        stdClass $course,
        string $title,
        string $html,
        int $format,
        int $draftitemid = 0,
        int $sectionnum = 0
    ): int {
        global $DB;

        $module = $DB->get_record('modules', ['name' => 'label'], '*', MUST_EXIST);

        $moduleinfo = new stdClass();
        $moduleinfo->modulename = 'label';
        $moduleinfo->module = $module->id;
        $moduleinfo->course = $course->id;
        $moduleinfo->section = $sectionnum;
        $moduleinfo->visible = 1;
        $moduleinfo->visibleoncoursepage = 1;
        $moduleinfo->name = $title;
        $moduleinfo->introeditor = [
            'text' => $html,
            'format' => $format,
            'itemid' => $draftitemid,
        ];
        $moduleinfo->cmidnumber = '';
        $moduleinfo->groupmode = 0;
        $moduleinfo->groupingid = 0;
        $moduleinfo->completion = 0;

        $created = add_moduleinfo($moduleinfo, $course);
        return (int) $created->coursemodule;
    }

    /**
     * Updates an existing welcome mod_label activity.
     *
     * @param stdClass $course Course record.
     * @param int $cmid Course module ID.
     * @param int $instanceid Label instance ID.
     * @param string $title Title.
     * @param string $html HTML body.
     * @param int $format Format.
     * @param int $draftitemid Optional editor draft item ID.
     * @return void
     */
    protected static function update_welcome_label(
        stdClass $course,
        int $cmid,
        int $instanceid,
        string $title,
        string $html,
        int $format,
        int $draftitemid = 0
    ): void {
        global $DB;

        $modcontext = context_module::instance($cmid);
        if ($draftitemid > 0) {
            $html = file_save_draft_area_files(
                $draftitemid,
                $modcontext->id,
                'mod_label',
                'intro',
                0,
                ['subdirs' => true],
                $html
            );
        }

        $record = (object) [
            'id' => $instanceid,
            'name' => $title,
            'intro' => $html,
            'introformat' => $format,
            'timemodified' => time(),
        ];
        $DB->update_record('label', $record);
        course_modinfo::purge_course_module_cache($course->id, $cmid);
    }

    /**
     * Creates the "Sílabo" mod_resource activity in the specified section.
     *
     * @param stdClass $course Course record.
     * @param string $title Resource title.
     * @param string $intro Resource description.
     * @param int $filesdraftitemid Draft item ID containing the file.
     * @param int $sectionnum Target section number.
     * @return int Course module ID.
     */
    protected static function create_syllabus_resource(
        stdClass $course,
        string $title,
        string $intro,
        int $filesdraftitemid,
        int $sectionnum = 0
    ): int {
        global $DB;

        $module = $DB->get_record('modules', ['name' => 'resource'], '*', MUST_EXIST);

        $moduleinfo = new stdClass();
        $moduleinfo->modulename = 'resource';
        $moduleinfo->module = $module->id;
        $moduleinfo->course = $course->id;
        $moduleinfo->section = $sectionnum;
        $moduleinfo->visible = 1;
        $moduleinfo->visibleoncoursepage = 1;
        $moduleinfo->name = $title;
        $moduleinfo->introeditor = [
            'text' => $intro,
            'format' => FORMAT_HTML,
            'itemid' => 0,
        ];
        $moduleinfo->showdescription = 1;
        $moduleinfo->files = $filesdraftitemid;
        $moduleinfo->display = RESOURCELIB_DISPLAY_AUTO;
        $moduleinfo->printintro = 1;
        $moduleinfo->showsize = 1;
        $moduleinfo->showtype = 1;
        $moduleinfo->showdate = 0;
        $moduleinfo->filterfiles = 0;
        $moduleinfo->popupwidth = 620;
        $moduleinfo->popupheight = 450;
        $moduleinfo->cmidnumber = '';
        $moduleinfo->groupmode = 0;
        $moduleinfo->groupingid = 0;
        $moduleinfo->completion = 0;

        $created = add_moduleinfo($moduleinfo, $course);
        return (int) $created->coursemodule;
    }

    /**
     * Updates an existing "Sílabo" mod_resource activity.
     *
     * @param stdClass $course Course record.
     * @param int $cmid Course module ID.
     * @param int $instanceid Resource instance ID.
     * @param string $title Resource title.
     * @param string $intro Resource description.
     * @param int $filesdraftitemid Draft item ID if replacing the file, 0 to preserve existing file.
     * @return void
     */
    protected static function update_syllabus_resource(
        stdClass $course,
        int $cmid,
        int $instanceid,
        string $title,
        string $intro,
        int $filesdraftitemid = 0
    ): void {
        global $DB;

        $resource = $DB->get_record('resource', ['id' => $instanceid], '*', MUST_EXIST);
        $resource->name = $title;
        $resource->intro = $intro;
        $resource->introformat = FORMAT_HTML;
        $resource->timemodified = time();

        if ($filesdraftitemid > 0) {
            $modcontext = context_module::instance($cmid);
            file_save_draft_area_files(
                $filesdraftitemid,
                $modcontext->id,
                'mod_resource',
                'content',
                0,
                ['subdirs' => true]
            );
            $resource->revision = ((int) $resource->revision) + 1;
        }

        $DB->update_record('resource', $resource);
        $DB->set_field('course_modules', 'showdescription', 1, ['id' => $cmid]);
        course_modinfo::purge_course_module_cache($course->id, $cmid);
    }

    /**
     * Pre-populates a user draft file area from Section 0's existing real Syllabus file
     * (ignoring any legacy placeholder file so the teacher must upload the official syllabus).
     *
     * @param stdClass $course Course record.
     * @param int $draftitemid Draft item ID.
     * @param string $syllabustitle Expected syllabus title.
     * @return void
     */
    public static function prepare_existing_syllabus_draft(
        stdClass $course,
        int $draftitemid,
        string $syllabustitle = ''
    ): void {
        if ($course->format === 'tiles' && !class_exists('Mustache_Engine')) {
            return;
        }

        [, $existingsyllabus] = self::find_existing_section_items($course, 0, '', $syllabustitle);
        if (!$existingsyllabus) {
            return;
        }

        $modcontext = context_module::instance((int) $existingsyllabus->id);
        $fs = get_file_storage();
        $files = $fs->get_area_files($modcontext->id, 'mod_resource', 'content', 0, 'id', false);
        if (empty($files)) {
            return;
        }

        if (count($files) === 1) {
            $onlyfile = reset($files);
            $fname = $onlyfile->get_filename();
            if ($fname === 'silabo_pendiente.pdf' || $fname === 'silabo_pendiente.txt') {
                return;
            }
        }

        file_prepare_draft_area(
            $draftitemid,
            $modcontext->id,
            'mod_resource',
            'content',
            0,
            ['subdirs' => 0, 'maxfiles' => 1]
        );
    }

    /**
     * Pre-populates institutional and school logo draft areas from an existing Section 0 welcome label.
     *
     * @param stdClass $course Course record.
     * @param int $instdraftid Institutional logo draft item ID.
     * @param int $schooldraftid School logo draft item ID.
     * @param string $welcometitle Expected welcome title.
     * @return void
     */
    public static function prepare_welcome_logo_drafts(
        stdClass $course,
        int $instdraftid,
        int $schooldraftid,
        string $welcometitle = ''
    ): void {
        global $USER;

        if (($course->format === 'tiles' && !class_exists('Mustache_Engine')) || empty($USER->id)) {
            return;
        }

        [$existingwelcome, ] = self::find_existing_section_items($course, 0, $welcometitle, '');
        if (!$existingwelcome) {
            return;
        }

        $modcontext = context_module::instance((int) $existingwelcome->id);
        $usercontext = context_user::instance($USER->id);
        $fs = get_file_storage();
        $files = $fs->get_area_files($modcontext->id, 'mod_label', 'intro', 0, 'timemodified DESC, id DESC', false);

        $copiedinst = false;
        $copiedschool = false;
        foreach ($files as $file) {
            $fname = $file->get_filename();
            if (!$copiedinst && strpos($fname, 'logo_institucional') === 0) {
                $fs->create_file_from_storedfile([
                    'contextid' => $usercontext->id,
                    'component' => 'user',
                    'filearea' => 'draft',
                    'itemid' => $instdraftid,
                    'filepath' => '/',
                    'filename' => $fname,
                ], $file);
                $copiedinst = true;
            } else if (!$copiedschool && strpos($fname, 'logo_escuela') === 0) {
                $fs->create_file_from_storedfile([
                    'contextid' => $usercontext->id,
                    'component' => 'user',
                    'filearea' => 'draft',
                    'itemid' => $schooldraftid,
                    'filepath' => '/',
                    'filename' => $fname,
                ], $file);
                $copiedschool = true;
            }
        }
    }

    /**
     * Copies uploaded institutional and school logos into the welcome label intro draft area
     * and constructs the 3-column welcome banner HTML.
     *
     * @param string $welcometitle Welcome heading.
     * @param string $welcomebody Welcome body HTML.
     * @param int $welcomeitemid Existing intro editor draft item ID.
     * @param int $instdraftid Institutional logo draft item ID.
     * @param int $schooldraftid School logo draft item ID.
     * @return array{0: string, 1: int} [bannerHtml, introDraftItemId]
     */
    protected static function prepare_welcome_intro_with_logos(
        string $welcometitle,
        string $welcomebody,
        int $welcomeitemid,
        int $instdraftid,
        int $schooldraftid
    ): array {
        $targetitemid = ($welcomeitemid > 0) ? $welcomeitemid : file_get_unused_draft_itemid();

        if (!self::are_logos_enabled()) {
            $bannerhtml = self::build_welcome_banner_html($welcometitle, $welcomebody, null, null);
            return [$bannerhtml, $targetitemid];
        }

        $instfilename = self::copy_draft_logo_to_intro_draft($instdraftid, $targetitemid, 'logo_institucional');
        $schoolfilename = self::copy_draft_logo_to_intro_draft($schooldraftid, $targetitemid, 'logo_escuela');

        $bannerhtml = self::build_welcome_banner_html($welcometitle, $welcomebody, $instfilename, $schoolfilename);
        return [$bannerhtml, $targetitemid];
    }

    /**
     * Copies the first file from a filemanager draft area into the target intro draft area.
     *
     * @param int $srcdraftid Source draft item ID.
     * @param int $destdraftid Destination intro draft item ID.
     * @param string $prefix Target filename prefix.
     * @return string|null New filename in destination draft area, or null if empty.
     */
    protected static function copy_draft_logo_to_intro_draft(
        int $srcdraftid,
        int $destdraftid,
        string $prefix
    ): ?string {
        global $USER;

        if ($srcdraftid <= 0 || empty($USER->id)) {
            return null;
        }

        $fs = get_file_storage();
        $usercontext = context_user::instance($USER->id);
        $files = $fs->get_area_files($usercontext->id, 'user', 'draft', $srcdraftid, 'id', false);
        if (empty($files)) {
            return null;
        }

        $file = reset($files);
        $ext = strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION));
        if ($ext === '') {
            $ext = 'png';
        }
        $newname = $prefix . '_' . time() . '.' . $ext;

        // Avoid duplicate filename collision in destination draft area.
        if ($existing = $fs->get_file($usercontext->id, 'user', 'draft', $destdraftid, '/', $newname)) {
            $existing->delete();
        }

        $fs->create_file_from_storedfile([
            'contextid' => $usercontext->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $destdraftid,
            'filepath' => '/',
            'filename' => $newname,
        ], $file);

        return $newname;
    }

    /**
     * Saves a drag-and-dropped logo image directly into a course's mod_label welcome banner.
     *
     * @param stdClass $course Course record.
     * @param int $cmid Course module ID of the welcome mod_label.
     * @param string $slot 'institutional' or 'school'.
     * @param string $tmpfilepath Path to uploaded temporary image file.
     * @param string $originalfilename Original uploaded filename.
     * @return string Public pluginfile URL to the saved logo.
     */
    public static function save_course_welcome_logo(
        stdClass $course,
        int $cmid,
        string $slot,
        string $tmpfilepath,
        string $originalfilename
    ): string {
        global $DB;

        if (!self::are_logos_enabled()) {
            throw new moodle_exception('errorlogosdisabled', 'local_coursedesignfree');
        }

        if ($slot !== 'institutional' && $slot !== 'school') {
            throw new moodle_exception('invalidparameter');
        }

        $imginfo = @getimagesize($tmpfilepath);
        $allowedtypes = [
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_GIF => 'gif',
            IMAGETYPE_WEBP => 'webp',
        ];
        if (!$imginfo || !isset($allowedtypes[$imginfo[2]])) {
            throw new moodle_exception('errorinvalidlogoimage', 'local_coursedesignfree');
        }

        $ext = $allowedtypes[$imginfo[2]];
        $prefix = ($slot === 'school') ? 'logo_escuela' : 'logo_institucional';
        $filename = $prefix . '_' . time() . '.' . $ext;

        $cm = get_coursemodule_from_id('label', $cmid, $course->id, false, MUST_EXIST);
        $label = $DB->get_record('label', ['id' => $cm->instance], '*', MUST_EXIST);
        $modcontext = context_module::instance($cm->id);
        $fs = get_file_storage();

        // Remove previous logos for this slot.
        $existingfiles = $fs->get_area_files($modcontext->id, 'mod_label', 'intro', 0, 'id', false);
        foreach ($existingfiles as $ef) {
            if (strpos($ef->get_filename(), $prefix) === 0) {
                $ef->delete();
            }
        }

        $fs->create_file_from_pathname([
            'contextid' => $modcontext->id,
            'component' => 'mod_label',
            'filearea' => 'intro',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => $filename,
        ], $tmpfilepath);

        $label->intro = self::replace_logo_slot_in_html((string) $label->intro, $slot, $filename);
        $label->timemodified = time();
        $DB->update_record('label', $label);

        course_modinfo::purge_course_module_cache($course->id, $cm->id);
        rebuild_course_cache($course->id, true);

        return moodle_url::make_pluginfile_url(
            $modcontext->id,
            'mod_label',
            'intro',
            null,
            '/',
            $filename
        )->out(false);
    }

    /**
     * Replaces the inner HTML of the target logo box (data-slot="institutional"|"school").
     *
     * @param string $html Current label intro HTML.
     * @param string $slot 'institutional' or 'school'.
     * @param string $filename Stored filename in mod_label intro area.
     * @return string Updated HTML.
     */
    protected static function replace_logo_slot_in_html(string $html, string $slot, string $filename): string {
        $newinner = self::build_logo_slot_html($slot, $filename);
        $alt = ($slot === 'school')
            ? get_string('schoollogoalt', 'local_coursedesignfree')
            : get_string('institutionallogoalt', 'local_coursedesignfree');

        if (class_exists('\DOMDocument')) {
            $dom = new \DOMDocument();
            @$dom->loadHTML(
                '<?xml encoding="utf-8" ?><div id="local-cdf-root">' . $html . '</div>',
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
            );
            $xpath = new \DOMXPath($dom);
            $nodes = $xpath->query('//div[@data-slot="' . $slot . '"]');
            if ($nodes && $nodes->length > 0) {
                $target = $nodes->item(0);
                while ($target->firstChild) {
                    $target->removeChild($target->firstChild);
                }
                $img = $dom->createElement('img');
                $img->setAttribute('src', '@@PLUGINFILE@@/' . rawurlencode($filename));
                $img->setAttribute('alt', $alt);
                $img->setAttribute('class', 'local-cdf-logo-img');
                $img->setAttribute('style', 'width: 100%; height: 100%; object-fit: contain; display: block;');
                $target->appendChild($img);

                $root = $dom->getElementById('local-cdf-root');
                if ($root) {
                    $out = '';
                    foreach ($root->childNodes as $child) {
                        $out .= $dom->saveHTML($child);
                    }
                    return $out;
                }
            }
        }

        // Fallback if DOM replacement did not match.
        $pattern = '/(<div[^>]*data-slot="' . preg_quote($slot, '/') . '"[^>]*>)(.*?)(<\/div>)/is';
        return (string) preg_replace($pattern, '$1' . $newinner . '$3', $html, 1);
    }

    /**
     * Checks whether a user draft file area contains at least one non-directory file.
     *
     * @param int $draftitemid Draft item ID.
     * @return bool
     */
    protected static function draft_has_files(int $draftitemid): bool {
        global $USER;

        if ($draftitemid <= 0 || empty($USER->id)) {
            return false;
        }

        $fs = get_file_storage();
        $usercontext = context_user::instance($USER->id);
        $files = $fs->get_area_files($usercontext->id, 'user', 'draft', $draftitemid, 'id', false);
        return !empty($files);
    }

    /**
     * Reorders a section so that welcome announcement is 1st and syllabus is 2nd.
     *
     * @param int $courseid Course ID.
     * @param int $sectionnum Section number.
     * @param int $welcomecmid Welcome label course module ID.
     * @param int $syllabuscmid Syllabus resource course module ID.
     * @return void
     */
    protected static function reorder_section_top_items(
        int $courseid,
        int $sectionnum,
        int $welcomecmid,
        int $syllabuscmid
    ): void {
        global $DB;

        $section = $DB->get_record('course_sections', ['course' => $courseid, 'section' => $sectionnum]);
        if (!$section) {
            return;
        }

        $current = array_filter(array_map('intval', explode(',', (string) $section->sequence)));
        $others = array_values(array_diff($current, [$welcomecmid, $syllabuscmid]));
        $neworder = array_merge([$welcomecmid, $syllabuscmid], $others);

        $DB->set_field('course_sections', 'sequence', implode(',', $neworder), ['id' => $section->id]);
    }
}

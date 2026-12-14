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
 * English language strings for local_coursedesignfree.
 *
 * @package    local_coursedesignfree
 * @copyright  2026 Carlos Zevallos
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Course Design Free';
$string['coursedesignfree:apply'] = 'Apply course template to a course';
$string['coursedesignfree:manage'] = 'Create and manage course templates';

$string['usetemplate'] = 'Use template';
$string['usetemplatebutton'] = 'USE TEMPLATE';
$string['managetemplates'] = 'Manage course templates';
$string['createtemplate'] = 'Create new template';
$string['edittemplate'] = 'Edit template';
$string['templategeneral'] = 'Template details';
$string['templatename'] = 'Template name';
$string['templatedescription'] = 'Description';
$string['isdefault'] = 'Default template';
$string['defaultbadge'] = 'Default';
$string['makedefault'] = 'Set as default';
$string['notemplates'] = 'No saved course templates found.';
$string['confirmdelete'] = 'Are you sure you want to delete this template?';
$string['templatesaved'] = 'Course template saved successfully.';
$string['templatedeleted'] = 'Course template deleted.';
$string['templatedefaultset'] = 'Default template updated.';
$string['templatenotfound'] = 'The requested template does not exist.';

$string['applypagetitle'] = 'Use template: {$a}';
$string['applyheading'] = 'Apply course template';
$string['applyintro'] = 'Configure the course structure (by units or automatically 17 weeks of classes), customize the editable "Welcome to the course" announcement, and upload the Syllabus file.';
$string['applytemplatebtn'] = 'Apply template to course';

$string['selecttemplateheader'] = 'Base template';
$string['savedtemplate'] = 'Saved template';
$string['savedtemplate_help'] = 'Select a saved template to pre-fill the welcome announcement, syllabus, and default structure.';

$string['structureheader'] = 'Course structure';
$string['structuretype'] = 'Organization mode';
$string['structuretype_help'] = 'Choose between Weekly structure (automatically creates 17 weeks of classes) or Unit-based structure (Topics).';
$string['structureweeks'] = 'By weeks (17 weeks automatically)';
$string['structureunits'] = 'By units';
$string['structureunitsdefault'] = 'By units (4 units by default)';
$string['structuretabs'] = 'Tabs by teacher';
$string['structuretiles'] = 'Tiles by teacher';
$string['substructuretype'] = 'Organization inside each teacher';
$string['substructuretype_help'] = 'Choose whether each teacher tab/tile will automatically activate 17 weeks of classes or use units (4 units by default).';
$string['multipleteacherslabel'] = 'Detected teachers';
$string['multipleteachersdesc'] = '<strong>{$a->count} teachers</strong> were detected in this course ({$a->names}). Only Tab and Tile formats are available.';
$string['tabsautocreatedlabel'] = 'Tab layout';
$string['tabsautocreateddesc'] = 'One main tab will be created for each of the <strong>{$a->count} teachers</strong> (showing only the teacher name), plus one single Welcome announcement and one single Syllabus in General. ({$a->engine})';
$string['tilesautocreatedlabel'] = 'Tile layout';
$string['tilesautocreateddesc'] = 'One tile will be created for each of the <strong>{$a->count} teachers</strong> (showing only the teacher name), plus one single Welcome announcement and one single Syllabus in General. ({$a->engine})';
$string['multiweeksautocreateddesc'] = 'Selecting "By weeks" automatically activates <strong>{$a} weeks of classes</strong> (Week 1 to Week 17) inside each teacher.';
$string['engine_onetopic'] = 'Using native OneTopic format (format_onetopic)';
$string['engine_tiles'] = 'Using native Tiles format (format_tiles)';
$string['engine_builtin_tabs'] = 'Using built-in Tabbed Course View';
$string['engine_builtin_tiles'] = 'Using built-in Tiled Course View';
$string['errormultiteacherrequired'] = 'More than one teacher must be enrolled in the course to use Tab or Tile multi-teacher layouts.';
$string['errorsyllabusrequired'] = 'You must upload the course Syllabus file before applying the template.';
$string['teachersectiontitle'] = '{$a}';
$string['teacherweeklabel'] = '{$a->teacher} - Week {$a->week}';
$string['backtotiles'] = '← Back to tiles';
$string['allweeks'] = 'All weeks';
$string['allunits'] = 'All units';
$string['weekshort'] = 'W';
$string['weekprefix'] = 'Week';
$string['unitprefix'] = 'Unit';
$string['tilemeta'] = '{$a} weeks of classes';
$string['opentile'] = 'Open tile';
$string['appliedtabsmsg'] = 'Tabbed layout applied successfully: single general Welcome & Syllabus created, and {$a->teachers} teacher main tabs with {$a->children} each.';
$string['appliedtilesmsg'] = 'Tiled layout applied successfully: single general Welcome & Syllabus created, and {$a->teachers} teacher tiles with {$a->children} each.';
$string['weeksautocreatedlabel'] = 'Weeks to create';
$string['weeksautocreateddesc'] = 'Selecting "By weeks" will automatically create <strong>{$a} weeks of classes</strong> (Week 1 to Week 17).';
$string['nameweeks'] = 'Label sections as Week 1 ... Week 17';
$string['nameweeks_help'] = 'If checked, each section will be titled "Week 1", "Week 2", etc. If unchecked, Moodle calculates week dates automatically from the course start date.';
$string['unitcount'] = 'Number of units';
$string['unitcount_help'] = 'Enter how many units (1 to 30) should be created in the course.';
$string['errorunitcount'] = 'Number of units must be between 1 and 30.';
$string['weeklabel'] = 'Week {$a}';
$string['unitlabel'] = 'Unit {$a}';
$string['structureweekssummary'] = 'By weeks ({$a} weeks)';
$string['structureunitssummary'] = 'By units ({$a} units)';

$string['welcomeheader'] = '1. Initial announcement (Editable)';
$string['welcometitle'] = 'Announcement title';
$string['welcomecontent'] = 'Announcement content';
$string['welcomecontent_help'] = 'This announcement will appear at the very beginning of the course and teachers can edit it directly in Moodle at any time.';

$string['syllabusheader'] = '2. Course Syllabus';
$string['syllabustitle'] = 'Resource title';
$string['syllabusintro'] = 'Instructions / description';
$string['syllabusfile'] = 'Upload Syllabus file (Required)';
$string['syllabusfile_help'] = 'You must upload the official course Syllabus file. It is required in all formats; without it, the template configuration cannot be created.';

$string['existingheader'] = 'Existing items in the course';
$string['existingaction'] = 'If template items already exist';
$string['existingactionupdate'] = 'Update existing items (recommended, preserves uploaded syllabus if no new file is provided)';
$string['existingactionappend'] = 'Create new items at the top of the course';

$string['defaulttemplatename'] = 'Standard Course Template';
$string['defaulttemplatedesc'] = 'Base template with editable Welcome announcement, Syllabus file resource, and 17 weeks or units.';
$string['defaultwelcometitle'] = 'Welcome to the course';
$string['defaultwelcomebody'] = 'Dear students, welcome to this course. Here you will find the syllabus, study materials, and scheduled activities.';
$string['defaultwelcomehint'] = '(Teacher: click Edit -> Edit settings to customize this announcement.)';
$string['addinstitutionallogo'] = 'Add your institutional logo';
$string['addschoollogo'] = 'Add your school logo';
$string['institutionallogoalt'] = 'Institutional logo';
$string['schoollogoalt'] = 'School logo';
$string['welcomelogoslayout'] = 'Logo boxes preview';
$string['welcomelogoslayoutdesc'] = 'Both logos appear at the top level and the welcome message sits below. Drag an image into each box or directly on the course page.';
$string['logoinstitutional'] = 'Institutional logo (left)';
$string['logoinstitutional_help'] = 'Drag and drop your institutional logo image here (or drop it directly onto the left box on the course welcome banner). It fits proportionally without distortion.';
$string['logoschool'] = 'School logo (right)';
$string['logoschool_help'] = 'Drag and drop your school logo image here (or drop it directly onto the right box on the course welcome banner). It fits proportionally without distortion.';
$string['logodrophint'] = 'Drag an image here or click to select a logo';
$string['errorinvalidlogoimage'] = 'Please upload a valid image file (PNG, JPG, GIF, or WEBP).';
$string['errorlogosdisabled'] = 'Logo boxes in the welcome announcement are currently disabled by the administrator.';
$string['enablelogos'] = 'Enable logo boxes in welcome announcement';
$string['enablelogos_desc'] = 'When enabled, teachers can upload or drag-and-drop institutional and school logos into the welcome announcement. Disable this option if logos are not required.';
$string['logosstatusenabled'] = 'Welcome logo boxes: Enabled (institutional & school logo slots are shown).';
$string['logosstatusdisabled'] = 'Welcome logo boxes: Disabled (only the welcome text is shown).';
$string['enablelogosbtn'] = 'Enable logos';
$string['disablelogosbtn'] = 'Disable logos';
$string['pluginsettings'] = 'Configure logos (Settings)';
$string['logosstatusenabledmsg'] = 'Welcome logo boxes have been enabled.';
$string['logosstatusdisabledmsg'] = 'Welcome logo boxes have been disabled.';

$string['defaultsyllabustitle'] = 'Syllabus';
$string['defaultsyllabusintro'] = '<p>Download the official course syllabus. <strong>(Teacher: edit this resource to upload or replace the syllabus file.)</strong></p>';

$string['appliedweeksmsg'] = '{$a} weeks of classes';
$string['appliedunitsmsg'] = '{$a} units';
$string['templateappliedsuccess'] = 'Template applied successfully: created {$a}, the editable welcome announcement, and the Syllabus resource.';

$string['privacy:metadata:local_coursedesignfree'] = 'Stores course template definitions created or modified by users.';
$string['privacy:metadata:local_coursedesignfree:usermodified'] = 'The ID of the user who last created or modified the template.';
$string['privacy:metadata:local_coursedesignfree:timecreated'] = 'The timestamp when the template was created.';
$string['privacy:metadata:local_coursedesignfree:timemodified'] = 'The timestamp when the template was last modified.';
$string['privacy:metadata:local_coursedesignfree_crs'] = 'Stores multi-teacher tab or tile layout assignments per course.';
$string['privacy:metadata:local_coursedesignfree_crs:courseid'] = 'The ID of the course using the multi-teacher layout.';
$string['privacy:metadata:local_coursedesignfree_crs:layoutjson'] = 'JSON structure mapping enrolled teacher user IDs and names to their course sections.';
$string['privacy:metadata:local_coursedesignfree_crs:timemodified'] = 'The timestamp when the course layout was last updated.';

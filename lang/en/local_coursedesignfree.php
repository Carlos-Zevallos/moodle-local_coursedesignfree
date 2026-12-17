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
$string['usetemplatebutton'] = 'Use template';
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

$string['defaulttemplatename'] = 'Standard course template';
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
$string['pluginsettings'] = 'Configure logos (settings)';
$string['logosstatusenabledmsg'] = 'Welcome logo boxes have been enabled.';
$string['logosstatusdisabledmsg'] = 'Welcome logo boxes have been disabled.';

$string['defaultsyllabustitle'] = 'Syllabus';
$string['defaultsyllabusintro'] = '<p>Download the official course syllabus. <strong>(Teacher: edit this resource to upload or replace the syllabus file.)</strong></p>';

$string['appliedweeksmsg'] = '{$a} weeks of classes';
$string['appliedunitsmsg'] = '{$a} units';
$string['templateappliedsuccess'] = 'Template applied successfully: created {$a}, the editable welcome announcement, and the Syllabus resource.';

$string['aicoursebuilderlabel'] = 'Moodle AI course generator';
$string['aicoursebuilderdesc'] = 'An integrated Moodle AI provider was detected. Click the button below to automatically design the entire course (sections, summaries, study guides, and activities) based on your uploaded Syllabus.';
$string['createcoursewithai'] = 'Create course with AI';
$string['aicreatingprogress'] = 'Designing course with AI from syllabus...';
$string['aiverificationnoticetitle'] = 'Teacher review notice';
$string['aiverificationnotice'] = 'Dear teacher, you must verify the course content and update the information.';
$string['aiverificationack'] = 'Understood';
$string['welcometeacherfooter'] = 'Instructor: {$a}';
$string['welcometeachersfooter'] = 'Instructors: {$a}';
$string['aicoursecreatedsuccess'] = 'Course automatically designed with AI from the syllabus: {$a->sections} sections and {$a->activities} activities created.';
$string['erroraiunavailable'] = 'No active Moodle AI provider supporting text generation is configured on this site.';
$string['erroraimultiteacherblocked'] = 'AI course creation is only available when the course has at most 1 active teacher.';
$string['erroraisyllabustextempty'] = 'Could not extract readable text from the uploaded syllabus. Please upload a text-selectable PDF, DOCX, or TXT file.';
$string['erroraigenerationfailed'] = 'Moodle AI failed to generate the course design: {$a}';
$string['erroraiinvalidplan'] = 'The AI response could not be parsed into a valid course structure. Please try again.';
$string['aifallbackpagetitle'] = 'Study guide: {$a}';
$string['yachaiprogressheading'] = 'Designing course with YachAI';
$string['yachaiworking'] = 'Generating with YachAI...';
$string['yachaidone'] = 'Generated';
$string['yachaifallback'] = 'Created from syllabus';
$string['backtocourse'] = 'Back to course';
$string['pptxresourcetitle'] = 'Slides (PPT): {$a}';
$string['pptxresourceintro'] = 'Downloadable PowerPoint (.pptx) presentation generated for {$a}.';
$string['pptxslidepurpose'] = 'Learning purpose and teaching strategy';
$string['pptxslidecontents'] = 'Core syllabus topics';
$string['pptxslideactivity'] = 'Activities, evidence, and references';
$string['defaultactivitysubtitle'] = 'Practical activity and learning evidence';
$string['defaultfinalproduct'] = 'Final integrative evaluation product';
$string['aiforumtitle'] = 'Academic forum: {$a}';
$string['aiforumintro'] = 'Share your analysis, legal/technical arguments, and questions on: {$a}.';
$string['aiassigntitle'] = 'Applied practice: {$a}';
$string['aiassignintro'] = 'Complete and submit the scheduled practical activity for {$a}.';
$string['aimethodologyevaltitle'] = 'Methodology, evaluation, and bibliography';
$string['aimethodologyevalintro'] = 'General course guidelines, assessment criteria, and references extracted from the syllabus.';
$string['aicomp_competencies'] = 'Competencies';
$string['aicomp_methodology'] = 'Teaching methodology';
$string['aicomp_evaluation'] = 'Assessment and grading system';
$string['aicomp_bibliography'] = 'General bibliography';
$string['aisummary_strategy'] = 'Teaching strategy:';
$string['aisummary_product'] = 'Product / evidence:';
$string['aiguide_unit'] = 'Unit:';
$string['aiguide_strategy'] = 'Methodology / strategy:';
$string['aiguide_topics'] = 'Syllabus topics';
$string['aiguide_product'] = 'Learning product / evidence';
$string['aiguide_references'] = 'Bibliographic references';
$string['aipptx_strategy'] = 'Teaching strategy: {$a}';
$string['aipptx_evidence'] = 'Evidence / product: {$a}';
$string['aipptx_defaultactivity'] = 'Participate in the weekly practical activities and forums.';
$string['aipptx_biblio'] = 'Bibliography: {$a}';
$string['aipptx_filenameprefix'] = 'Slides_S';
$string['aidomain_legal'] = 'legal research';
$string['aidomain_career'] = 'professional training in {$a}';
$string['aidomain_course'] = 'academic context of {$a}';
$string['aidomain_in'] = 'within {$a}';
$string['aidomain_to'] = 'to {$a}';
$string['aiforum_casetitle'] = 'Case analysis forum: {$a}';
$string['aiforum_debatetitle'] = 'Discussion forum: {$a}';
$string['aiforum_unitclause'] = ' corresponding to {$a}';
$string['aiforum_introlead'] = 'Welcome to the discussion forum for <strong>{$a->section}</strong>: {$a->topic}. This space is dedicated to reflective analysis and reasoned discussion on <strong>{$a->concepts}</strong> {$a->domainin}.';
$string['aiforum_instrheading'] = 'Participation instructions:';
$string['aiforum_instr1'] = 'Participate actively in the discussion threads for {$a}.';
$string['aiforum_instr2'] = 'Support your contributions using the reviewed concepts on {$a->concepts}{$a->unitclause}.';
$string['aiforum_instr3'] = 'Reply constructively and respectfully to at least one classmate to enrich the discussion.';
$string['aiassign_evaltitle'] = 'Practical evaluation: {$a}';
$string['aiassign_evallead'] = 'In this practical evaluation for <strong>{$a->section}</strong>, you will demonstrate mastery of <strong>{$a->concepts}</strong> applied {$a->domainto}.';
$string['aiassign_worktitle'] = 'Practical workshop: {$a}';
$string['aiassign_workgoal_prod'] = 'prepare the workshop deliverable ({$a})';
$string['aiassign_workgoal_default'] = 'complete the applied exercises and analyze the results';
$string['aiassign_worklead'] = 'In this practical workshop for <strong>{$a->section}</strong>, you will apply concepts on <strong>{$a->concepts}</strong> to {$a->goal} {$a->domainin}.';
$string['aiassign_practtitle'] = 'Applied practice: {$a}';
$string['aiassign_practgoal_prod'] = 'submit the requested deliverable ({$a})';
$string['aiassign_practgoal_default'] = 'solve the proposed cases and exercises based on session contents';
$string['aiassign_practlead'] = 'In this practical activity for <strong>{$a->section}</strong>, you will work with the foundations of <strong>{$a->concepts}</strong> to {$a->goal} {$a->domainin}.';
$string['aiassign_bulletshead'] = 'Development and submission guidelines:';
$string['aiassign_bullet_strategy'] = 'Complete the activity according to the syllabus methodology: {$a}.';
$string['aiassign_bullet_default'] = 'Follow the indicated procedures using the presentation and study guide for {$a}.';
$string['aiassign_bullet_prod'] = 'Deliverable or product to submit: <strong>{$a}</strong>.';
$string['aiassign_bullet_attach'] = 'Attach your file with complete work, tables or interpretations, and conclusions before the due date.';
$string['aiprompt_product'] = 'Expected product or deliverable: {$a}.';
$string['aiprompt_template'] = 'For the university course "{$a->course}", design a learning activity or resource on "{$a->section}"{$a->unit}. Syllabus contents: {$a->topics}. {$a->product}';

$string['privacy:metadata:local_coursedesignfree'] = 'Stores course template definitions created or modified by users.';
$string['privacy:metadata:local_coursedesignfree:usermodified'] = 'The ID of the user who last created or modified the template.';
$string['privacy:metadata:local_coursedesignfree:timecreated'] = 'The timestamp when the template was created.';
$string['privacy:metadata:local_coursedesignfree:timemodified'] = 'The timestamp when the template was last modified.';
$string['privacy:metadata:local_coursedesignfree_crs'] = 'Stores multi-teacher tab or tile layout assignments per course.';
$string['privacy:metadata:local_coursedesignfree_crs:courseid'] = 'The ID of the course using the multi-teacher layout.';
$string['privacy:metadata:local_coursedesignfree_crs:layoutjson'] = 'JSON structure mapping enrolled teacher user IDs and names to their course sections.';
$string['privacy:metadata:local_coursedesignfree_crs:timemodified'] = 'The timestamp when the course layout was last updated.';

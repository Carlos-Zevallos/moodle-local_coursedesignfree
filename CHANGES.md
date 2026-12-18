# Changelog

## 1.2.0 (2026-12-18)
- Fixed PowerPoint (.pptx) OOXML slide deck structure (<p:txStyles>, <p:defaultTextStyle>, theme fmtScheme, presProps, viewProps, tableStyles, <a:endParaRPr>, UTF-8 sanitization) so downloaded files open cleanly in Microsoft 365 PowerPoint without repair prompts.
- Enforced resource mainfile sortorder and automatic repair of existing .pptx resources on upgrade.

## 1.1.0 (2026-12-17)
- Updated Course Design Free (`local_coursedesignfree`) with all Moodle Plugin Submission Guidelines compliance fixes, optional Moodle Core AI & YachAI syllabus course builder, adaptive logo slots (`240px x 120px`), and full `get_string()` localization.
- Removed external shell-process execution during PDF extraction and switched .pptx temp creation to make_request_directory().

## 1.0.0 (2026-12-14)
- Initial free Moodle Marketplace release of Course Design Free (`local_coursedesignfree`).
- Includes single-teacher (17 automatic weeks or configurable units) and multi-teacher (Tabs/Tiles) layouts.
- Non-destructive updates preserving existing course activities, student submissions, and grades.
- Editable Welcome banner with optional drag-and-drop logo slots (`enablelogos` admin setting) and mandatory Syllabus resource.

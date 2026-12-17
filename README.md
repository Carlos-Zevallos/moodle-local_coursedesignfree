# Course Design Free (`local_coursedesignfree`)

A **free, GPLv3-licensed** Moodle local plugin (`local_coursedesignfree`) that enables teachers, course creators, and administrators to build reusable course templates, apply them directly from any course via the **Use template** button, and optionally generate full syllabus-based course structures using integrated Moodle AI (Moodle Core AI or YachAI).

## Requirements

- **Moodle**: 4.0 to 5.3 (`$plugin->requires = 2022041900`, `$plugin->supported = [400, 503]`)
- **Database**: MySQL, MariaDB, or PostgreSQL (all queries use Moodle's `$DB` cross-database DML API)
- **PHP**: 8.0 or higher with `dom` and `zip` extensions enabled
- **Optional**: `format_onetopic` (OneTopic course format) if you prefer native OneTopic tabs for multi-teacher courses; otherwise the built-in tabbed and tiled layouts work out of the box with core `topics` format.

## Features

1. **In-course "Use template" button & navigation link**
   - Displayed on course pages for users with the `local/coursedesignfree:apply` capability (`editingteacher`, `coursecreator`, `manager`).
   - Registered under the Course secondary navigation menu.

2. **Flexible Course Structure (Single-teacher & Multi-teacher)**
   - **Single teacher (0 or 1 active teacher)**:
     - **By weeks**: switches course format to `weeks` and creates **17 weeks of classes** automatically (`Week 1` to `Week 17`, or automatic calendar dates).
     - **By units**: switches course format to `topics` and creates the configured number of units (4 by default, 1 to 30).
   - **Multiple teachers (> 1 active `editingteacher` / `teacher` enrolled)**:
     - Displays only **Tabs by teacher** and **Tiles by teacher** structure options.
     - Inside each teacher tab/tile, lets you choose **By weeks** (17 automatic weeks) or **By units** (4 units by default).
     - Displays only the teacher's full name on each main tab/tile.

3. **Non-Destructive Course Updates (Preserves Existing Content)**
   - Applying a template updates section names/formats and adds or updates the welcome announcement and Syllabus resource in Section 0 without deleting existing activities, student submissions, or grades in course sections.
   - Only trailing sections that are completely empty (no modules and no summary text) are trimmed when reducing section count.

4. **Editable Welcome Banner with Optional Drag-and-Drop Logo Slots**
   - Placed first in **General (Section 0)**, automatically populated with the Syllabus Sumilla extract (when using the default welcome text) and an auto-detected footer listing all enrolled course teachers (`Instructor:` / `Instructors:`).
   - When enabled by the site administrator, displays two symmetric side-by-side free logo dropzones at the top (**Institutional logo** on the left, **School logo** on the right) and the welcome message underneath.
   - Teachers can drag and drop their own logo images directly onto the boxes inside the course (or upload them in the template form); images scale proportionally (`object-fit: contain`) without clipping or distortion.
   - Administrators can enable or disable logo slots globally under **Site administration → Plugins → Local plugins → Course Design Free** and **Site administration → Courses → Manage course templates**.

5. **Mandatory Syllabus Resource & Optional Moodle AI Course Builder**
   - Placed second in **General (Section 0)** across all formats.
   - When the site has an active Moodle Core AI provider or YachAI (`local_yachai`) and the course has at most one active teacher, teachers can click **Create course with AI** to automatically populate section summaries, downloadable PowerPoint slides (`.pptx`), study guides (`mod_page`), forums (`mod_forum`), and assignments (`mod_assign`) from the uploaded Syllabus, displaying a teacher-only verification notice popup modal.

## Installation

### Option 1: Install from ZIP in Moodle
1. Upload `local_coursedesignfree.zip` under **Site administration → Plugins → Install plugins**.
2. Follow the database upgrade wizard and configure the optional welcome logos setting if desired.

### Option 2: Manual Installation
1. Copy the `coursedesignfree` directory to `<moodle_root>/local/coursedesignfree`.
2. Visit **Site administration → Notifications** to complete installation.
3. Purge caches if needed (**Site administration → Development → Purge all caches**).

## Bug Reports & Support

- Source repository: <https://github.com/Carlos-Zevallos/moodle-local_coursedesignfree>
- Issue tracker: <https://github.com/Carlos-Zevallos/moodle-local_coursedesignfree/issues>

## Privacy API

Implements Moodle's Privacy API (`\local_coursedesignfree\privacy\provider`) covering both `local_coursedesignfree` and `local_coursedesignfree_crs` database tables.

## License

This plugin is licensed under the **GNU General Public License v3.0 or later** (`GPL-3.0-or-later`). See [LICENSE](LICENSE).

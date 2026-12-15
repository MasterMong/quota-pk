# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

This is a Thai-language student registration system for Phukhieo School's quota admission program. Students authenticate using their student ID and national ID (CID), then rank up to 3 study plans. Criteria (GPA, behavior, failed grades) decide which plans a student may apply to (enforced in `submitChoices()`); a committee records the assigned plan later.

## Development Commands

### Setup
```bash
# Install PHP dependencies
composer install

# Configure environment
cp .env.example .env
# Edit .env with your database credentials

# Import database schema and seed data
# Access: install.php?confirm=yes (creates tables and inserts default plans)
```

### Development
This is a traditional PHP application without a build process. Use a PHP development server:

```bash
# Run local development server
php -S localhost:8000

# Or use with specific host
php -S 127.0.0.1:8000
```

### Dependencies
- PHP 8.0+
- MySQL 8.0+
- Composer packages:
  - `vlucas/phpdotenv` (environment configuration)
  - `symfony/var-dumper` (dev debugging)

## Architecture

### Core Flow
1. **Authentication** (`auth.php`) - Validates student via student_id + CID lookup
2. **Account Agreement** (`account.php`) - Shows terms, stores agreement in session
3. **Plan Selection** (`choose.php`) - Student ranks 1-3 plans, answers their questions, confirms once with a code
   - **NEW:** Plans can now have yes/no questions that students must answer before confirming
4. **Confirmation** (`info.php`) - Shows all chosen plans in rank order
5. **Public Views** (`students.php`, `statistics.php`) - List applicants (1st choice only) and show statistics
6. **Committee** (`committee.php`) - Password page: choices with grades (no national ID), CSV export, record `assigned_plan`. Returns 404 unless `STAFF_PASSWORD_HASH` is set in `.env`. 10 wrong passwords lock sign-in for everyone for 15 minutes (see README)
7. **Placement simulator** (`simulate.php`) - Hidden, read-only trial of placement methods, linked from nowhere. Returns 404 unless `?key=` matches `SIMULATE_KEY` in `.env` (24+ characters). Shows names and placements without grades; give the link to staff only, because changing seats still shows who ranks above whom. Pure logic in `functions/Simulate.php`, tested by `php tests/simulate_test.php`

### Database Schema

**students** table:
- Stores student records imported from school system
- Key fields: `student_id`, `cid`, `name`, `room`, `student_number`
- Academic data: `GPAX`, `GPA_MAT`, `GPA_SCI`, `GPA_ENG`, `GPA_Fail`, `behavior_pass`
- Choices: `plan` (1st), `plan2`, `plan3` (plans.code, empty = none); `assigned_plan` = committee result

**plans** table:
- Academic plans students can choose from
- Requirements: `min_GPAX`, `min_GPA_MAT`, `min_GPA_SCI`
- Flags: `allow_ungrade`, `allow_not_meet_req`, `allow_behavior_fail`
- Display: `name`, `img_cover`, `color`, `order`
- `active`: 0 hides a past year's plan without deleting it

**system_settings** table:
- Controls registration window: `registration_enabled`, `registration_start_date`, `registration_end_date`

### Key Functions (functions/)

**Auth.php**:
- `Auth($conn, $studentId, $cid)` - Authenticates student by matching both IDs
- `getStudent($conn, $studentId)` - Fetches student with joined plan details

**Plan.php**:
- `MAX_CHOICES` - 3
- `getPlans($conn)` - Active plans with `num_first` and `num_all`
- `planCriteria($student, $plan)` / `meetsPlan($student, $plan)` - Decide who may apply; `submitChoices()` rejects a plan the student does not meet
- `studentChoices($student)` - Chosen plan codes in rank order
- `submitChoices($conn, $studentId, $codes, $answers)` - Validates and saves once; returns an error message or null
- `getPlanQuestions`, `getStudentQuestionAnswers`

**Student.php**:
- `getStudentsWithPlans($conn, $selectedRoom)` - Lists all applicants with optional room filter

**StaffLogin.php**:
- `staffLogin($password, $hash, $file, $now)` - Committee sign-in with a global lockout counter kept outside the web root

**Setting.php**:
- `getSystemSettings($conn)` - Retrieves registration window configuration

### Session Management
- `$_SESSION['studentId']` stores authenticated student's DB id (not student_id)
- `$_SESSION['agree']` tracks terms acceptance
- Flow redirects: auth → account → choose → info

### Component System
- `functions/View.php` - Display helpers only (no rules): plan colours by plan code (`PLAN_COLORS`), `planStyle`, `planShortName`, `planNameHtml`, `registrationPhase`, `thaiDate`, `planCriteriaView`, chips
- `components/planCard.php` - Plan card of step 2 (included in loop); `components/profileInfo.php` - step 1 student and grade panel (loads the student itself if the page did not); `components/studentCard.php`, `components/stepper.php`
- `helper/source/` - Shared page pieces: `head.php` (set `$pageTitle` first), `header.php`, `footer.php`, `scripts.php` (include once at the end of each page)

### Frontend
- Direction "Clear Navy" (spec `03-ui-clear-navy.md`): one stylesheet `helper/app.css` with CSS variables, 16px body text, 48px tap targets, mobile first
- Bootstrap 5.0.2 (local `helper/bootstrap/`) for grid, modal and collapse
- Everything is self-hosted in `helper/vendor/`: Noto Sans Thai (fonts), Bootstrap Icons (icons, used instead of text check marks), Chart.js (statistics page). No CDN, no AOS, no Font Awesome
- `choose.php` is one page with client-side steps (pick, then review and confirm); the code dialog and the tick box sit in front of the single POST. The server still checks everything again
- `index.php` shows the closing date with a small countdown; the server checks the registration window too

## Configuration

### Environment Variables (.env)
```
DB_HOST=127.0.0.1
DB_NAME=quota
DB_USER=root
DB_PASS=your_password

# Optional Symfony var-dumper server
VAR_DUMPER_FORMAT=server
VAR_DUMPER_SERVER=127.0.0.1:9912

# External regulation document URL
# empty = the regulations button and menu item are hidden
REGULATION_URL=

# Download link of form นร.01.1 (change of plans after applying); empty = no link
# Both links must start with http:// or https://
FORM_NR011_URL=
```

### Database Connection (config/db.php)
- Sets timezone to Asia/Bangkok
- Checks for vendor directory, dies with Thai error if missing
- Loads environment variables via phpdotenv
- Creates PDO connection with UTF-8MB4 charset
- Sets error mode to exceptions

## Important Implementation Details

### Selection Rules
- 1-3 different active plans, ranked; any group may be mixed
- Criteria decide who may apply: only plans the student meets can be chosen (enforced in `submitChoices()`)
- Registration window (`system_settings`) is checked on the server as well as in the page
- One submission only; changes require form นร.01.1 at the school office

### Vendor Directory Check
The application explicitly checks for the `vendor/` directory in `config/db.php:5-7` and displays a Thai error message instructing users to run `composer install` if missing. Never commit vendor/ to git.

### Thai Language
All user-facing text, error messages, and database content are in Thai. Maintain this convention when adding features or messages.

### Asset Paths
- Plan images: `helper/plan/` (referenced by `plans.img_cover`)
- School media: `helper/media/` (logos)
- Favicon files: `favicon/`
- Bootstrap files: `helper/bootstrap/`

## Database Seeding
The `quota.sql` file includes INSERT statements for:
- 7 study plans (p10sci, comai, scimath, artmath, chinese, career, cpall)
- Default system_settings record with 2024-12-09 to 2024-12-11 registration window
- **NEW:** Tables for plan questions (`plan_questions`) and student answers (`student_question_answers`)

When working with the database, maintain UTF-8MB4 encoding throughout.

## Upgrading an existing database
Back it up, then run `migrations/2570_three_plan_choices.sql` (safe to run again). It adds missing columns, adds or updates this year's 7 plans and hides all other plans.

## New database
Load `quota.sql` without its `CREATE DATABASE` and `USE` lines, then the migration.

## Importing students
`tools/import_students.php` (command line only) reads one stdin stream (`#GRADES` + grades CSV, then `#IDENTITY` + identity CSV): `--dry-run`, then `--commit`. It replaces all student rows and refuses once anyone has applied. Its output must never show national IDs, names or grades. A blank or `#` error cell in the grade columns E, O, AE, AM or the behaviour column F is stored as 0 (students with outstanding results; GPA_Fail = 1 if a grade cell was filled) and listed as `zero-filled students: N` with sheet row and column letters.

Show grades on screen and in exports with `formatGpa` (2 decimals, cut, never rounded).

## Tests
`php tests/choices_test.php` and `php tests/import_test.php` (deletes all students) against a database whose name ends in `_test`, loaded from `quota.sql`.

## Plan questions
Optional yes/no questions per plan (`plan_questions`, `student_question_answers`); see `PLAN_QUESTIONS_GUIDE.md`.

```sql
INSERT INTO `plan_questions` (`plan_code`, `question`, `order`, `required`)
VALUES ('scimath', 'คุณมีความสนใจในวิทยาศาสตร์หรือไม่?', 1, 1);
```

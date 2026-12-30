# BigBlueButton attendance for Moodle (`local_bbbattendance`)

![CI](https://github.com/MartinPirate/moodle-local_bbbattendance/actions/workflows/moodle-ci.yml/badge.svg)

**Requirements:** Moodle 5.0 · PHP 8.2+ · core `mod_bigbluebuttonbn` · **Maturity:** Beta (0.1.0)

![Course attendance report: KPI cards, attendance rate per session, student table and session list](docs/screenshots/01-course-report.png)

Moodle's built-in BigBlueButton activity records that a student clicked "Join". It does not say
whether they stayed for 5 minutes or 90, and it gives the gradebook nothing. This plugin turns the
join/leave trail Moodle already stores into real attendance: minutes present per student per
session, a present/absent call against a threshold you set, teacher reports with charts and CSV
export, a gradebook column and a completion signal. It needs no extra BigBlueButton server
configuration.

## Contents

- [Why](#why)
- [Features](#features)
- [How it works](#how-it-works)
- [How minutes are computed](#how-minutes-are-computed)
- [Why a local plugin](#why-a-local-plugin-not-a-report-plugin)
- [Requirements](#requirements)
- [Installation](#installation)
- [Configuration](#configuration)
- [Usage by role](#usage-by-role)
- [Demo data](#demo-data-no-bigbluebutton-server-needed)
- [Privacy and data](#privacy-and-data)
- [Security notes](#security-notes)
- [Testing](#testing)
- [Known limits](#known-limits)
- [Status and roadmap](#status-and-roadmap)
- [Contributing and issues](#contributing-and-issues)
- [Licence](#licence)

## Why

Live classes need proof that students attended. Accreditation bodies, sponsors and student-finance
offices ask for it, and so do teachers chasing disengaged students. I spent two years on a
Moodle + BigBlueButton platform serving more than 200,000 students, and "who actually attended?"
was a weekly question there. This plugin answers it from data Moodle already stores.

## Features

### Course attendance report

Each course gets a **Live class attendance** page (*Course > More > Live class attendance*). It shows:

- four KPI cards: sessions held, average attendance, students who reached the completion
  threshold, and students **at risk** (overall attendance below half the completion threshold);
- an **attendance rate per session** chart (core chart API): bars for the share of students
  present, a line for the average share of the session attended;
- a **student table** with sessions present, time in class, overall attendance and a status badge
  (*Threshold met*, *Below threshold*, *At risk*);
- a **session list** with each session's date, length, rate and how many students were present.
  Sessions whose end had to be estimated are labelled.

Buttons on the page export the table, recompute on demand (*Recompute now*, managers only) and
open the course rules.

![Course report](docs/screenshots/01-course-report.png)
*The course report for six sessions across two BigBlueButton activities (demo data).*

### Per-activity tabs

Tabs across the top narrow the whole report, cards and chart included, to one BigBlueButton
activity. A request for an activity from another course is refused.

![Activity tab](docs/screenshots/02-activity-report.png)
*The "Weekly live lecture" tab: the same cards, chart and tables for one activity.*

### Session detail

Every session has its own page: present / joined / average-time cards, a "how long students
stayed" histogram, and per-student joins, first join, last leave, time in class and share of the
session. Rejoins are flagged, and a missing leave shows as *no leave logged*.

![Session detail](docs/screenshots/03-session-detail.png)
*One session. The end was estimated from the last leave, so the page says so.*

### CSV and other exports

The course, activity and session tables export through Moodle's dataformat API, so every installed
dataformat works (CSV, Excel, ODS, JSON, HTML, PDF). The format name is checked
against the installed dataformat plugins before export.

### Gradebook column

When enabled, the plugin keeps a **Live class attendance** grade item (0–100) in the course
gradebook holding each student's overall attendance. Overall attendance is either the *share of
sessions attended* or the *share of minutes attended*. Grades are written only when they change,
a locked column is left alone, and switching the column off removes the item.

![Gradebook column](docs/screenshots/04-gradebook-column.png)
*The "Live class attendance" column in the teacher's grader report.*

![Student grade report](docs/screenshots/07-student-grade.png)
*What a student sees: the same item in their own user report, counted towards the course total
like any other manual item.*

### Completion signal

When a student's overall attendance reaches the **completion threshold**, the plugin:

- fires `\local_bbbattendance\event\attendance_threshold_met` once, so badges, notifications and
  other plugins can listen;
- optionally marks a linked activity complete through the completion API. Only activities with
  manual completion tracking can be linked, so the tick never fights an activity's own rules.

Once earned, the signal is kept. Later absences do not take it away.

### Course rules

Teachers with the manage capability override the site defaults per course: present threshold,
overall method, gradebook column, completion threshold and the linked activity. Saving recomputes
the course straight away.

![Course attendance rules](docs/screenshots/05-course-settings.png)
*Course rules. "Save and recompute" applies them at once.*

### Site defaults

Administrators set the defaults for every course, plus the two session-detection values that apply
site-wide.

![Site settings](docs/screenshots/06-site-settings.png)
*Site administration > Plugins > Local plugins > BigBlueButton attendance.*

### Near-real-time updates and clean-up

- Observers on `meeting_joined`, `meeting_left` and `meeting_ended` queue an ad hoc recompute of
  the course. Moodle's task queue deduplicates it, so a busy class queues one task, not hundreds.
- A scheduled task runs every 15 minutes as a safety net and only touches courses with new
  evidence.
- Deleting a BigBlueButton activity or a course removes its computed rows.

## How it works

```mermaid
flowchart TD
    A["bigbluebuttonbn_logs<br/>(Join, Logout, Summary rows)"] --> LR["log_reader"]
    E1["meeting_left event"] --> OB["observer"]
    E2["meeting_ended event"] --> OB
    E0["meeting_joined event"] --> OB
    OB -->|"leave / end"| M["local_bbbattendance_mark<br/>(mark_store)"]
    OB -->|"queue_course"| AH["Ad hoc task<br/>recompute_course (deduplicated)"]
    ST["Scheduled task<br/>recompute_attendance (every 15 min)"] --> RS
    AH --> RS["recompute_service<br/>(per-course lock, one transaction per activity)"]
    LR --> RS
    M --> RS
    RS --> SD["session_detector<br/>groups evidence into sessions"]
    SD --> IM["interval_math<br/>clip and merge intervals"]
    IM --> AR["attendance_rules<br/>present / overall %"]
    AR --> DB["local_bbbattendance_session / _att / _result<br/>(attendance_store)"]
    DB --> GP["grade_pusher<br/>Live class attendance grade item"]
    DB --> CS["completion_signal<br/>event + linked activity"]
    DB --> RP["Reports<br/>report.php, session.php, CSV"]
```

## How minutes are computed

Evidence comes from four sources, all optional:

| Source | Written by | Meaning |
|---|---|---|
| `bigbluebuttonbn_logs` rows with `log = 'Join'` | core, on every join | a join |
| `bigbluebuttonbn_logs` rows with `log = 'Logout'` | imports / some integrations | a leave |
| `bigbluebuttonbn_logs` rows with `log = 'Summary'` | core, from the BBB learning-analytics callback | per-attendee `joins[]` / `leaves[]` timestamps (ISO, unix s or ms) |
| `local_bbbattendance_mark` | this plugin's observers | `leave` from `meeting_left`, `end` from `meeting_ended` |

In Moodle 5.0, core writes only *joins* to `bigbluebuttonbn_logs`. "Left" and "ended" exist only as
Moodle events, so the plugin catches them with observers and stores them as marks.

For each BigBlueButton activity, all evidence is sorted and grouped into **sessions**:

1. A session starts at its first join. If a join comes more than the **session gap** (default
   60 min) after the session's last activity, it starts a new session.
2. A **meeting-ended** mark closes the session at that moment. Without one, the session ends at its
   last logged activity. If no leave was logged at all, it ends at start + the **assumed session
   length**. The report labels both of these as estimated ends.
3. Each join opens an interval and each leave closes that user's oldest open interval (FIFO). Two
   tabs therefore give overlapping intervals.
4. A join with **no leave** stays open until the session end.
5. Each user's intervals are clipped to the session window and **merged**, so overlaps count once.
   The covered seconds are the minutes present.
6. `percent = seconds present / session length`, capped at 100. **Present** means
   `percent ≥ threshold`. The comparison is in hundredths, so 69.999… does not fail a 70 % rule.
7. Overall attendance is either `sessions present / sessions held` or
   `minutes present / minutes held`. Students who never joined count as 0.

The rules live in pure classes (`interval_math`, `session_detector`, `attendance_rules`) with no
database access, so every case is unit tested directly. Recomputing matches sessions on their
start time, so session ids and report links stay stable. All writes for an activity happen in one
transaction, and a per-course lock stops the scheduled task and an ad hoc task from recomputing the
same course at the same time.

Grades: Moodle accepts *raw* grades only from activity modules (`grade_item::is_raw_used()` is true
only for `itemtype = 'mod'`). The plugin therefore owns a manual-type grade item tagged
`itemmodule = 'bbbattendance'` and writes final grades into it. Grades are only written when they
change. If a teacher locks the column, it is left alone. Manual edits to the column are overwritten
at the next recompute.

## Why a local plugin (not a report plugin)

The feature does more than report. It owns tables, observes events, runs tasks, writes grades and
drives completion, which is what `local_*` is for. A `report_*` plugin would get the course
"Reports" menu entry for free but would still need everything else. The report pages are added to
course navigation through `extend_navigation_course`.

## Requirements

| | |
|---|---|
| Moodle | 5.0 (`$plugin->requires = 2025041400`, `supported = [500, 500]`) |
| PHP | 8.2 or later |
| Dependency | core `mod_bigbluebuttonbn`, enabled under *Site administration > Plugins > Activity modules > Manage activities* (it ships disabled) |
| Database | any Moodle-supported database; CI runs PostgreSQL and MySQL |
| Cron | Moodle cron must run, for the ad hoc and scheduled recompute tasks |

## Installation

**From the Moodle plugins directory** (after approval): download the ZIP from
<https://moodle.org/plugins/local_bbbattendance>, or install it from
*Site administration > Plugins > Install plugins*.

**From a ZIP**: download the latest release ZIP from
<https://github.com/MartinPirate/moodle-local_bbbattendance/releases> and upload it under
*Site administration > Plugins > Install plugins*. The ZIP holds a single `bbbattendance/` folder.

**From Git**:

```bash
cd /path/to/moodle
git clone https://github.com/MartinPirate/moodle-local_bbbattendance.git local/bbbattendance
php admin/cli/upgrade.php --non-interactive
```

Either way, finish the install at *Site administration > Notifications* (or with the CLI upgrade
above). Existing BigBlueButton join logs are picked up by the next scheduled run, or straight away
with `php local/bbbattendance/cli/recompute.php --all`.

## Configuration

### Site settings

*Site administration > Plugins > Local plugins > BigBlueButton attendance* (`settings.php`).

| Setting | Key | Default | Meaning |
|---|---|---|---|
| Present if attended at least | `threshold` | 70 % | A student is present in a session when their merged time is at least this share of the session length. 5–100 % in steps of 5. |
| Completion threshold | `completionthreshold` | 70 % | Overall attendance that fires the completion signal. 5–100 % in steps of 5. |
| Overall attendance is | `grademethod` | Share of sessions attended | *Share of sessions attended* (sessions present / sessions held) or *Share of minutes attended* (minutes present / minutes held). Also the gradebook value. |
| Gradebook column | `pushgrades` | Yes | Keep the "Live class attendance" grade item (0–100) in each course gradebook. |
| Session gap (minutes) | `sessiongap` | 60 | A join more than this many minutes after the last activity in a room starts a new session. Clamped to 5–1440. Site-wide only. |
| Assumed session length (minutes) | `defaultduration` | 60 | Used only when a session has joins but no leave or meeting end was ever logged. Clamped to 5–720. Site-wide only. |

The first four are defaults that each course can override.

### Course rules

*Course > More > Live class attendance > Attendance rules* (`coursesettings.php`,
`classes/form/course_settings.php`). Needs `local/bbbattendance:manage`. Values start from the site
defaults; they are stored in `local_bbbattendance_course`.

| Field | Default | Notes |
|---|---|---|
| Present if attended at least | site `threshold` | 5–100 % |
| Overall attendance is | site `grademethod` | sessions or minutes |
| Gradebook column ("Push overall attendance to the gradebook") | site `pushgrades` | unticking removes the grade item |
| Completion threshold | site `completionthreshold` | 5–100 % |
| Mark this activity complete | None | lists only activities in this course with manual completion tracking; anything else is rejected on save |

"Save and recompute" stores the rules and recomputes attendance, the gradebook column and the
completion signal at once.

## Usage by role

**Administrator**

1. Enable BigBlueButton (*Manage activities*) and install the plugin.
2. Set the site defaults and the two session-detection values.
3. Optionally adjust who holds the three capabilities (see [Security notes](#security-notes)).
4. Make sure cron runs. For a backfill or a check, run
   `php local/bbbattendance/cli/recompute.php --courseid=ID` (or `--all`).

**Teacher**

1. Run live classes with the normal BigBlueButton activity. Nothing changes for students.
2. Open *Course > More > Live class attendance* to see the course report; use the tabs for one
   activity and click a session for its detail page.
3. Export any table, or press *Recompute now* after a class to refresh without waiting for cron.
4. Editing teachers can change the course rules, turn the gradebook column on or off and link a
   manual-completion activity (for example a "Live class attendance requirement" page used in
   course completion or access restrictions).

Non-editing teachers have `view` by default, so they see reports and exports but cannot change
rules or recompute.

**Student**

Students join BigBlueButton as usual. Their attendance shows up as the "Live class attendance"
item in their grade report, and, if the teacher linked one, as a completed activity once they
reach the completion threshold. Students do not see the attendance reports.

## Demo data (no BigBlueButton server needed)

```bash
php local/bbbattendance/cli/seed_demo.php --shortname=BBB101      # or --courseid=2
php local/bbbattendance/cli/recompute.php --courseid=2            # or --all
```

The seeder:

- enables BigBlueButton (it ships disabled) and makes sure 20 students and a teacher are enrolled;
- creates two activities, **Weekly live lecture** (4 × 90 min) and **Tutorial clinic** (2 × 60 min);
- inserts realistic `Join`/`Logout` rows for 6 sessions. The students behave differently: steady,
  late joiners, drop-and-rejoin, two tabs, early leavers, a chronic absentee, and some closed
  browsers with no leave;
- leaves the meeting-ended mark off one session, so the report shows an estimated end;
- adds a manual-completion page linked to the completion signal, then recomputes.

Re-running it replaces the demo rows. Run it on a test site only.

## Privacy and data

The plugin reads BigBlueButton join records that core already stores and writes, per student and
session, the seconds present, percentage and present/absent result. Nothing is sent outside the
Moodle site.

| Table | Holds |
|---|---|
| `local_bbbattendance_session` | detected sessions per activity (start, end, how the end was found, participant count); no personal data |
| `local_bbbattendance_att` | per user and session: seconds present, percentage, present/absent |
| `local_bbbattendance_result` | per user and course: overall attendance, completion state and time |
| `local_bbbattendance_mark` | leave/end moments captured from BigBlueButton events |
| `local_bbbattendance_course` | per-course rules; no personal data |

The Privacy API provider (`classes/privacy/provider.php`) declares the three user tables and a link
to `core_grades` (the attendance grade), and implements export plus deletion per user, per list of
users and per whole context.

## Security notes

Capabilities (`db/access.php`), all at course context:

| Capability | Default archetypes | Grants |
|---|---|---|
| `local/bbbattendance:view` | teacher, editingteacher, manager | see the reports and export them (`RISK_PERSONAL`) |
| `local/bbbattendance:manage` | editingteacher, manager | change course rules and trigger a recompute (`RISK_PERSONAL`) |
| `local/bbbattendance:betracked` | student | marks whose attendance is counted |

Page checks, verified in code:

- `report.php` and `session.php` call `require_login($course)` and require `view`. The
  *Recompute now* action also calls `require_sesskey()` and requires `manage`.
- `coursesettings.php` calls `require_login($course)` and requires `manage`; the form is a
  `moodleform`, which checks the session key on submit, and validation rejects a linked activity
  that is not in the offered list.
- Request parameters are typed (`PARAM_INT` / `PARAM_ALPHA`); an activity id from another course is
  refused, and export formats must match an installed dataformat plugin.
- The navigation link is only added for users with `view`.
- Only active enrolments holding `betracked` are counted, so teachers who join a room never show
  up as students.

## Testing

```bash
php admin/tool/phpunit/cli/init.php
vendor/bin/phpunit --testsuite local_bbbattendance_testsuite
```

`OK (59 tests, 159 assertions)` on Moodle 5.0.12, PHP 8.4, MySQL 9.6.

| File | Covers |
|---|---|
| `interval_math_test` | merging overlapping, touching, contained, unsorted and reversed intervals; clipping; covered seconds; percent bounds |
| `session_detector_test` | end markers, two-tab overlap, drop-and-rejoin, missing leave until meeting end, missing leave without a marker, no leaves → assumed length, gap splitting, time after the end not counted, orphan leaves, unsorted input |
| `attendance_rules_test` | inclusive threshold, float noise, sessions vs minutes method, completion requiring held sessions |
| `recompute_service_test` | stored percentages and presence, a threshold change re-marking students, grade push (both methods), grade item removal, completion event fired once plus the linked activity ticked, stable session ids, stale session removal, analytics Summary rows, no cross-course leakage |
| `task_test` | scheduled task picks up only courses with new evidence, `meeting_left` stores a mark and queues one deduplicated ad hoc task, `meeting_ended` sets the true session end, deleting an activity cleans up |
| `access_test` | role defaults, a teacher of one course refused another course, student refused, only tracked users counted, navigation link only for viewers |
| `privacy/provider_test` | metadata, contexts, users in context, export, delete for a user, several users, and a whole context |

**CI**: `.github/workflows/moodle-ci.yml` runs
[moodle-plugin-ci](https://github.com/moodlehq/moodle-plugin-ci) 4 on every push to `main`, on
`v*` tags, on pull requests and on demand. The matrix is Moodle 5.0 (`MOODLE_500_STABLE`) on
PHP 8.3, once with PostgreSQL 16 (`pgsql`) and once with MySQL 8.4 (`mysqli`). Steps: PHP lint,
Moodle code checker (`phpcs --max-warnings 0`), PHPDoc checker, validate, upgrade savepoints,
Mustache lint, Grunt (allowed to fail: the plugin has no AMD modules), and PHPUnit with
`--fail-on-warning`.

## Known limits

- Group mode is not taken into account: all groups of an activity share its sessions.
- The y-axis of the core bar chart tops out just above the data rather than at 100 %. Moodle's
  Chart.js adapter passes `ticks.max`, which Chart.js 4 ignores.

## Status and roadmap

Beta (0.1.0). The computation, reports, gradebook column, completion signal and Privacy API are
complete and covered by tests. It has been run against seeded demo data, not yet against a large
production site, and has only been tested on Moodle 5.0.

Possible next steps, not yet built:

- group-aware sessions (per-group reports and rates);
- support for Moodle versions after 5.0 once tested;
- a student-facing attendance summary page.

## Contributing and issues

Report bugs and feature requests at
<https://github.com/MartinPirate/moodle-local_bbbattendance/issues>. Pull requests are welcome;
please run the PHPUnit suite and keep the moodle-plugin-ci checks green.

## Licence

GNU GPL v3 or later. See [LICENSE](LICENSE).

## Author

Martin Kiragu — <https://github.com/MartinPirate>

© 2026 Martin Kiragu

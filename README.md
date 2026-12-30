# BigBlueButton attendance for Moodle (`local_bbbattendance`)

**Requirements:** Moodle 5.0 · PHP 8.2+ · core `mod_bigbluebuttonbn` · **Maturity:** Beta (0.1.0) · [![Moodle plugin CI](https://github.com/MartinPirate/moodle-local_bbbattendance/actions/workflows/moodle-ci.yml/badge.svg)](https://github.com/MartinPirate/moodle-local_bbbattendance/actions/workflows/moodle-ci.yml)

Turns the join/leave trail of Moodle's built-in BigBlueButton activity into real attendance. You get minutes present per student per session, a present/absent call against a threshold you set, and teacher reports with charts and CSV export. The plugin also adds a gradebook column and a completion signal.

![Course attendance report](docs/screenshots/01-course-report.png)

## Why

Live classes need proof that students attended. Accreditation bodies, sponsors and student-finance offices ask for it, and so do teachers chasing disengaged students. BigBlueButton in Moodle records *that* someone clicked "Join". It does not tell you whether they stayed for 5 minutes or 90, and it gives the gradebook nothing. I spent two years on a Moodle + BigBlueButton platform serving more than 200,000 students, and "who actually attended?" was a weekly question there. This plugin answers it from data Moodle already stores.

## Features

- **Minutes, not clicks.** Join/leave pairs are merged per student per session. If a student rejoins after a drop, both visits count. If they have the class open in two tabs, the time is counted once. A missing leave counts until the meeting ended.
- **Configurable rules.** "Present if attended at least 70 % of the session" (5–100 %). The site sets defaults and each course can override them.
- **Teacher reports.** Each course gets a report with KPI cards, an attendance-rate chart per session (core chart API) and a student table with status badges. Tabs narrow the report to one BigBlueButton activity, and every session has its own detail page with a time-in-class histogram.
- **CSV export** of the course, activity and session tables, through Moodle's dataformat API, so Excel/ODS/JSON exports also work.
- **Gradebook column.** A "Live class attendance" item (0–100) per course holds overall attendance. Overall attendance is either the *share of sessions attended* or the *share of minutes attended*.
- **Completion-style signal.** When overall attendance reaches the completion threshold, the plugin:
  - fires `\local_bbbattendance\event\attendance_threshold_met` once, so badges and notifications can listen;
  - optionally ticks a linked manual-completion activity through the completion API.

  Once earned, the signal is kept.
- **Near-real-time.** Observers on `meeting_joined`, `meeting_left` and `meeting_ended` queue a deduplicated ad hoc recompute of the course. A scheduled task runs every 15 minutes as a safety net.
- **Clean-up.** Deleting a BigBlueButton activity or a course removes its computed rows.
- **Privacy API**: metadata, export, and deletion per user or per context. **Capabilities**: `view`, `manage` and `betracked`.

| Activity tab | Session detail |
|---|---|
| ![Activity report](docs/screenshots/02-activity-report.png) | ![Session detail](docs/screenshots/03-session-detail.png) |

| Gradebook column | Course attendance rules |
|---|---|
| ![Gradebook](docs/screenshots/04-gradebook-column.png) | ![Settings](docs/screenshots/05-course-settings.png) |

## Why a local plugin (not a report plugin)

The feature does more than report. It owns tables, observes events, runs tasks, writes grades and drives completion, which is what `local_*` is for. A `report_*` plugin would get the course "Reports" menu entry for free but would still need everything else. The report pages are added to course navigation through `extend_navigation_course`.

## How minutes are computed

Evidence comes from four sources, all optional:

| Source | Written by | Meaning |
|---|---|---|
| `bigbluebuttonbn_logs` rows with `log = 'Join'` | core, on every join | a join |
| `bigbluebuttonbn_logs` rows with `log = 'Logout'` | imports / some integrations | a leave |
| `bigbluebuttonbn_logs` rows with `log = 'Summary'` | core, from the BBB learning-analytics callback | per-attendee `joins[]` / `leaves[]` timestamps (ISO, unix s or ms) |
| `local_bbbatt_mark` | this plugin's observers | `leave` from `meeting_left`, `end` from `meeting_ended` |

In Moodle 5.0, core writes only *joins* to `bigbluebuttonbn_logs`. "Left" and "ended" exist only as Moodle events, so the plugin catches them with observers and stores them as marks.

For each BigBlueButton activity, all evidence is sorted and grouped into **sessions**:

1. A session starts at its first join. If a join comes more than the **session gap** (default 60 min) after the session's last activity, it starts a new session.
2. A **meeting-ended** mark closes the session at that moment. Without one, the session ends at its last logged activity. If no leave was logged at all, it ends at start + the **assumed session length**. The report labels both of these as estimated ends.
3. Each join opens an interval and each leave closes that user's oldest open interval (FIFO). Two tabs therefore give overlapping intervals.
4. A join with **no leave** stays open until the session end.
5. Each user's intervals are clipped to the session window and **merged**, so overlaps count once. The covered seconds are the minutes present.
6. `percent = seconds present / session length`, capped at 100. **Present** means `percent ≥ threshold`. The comparison is in hundredths, so 69.999… does not fail a 70 % rule.
7. Overall attendance is either `sessions present / sessions held` or `minutes present / minutes held`. Students who never joined count as 0.

The rules live in pure classes (`interval_math`, `session_detector`, `attendance_rules`) with no database access, so every case is unit tested directly. Recomputing matches sessions on their start time, so session ids and report links stay stable. All writes for an activity happen in one transaction, and a per-course lock stops the scheduled task and an ad hoc task from recomputing the same course at the same time.

Grades: Moodle accepts *raw* grades only from activity modules (`grade_item::is_raw_used()` is true only for `itemtype = 'mod'`). The plugin therefore owns a manual-type grade item tagged `itemmodule = 'bbbattendance'` and writes final grades into it. Grades are only written when they change. If a teacher locks the column, it is left alone.

## Install

Requires Moodle 5.0 (`2025041400`) and the bundled `mod_bigbluebuttonbn`, enabled under
*Site administration > Plugins > Activity modules > Manage activities*.

**From the Moodle plugins directory** (after approval): download the ZIP from
<https://moodle.org/plugins/local_bbbattendance>, or install it from *Site administration > Plugins > Install plugins*.

**From a ZIP**: download the latest release ZIP from
<https://github.com/MartinPirate/moodle-local_bbbattendance/releases> and upload it under
*Site administration > Plugins > Install plugins*. The ZIP holds a single `bbbattendance/` folder.

**From Git**:

```bash
cd /path/to/moodle
git clone https://github.com/MartinPirate/moodle-local_bbbattendance.git local/bbbattendance
php admin/cli/upgrade.php --non-interactive
```

Either way, finish the install at *Site administration > Notifications* (or with the CLI upgrade above).

## Configuration

- Site defaults: *Site administration > Plugins > Local plugins > BigBlueButton attendance*
  (present threshold, session gap, assumed session length, overall method, gradebook and completion).
- Course rules: *Course > More > Live class attendance > Attendance rules*.
- Reports: *Course > More > Live class attendance*.

### Demo data (no BigBlueButton server needed)

```bash
php local/bbbattendance/cli/seed_demo.php --shortname=BBB101      # or --courseid=2
php local/bbbattendance/cli/recompute.php --courseid=2            # or --all
```

The seeder:

- enables BigBlueButton (it ships disabled) and makes sure 20 students and a teacher are enrolled;
- creates two activities, **Weekly live lecture** (4 × 90 min) and **Tutorial clinic** (2 × 60 min);
- inserts realistic `Join`/`Logout` rows for 6 sessions. The students behave differently: steady, late joiners, drop-and-rejoin, two tabs, early leavers, a chronic absentee, and some closed browsers with no leave;
- leaves the meeting-ended mark off one session, so the report shows an estimated end;
- adds a manual-completion page linked to the completion signal, then recomputes.

Re-running it replaces the demo rows.

## Tests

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

## Known limits

- Group mode is not taken into account: all groups of an activity share its sessions.
- The y-axis of the core bar chart tops out just above the data rather than at 100 %. Moodle's Chart.js adapter passes `ticks.max`, which Chart.js 4 ignores.

## Privacy

The plugin reads BigBlueButton join records that core already stores and writes, per student and
session, the seconds present, percentage and present/absent result (`local_bbbatt_att`), the overall
attendance and completion state (`local_bbbatt_result`), leave/end marks from BigBlueButton events
(`local_bbbatt_mark`) and the attendance grade.
Nothing is sent outside the Moodle site. The Privacy API provider exports the data and deletes it per
user, per list of users and per context.

## Issues and support

Report bugs and feature requests at <https://github.com/MartinPirate/moodle-local_bbbattendance/issues>.

## Licence

GNU GPL v3 or later. See [LICENSE](LICENSE).

© 2026 Martin Kiragu

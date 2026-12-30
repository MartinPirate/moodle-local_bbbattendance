<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.


/**
 * English strings for local_bbbattendance.
 *
 * @package    local_bbbattendance
 * @category   string
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['absent'] = 'Absent';
$string['allliveclasses'] = 'All live classes';
$string['backtoreport'] = 'Back to attendance report';
$string['bbbattendance:betracked'] = 'Have live class attendance tracked';
$string['bbbattendance:manage'] = 'Manage live class attendance rules';
$string['bbbattendance:view'] = 'View live class attendance reports';
$string['bucket_absent'] = 'Absent';
$string['card_atrisk'] = 'At risk';
$string['card_atrisk_sub'] = 'below {$a} % overall';
$string['card_average'] = 'Average attendance';
$string['card_avgtime'] = 'Average time in class';
$string['card_completed'] = 'Reached threshold';
$string['card_completed_sub'] = 'at or above {$a} % overall';
$string['card_duration_sub'] = 'of a {$a} session';
$string['card_joined'] = 'Joined';
$string['card_joined_sub'] = '{$a} never joined';
$string['card_present'] = 'Present';
$string['card_present_sub'] = 'stayed at least {$a} % of the session';
$string['card_sessions'] = 'Sessions held';
$string['card_sessions_sub'] = 'across {$a} live class activities';
$string['card_sessions_sub_one'] = 'in this live class activity';
$string['chart_avgtime'] = 'Average share of the session attended (%)';
$string['chart_distribution'] = 'How long students stayed';
$string['chart_heading'] = 'Attendance rate per session';
$string['chart_hint'] = 'Present = attended at least {$a} % of the session';
$string['chart_presentrate'] = 'Students present (≥ {$a} %)';
$string['col_completed'] = 'Threshold reached';
$string['col_firstjoin'] = 'First join';
$string['col_joins'] = 'Joins';
$string['col_lastleave'] = 'Last leave';
$string['col_minutes'] = 'Minutes present';
$string['col_overall'] = 'Overall attendance';
$string['col_present'] = 'Sessions present';
$string['col_sessions'] = 'Sessions held';
$string['col_share'] = 'Share of session';
$string['col_status'] = 'Status';
$string['col_time'] = 'Time in class';
$string['completionthreshold'] = 'Completion threshold';
$string['completionthreshold_help'] = 'When a student\'s overall attendance reaches this percentage, the completion signal fires: the "Attendance threshold met" event is triggered once and, if set, the linked activity is marked complete.';
$string['coursesettings'] = 'Attendance rules';
$string['coursesettings_intro'] = 'These rules apply to every BigBlueButton activity in this course. Saving recomputes attendance, the gradebook column and the completion signal straight away.';
$string['defaultduration'] = 'Assumed session length (minutes)';
$string['defaultduration_desc'] = 'Used only when a session has joins but no leave or meeting-end was ever logged, so its real length is unknown.';
$string['durationhmin'] = '{$a->h} h {$a->min} min';
$string['durationmin'] = '{$a} min';
$string['endsource_activity'] = 'End estimated from last leave';
$string['endsource_default'] = 'End assumed (no leaves logged)';
$string['endsource_marker'] = 'Ended by moderator';
$string['event_threshold_met'] = 'Live class attendance threshold met';
$string['exportcsv'] = 'Export CSV';
$string['gradeitemname'] = 'Live class attendance';
$string['gradeiteminfo'] = 'Overall live class attendance, kept in sync by the BigBlueButton attendance plugin. Manual edits are overwritten at the next recompute.';
$string['grademethod'] = 'Overall attendance is';
$string['grademethod_help'] = 'How a student\'s sessions add up to one overall percentage (also the gradebook value).

* **Share of sessions attended**: sessions where the student was present divided by sessions held.
* **Share of minutes attended**: minutes present divided by minutes held, across all sessions.';
$string['grademethod_minutes'] = 'Share of minutes attended';
$string['grademethod_sessions'] = 'Share of sessions attended';
$string['invalidactivity'] = 'That BigBlueButton activity does not belong to this course.';
$string['invaliddataformat'] = 'Unknown export format.';
$string['linkedcm'] = 'Mark this activity complete';
$string['linkedcm_help'] = 'Optional. When a student reaches the completion threshold, this activity is marked complete for them through the completion API. Only activities with manual completion tracking are listed, so the tick never fights an activity\'s own rules. Completion is never taken away again by later absences.';
$string['linkedcm_invalid'] = 'Choose an activity with manual completion tracking from this course.';
$string['linkedcm_none'] = 'None (event only)';
$string['locktimeout'] = 'Attendance for course {$a} is being recomputed already. Try again in a minute.';
$string['noleave'] = 'no leave logged';
$string['noleave_help'] = 'No leave was logged, so the student is counted as present until the session ended.';
$string['nosessions'] = 'No live sessions have been held yet. Sessions appear here once students join a BigBlueButton activity.';
$string['nostudents'] = 'No students are enrolled in this course.';
$string['partial'] = 'Partial';
$string['percentofstudents'] = '% of students / of session';
$string['percentrange'] = 'Enter a percentage between 1 and 100.';
$string['pluginname'] = 'BigBlueButton attendance';
$string['present'] = 'present';
$string['privacy:metadata:att'] = 'Time each user spent in each live BigBlueButton session, computed from the BigBlueButton join and leave logs.';
$string['privacy:metadata:att:firstjoin'] = 'When the user first joined the session.';
$string['privacy:metadata:att:joincount'] = 'How many times the user joined the session.';
$string['privacy:metadata:att:lastleave'] = 'When the user last left the session.';
$string['privacy:metadata:att:percent'] = 'Share of the session the user attended.';
$string['privacy:metadata:att:present'] = 'Whether the user met the presence threshold.';
$string['privacy:metadata:att:seconds'] = 'Seconds the user was present.';
$string['privacy:metadata:att:userid'] = 'The user the attendance belongs to.';
$string['privacy:metadata:core_grades'] = 'Overall attendance is written to a course grade item.';
$string['privacy:metadata:mark'] = 'Moments a user left a live session, captured from the BigBlueButton meeting left event.';
$string['privacy:metadata:mark:marktype'] = 'The kind of moment (leave).';
$string['privacy:metadata:mark:timecreated'] = 'When the user left.';
$string['privacy:metadata:mark:userid'] = 'The user who left.';
$string['privacy:metadata:result'] = 'Overall live class attendance of a user in a course.';
$string['privacy:metadata:result:completed'] = 'Whether the user reached the completion threshold.';
$string['privacy:metadata:result:overall'] = 'Overall attendance percentage.';
$string['privacy:metadata:result:timecompleted'] = 'When the user reached the completion threshold.';
$string['privacy:metadata:result:userid'] = 'The user the result belongs to.';
$string['pushgrades'] = 'Gradebook column';
$string['pushgrades_help'] = 'Keep a "Live class attendance" grade item (0–100) in the course gradebook, holding each student\'s overall attendance.';
$string['pushgrades_label'] = 'Push overall attendance to the gradebook';
$string['recomputed'] = 'Attendance recomputed: {$a->sessions} sessions, {$a->students} students.';
$string['recomputenow'] = 'Recompute now';
$string['rejoined'] = 'Rejoined during the session';
$string['reportname'] = 'Live class attendance';
$string['saveandrecompute'] = 'Save and recompute';
$string['sessiongap'] = 'Session gap (minutes)';
$string['sessiongap_desc'] = 'A join more than this many minutes after the last activity in a BigBlueButton room starts a new session.';
$string['sessions_heading'] = 'Sessions';
$string['sessiontitle'] = 'Session: {$a}';
$string['settings_detection'] = 'Session detection';
$string['settings_detection_desc'] = 'How join and leave logs are grouped into sessions.';
$string['settings_outputs'] = 'Gradebook and completion';
$string['settings_rules'] = 'Attendance rules';
$string['settings_rules_desc'] = 'Defaults for every course. Teachers with the manage capability can override them per course.';
$string['settingssaved'] = 'Rules saved. Attendance recomputed: {$a->sessions} sessions, {$a->students} students.';
$string['status_atrisk'] = 'At risk';
$string['status_below'] = 'Below threshold';
$string['status_complete'] = 'Threshold met';
$string['status_present'] = 'Present';
$string['student'] = 'Student';
$string['students_heading'] = 'Students';
$string['task_recompute'] = 'Recompute BigBlueButton attendance';
$string['task_recompute_course'] = 'Recompute BigBlueButton attendance for a course';
$string['threshold'] = 'Present if attended at least';
$string['threshold_help'] = 'A student counts as present in a session when the time they spent in it, after merging overlapping joins, is at least this share of the session length.';

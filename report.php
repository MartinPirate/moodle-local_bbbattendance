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
 * Live class attendance report for a course, or for one BigBlueButton activity.
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_bbbattendance\local\attendance_summary;
use local_bbbattendance\local\course_config;
use local_bbbattendance\local\recompute_service;
use local_bbbattendance\output\course_report;
use local_bbbattendance\output\format;

$courseid = required_param('courseid', PARAM_INT);
$bbbid = optional_param('bbbid', 0, PARAM_INT);
$download = optional_param('download', '', PARAM_ALPHA);
$action = optional_param('action', '', PARAM_ALPHA);

$course = get_course($courseid);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/bbbattendance:view', $context);

$activities = $DB->get_records_menu('bigbluebuttonbn', ['course' => $course->id], 'name ASC', 'id, name');
if ($bbbid && !isset($activities[$bbbid])) {
    // An activity id from another course must not leak data: scope strictly to this course.
    throw new moodle_exception('invalidactivity', 'local_bbbattendance');
}

$url = new moodle_url('/local/bbbattendance/report.php', ['courseid' => $course->id] + ($bbbid ? ['bbbid' => $bbbid] : []));

if ($action === 'recompute') {
    require_sesskey();
    require_capability('local/bbbattendance:manage', $context);
    $stats = (new recompute_service())->recompute_course($course->id);
    redirect(
        $url,
        get_string('recomputed', 'local_bbbattendance', (object) $stats),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$config = course_config::for_course($course->id);
$summary = new attendance_summary();
$peruser = $summary->per_user($config, $bbbid ?: null);

if ($download !== '') {
    $dataformat = clean_param($download, PARAM_ALPHA);
    if (!\core_plugin_manager::instance()->get_plugin_info('dataformat_' . $dataformat)) {
        throw new moodle_exception('invaliddataformat', 'local_bbbattendance');
    }
    $columns = [
        'student' => get_string('student', 'local_bbbattendance'),
        'email' => get_string('email'),
        'idnumber' => get_string('idnumber'),
        'present' => get_string('col_present', 'local_bbbattendance'),
        'sessions' => get_string('col_sessions', 'local_bbbattendance'),
        'minutes' => get_string('col_minutes', 'local_bbbattendance'),
        'overall' => get_string('col_overall', 'local_bbbattendance'),
        'completed' => get_string('col_completed', 'local_bbbattendance'),
    ];
    $rows = array_map(static fn(stdClass $row): array => [
        fullname($row->user),
        $row->user->email,
        $row->user->idnumber,
        $row->attended,
        $row->sessions,
        format::minutes($row->seconds),
        round($row->overall, 2),
        $row->completed ? get_string('yes') : get_string('no'),
    ], array_values($peruser));
    $filename = clean_filename('live-attendance-' . $course->shortname . ($bbbid ? '-' . $activities[$bbbid] : ''));
    \core\dataformat::download_data($filename, $dataformat, $columns, $rows);
    die();
}

$title = get_string('reportname', 'local_bbbattendance');
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('report');
$PAGE->set_title($title . ' | ' . format_string($course->shortname));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->navbar->add($title, new moodle_url('/local/bbbattendance/report.php', ['courseid' => $course->id]));
if ($bbbid) {
    $PAGE->navbar->add(format_string($activities[$bbbid]));
}

$report = new course_report(
    $course,
    $config,
    $bbbid,
    $activities,
    $peruser,
    $summary->per_session($course->id, $bbbid ?: null),
    has_capability('local/bbbattendance:manage', $context)
);

echo $OUTPUT->header();
echo $OUTPUT->heading($bbbid ? format_string($activities[$bbbid]) : $title);
echo $OUTPUT->render_from_template('local_bbbattendance/course_report', $report->export_for_template($OUTPUT));
echo $OUTPUT->footer();

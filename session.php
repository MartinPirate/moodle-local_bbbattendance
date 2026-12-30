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
 * One live session in detail.
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_bbbattendance\local\attendance_summary;
use local_bbbattendance\local\course_config;
use local_bbbattendance\output\format;
use local_bbbattendance\output\session_report;

$id = required_param('id', PARAM_INT);
$download = optional_param('download', '', PARAM_ALPHA);

$session = $DB->get_record_sql("SELECT s.*, b.name AS bbbname
                                  FROM {local_bbbattendance_session} s
                                  JOIN {bigbluebuttonbn} b ON b.id = s.bbbid AND b.course = s.courseid
                                 WHERE s.id = :id", ['id' => $id], MUST_EXIST);
$course = get_course($session->courseid);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/bbbattendance:view', $context);

$config = course_config::for_course($course->id);
$rows = (new attendance_summary())->session_rows($session);

if ($download !== '') {
    $dataformat = clean_param($download, PARAM_ALPHA);
    if (!\core_plugin_manager::instance()->get_plugin_info('dataformat_' . $dataformat)) {
        throw new moodle_exception('invaliddataformat', 'local_bbbattendance');
    }
    $columns = [
        'student' => get_string('student', 'local_bbbattendance'),
        'email' => get_string('email'),
        'joins' => get_string('col_joins', 'local_bbbattendance'),
        'firstjoin' => get_string('col_firstjoin', 'local_bbbattendance'),
        'lastleave' => get_string('col_lastleave', 'local_bbbattendance'),
        'minutes' => get_string('col_minutes', 'local_bbbattendance'),
        'percent' => get_string('col_share', 'local_bbbattendance'),
        'present' => get_string('present', 'local_bbbattendance'),
    ];
    $data = array_map(static fn(stdClass $row): array => [
        fullname($row->user),
        $row->user->email,
        $row->att ? (int) $row->att->joincount : 0,
        $row->att ? format::datetime((int) $row->att->firstjoin) : '',
        $row->att && $row->att->lastleave ? format::datetime((int) $row->att->lastleave) : '',
        $row->att ? format::minutes((int) $row->att->seconds) : 0,
        $row->att ? round((float) $row->att->percent, 2) : 0,
        $row->att && $row->att->present ? get_string('yes') : get_string('no'),
    ], $rows);
    $filename = clean_filename('live-attendance-' . $course->shortname . '-' . $session->bbbname . '-' .
        userdate($session->sessionstart, '%Y%m%d-%H%M'));
    \core\dataformat::download_data($filename, $dataformat, $columns, $data);
    die();
}

$title = get_string('sessiontitle', 'local_bbbattendance', format_string($session->bbbname));
$PAGE->set_url(new moodle_url('/local/bbbattendance/session.php', ['id' => $session->id]));
$PAGE->set_context($context);
$PAGE->set_pagelayout('report');
$PAGE->set_title($title . ' | ' . format_string($course->shortname));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->navbar->add(
    get_string('reportname', 'local_bbbattendance'),
    new moodle_url('/local/bbbattendance/report.php', ['courseid' => $course->id])
);
$PAGE->navbar->add(
    format_string($session->bbbname),
    new moodle_url('/local/bbbattendance/report.php', ['courseid' => $course->id, 'bbbid' => $session->bbbid])
);
$PAGE->navbar->add(format::datetime((int) $session->sessionstart));

$report = new session_report($session, $config, $rows);
echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo $OUTPUT->render_from_template('local_bbbattendance/session_report', $report->export_for_template($OUTPUT));
echo $OUTPUT->footer();

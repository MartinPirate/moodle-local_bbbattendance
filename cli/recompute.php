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
 * Recompute BigBlueButton attendance for one course or for every course with evidence.
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_bbbattendance\local\log_reader;
use local_bbbattendance\local\recompute_service;

[$options, $unrecognised] = cli_get_params(['courseid' => 0, 'all' => false, 'help' => false], ['h' => 'help']);
if ($unrecognised) {
    cli_error(get_string('cliunknowoption', 'admin', implode("\n  ", $unrecognised)));
}
if ($options['help'] || (!$options['courseid'] && !$options['all'])) {
    echo "Recompute BigBlueButton attendance.

Options:
  --courseid=ID   Recompute one course.
  --all           Recompute every course with BigBlueButton evidence.
  -h, --help      Print this help.
";
    exit(0);
}

\core\session\manager::set_user(get_admin());
$courses = $options['courseid'] ? [(int) $options['courseid']] : (new log_reader())->courses_changed_since(0);
$service = new recompute_service();
foreach ($courses as $courseid) {
    $stats = $service->recompute_course($courseid);
    cli_writeln("Course $courseid: {$stats['instances']} activities, {$stats['sessions']} sessions, " .
        "{$stats['students']} students, {$stats['newlycompleted']} newly reached the threshold.");
}

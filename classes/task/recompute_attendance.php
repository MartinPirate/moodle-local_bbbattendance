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


namespace local_bbbattendance\task;

use local_bbbattendance\local\log_reader;
use local_bbbattendance\local\recompute_service;

/**
 * Scheduled safety net: recompute every course with new BigBlueButton evidence
 * since the last run (or every course with evidence when run in full mode).
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class recompute_attendance extends \core\task\scheduled_task {
    /** @var int Overlap with the previous run so late-committed rows are not missed. */
    private const OVERLAP = HOURSECS;

    /**
     * Task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_recompute', 'local_bbbattendance');
    }

    /**
     * Run the task.
     */
    public function execute(): void {
        $since = max(0, (int) $this->get_last_run_time() - self::OVERLAP);
        $courses = (new log_reader())->courses_changed_since($since);
        $service = new recompute_service();
        foreach ($courses as $courseid) {
            try {
                $stats = $service->recompute_course($courseid);
                mtrace("  course $courseid: {$stats['sessions']} sessions, {$stats['students']} students, " .
                    "{$stats['newlycompleted']} newly completed");
            } catch (\Throwable $e) {
                // One broken course must not stop the others; log and continue.
                mtrace("  course $courseid failed: " . $e->getMessage());
                debugging($e->getMessage() . "\n" . $e->getTraceAsString(), DEBUG_DEVELOPER);
            }
        }
        mtrace('Recomputed BigBlueButton attendance for ' . count($courses) . ' course(s).');
    }
}

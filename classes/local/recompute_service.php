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

namespace local_bbbattendance\local;

/**
 * Orchestrates a recompute: logs -> sessions -> stored attendance -> grades -> completion signal.
 *
 * A per-course lock stops the scheduled task and an observer-queued ad hoc task
 * from recomputing the same course at the same time.
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class recompute_service {
    /** @var int Seconds to wait for the course lock. */
    private const LOCK_TIMEOUT = 60;

    /**
     * Constructor; collaborators can be swapped in tests.
     *
     * @param log_reader $reader
     * @param attendance_store $store
     * @param attendance_summary $summary
     * @param grade_pusher $grades
     * @param completion_signal $completion
     */
    public function __construct(
        /** @var log_reader Reader. */
        private readonly log_reader $reader = new log_reader(),
        /** @var attendance_store Store. */
        private readonly attendance_store $store = new attendance_store(),
        /** @var attendance_summary Summary. */
        private readonly attendance_summary $summary = new attendance_summary(),
        /** @var grade_pusher Grades. */
        private readonly grade_pusher $grades = new grade_pusher(),
        /** @var completion_signal Completion. */
        private readonly completion_signal $completion = new completion_signal(),
    ) {
    }

    /**
     * Recompute every BigBlueButton activity of a course, then grades and completion.
     *
     * @param int $courseid
     * @return array stats ['instances' => int, 'sessions' => int, 'students' => int, 'newlycompleted' => int]
     */
    public function recompute_course(int $courseid): array {
        global $DB;
        if (!$DB->record_exists('course', ['id' => $courseid])) {
            return ['instances' => 0, 'sessions' => 0, 'students' => 0, 'newlycompleted' => 0];
        }

        $factory = \core\lock\lock_config::get_lock_factory('local_bbbattendance');
        $lock = $factory->get_lock('course_' . $courseid, self::LOCK_TIMEOUT);
        if (!$lock) {
            throw new \moodle_exception('locktimeout', 'local_bbbattendance', '', $courseid);
        }
        try {
            $config = course_config::for_course($courseid);
            $detector = new session_detector(course_config::session_gap(), course_config::default_duration());

            $sessioncount = 0;
            $instances = $DB->get_records('bigbluebuttonbn', ['course' => $courseid], 'id', 'id');
            $modinfo = get_fast_modinfo($courseid);
            $cms = $modinfo->get_instances_of('bigbluebuttonbn');
            foreach (array_keys($instances) as $bbbid) {
                $cmid = isset($cms[$bbbid]) ? (int) $cms[$bbbid]->id : 0;
                $sessions = $detector->detect($this->reader->events_for_instance((int) $bbbid));
                $this->store->replace_instance($courseid, (int) $bbbid, $cmid, $sessions, $config->threshold);
                $sessioncount += count($sessions);
            }

            $peruser = $this->summary->per_user($config);
            $newly = $this->completion->save_results($courseid, $peruser);

            if ($config->pushgrades) {
                $this->grades->push($courseid, $peruser);
            } else {
                $this->grades->remove($courseid);
            }
            $this->completion->apply($config, $peruser, $newly);

            return ['instances' => count($instances), 'sessions' => $sessioncount, 'students' => count($peruser),
                'newlycompleted' => count($newly)];
        } finally {
            $lock->release();
        }
    }

    /**
     * Queue a near-real-time recompute for a course (deduplicated by Moodle's task queue).
     *
     * @param int $courseid
     */
    public static function queue_course(int $courseid): void {
        $task = new \local_bbbattendance\task\recompute_course();
        $task->set_custom_data(['courseid' => $courseid]);
        $task->set_component('local_bbbattendance');
        \core\task\manager::queue_adhoc_task($task, true);
    }
}

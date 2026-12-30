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

use local_bbbattendance\event\attendance_threshold_met;

/**
 * The completion-style signal: stores each student's course result, fires an
 * event the first time they reach the threshold, and optionally ticks a linked
 * manual-completion activity through the core completion API.
 *
 * The signal is monotonic: once earned it is not taken away by later absences,
 * the same way a teacher's tick works. The stored result row still shows the live %.
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class completion_signal {
    /**
     * Upsert result rows; return the students who crossed the threshold just now.
     *
     * @param int $courseid
     * @param array $peruser output of attendance_summary::per_user()
     * @return int[] newly completed user ids
     */
    public function save_results(int $courseid, array $peruser): array {
        global $DB;
        $now = time();
        $newly = [];
        $transaction = $DB->start_delegated_transaction();
        $existing = $DB->get_records(
            attendance_store::RESULTS,
            ['courseid' => $courseid],
            '',
            'userid, id, completed, timecompleted'
        );
        foreach ($peruser as $userid => $row) {
            $previous = $existing[$userid] ?? null;
            $wascompleted = $previous && (int) $previous->completed === 1;
            $completed = $wascompleted || $row->completed;
            $record = (object) [
                'courseid' => $courseid,
                'userid' => $userid,
                'sessions' => $row->sessions,
                'attended' => $row->attended,
                'seconds' => $row->seconds,
                'overall' => $row->overall,
                'completed' => $completed ? 1 : 0,
                'timecompleted' => $wascompleted ? (int) $previous->timecompleted : ($row->completed ? $now : null),
                'timemodified' => $now,
            ];
            if ($previous) {
                $record->id = $previous->id;
                $DB->update_record(attendance_store::RESULTS, $record);
            } else {
                $DB->insert_record(attendance_store::RESULTS, $record);
            }
            if ($row->completed && !$wascompleted) {
                $newly[] = (int) $userid;
            }
        }
        $transaction->allow_commit();
        return $newly;
    }

    /**
     * Fire events for new completions and tick the linked activity for every completed student.
     *
     * Runs after the results transaction committed, so observers never see rolled-back data.
     *
     * @param course_config $config
     * @param array $peruser output of attendance_summary::per_user()
     * @param int[] $newly user ids from save_results()
     */
    public function apply(course_config $config, array $peruser, array $newly): void {
        $context = \context_course::instance($config->courseid);
        foreach ($newly as $userid) {
            attendance_threshold_met::create([
                'context' => $context,
                'relateduserid' => $userid,
                'other' => ['overall' => $peruser[$userid]->overall, 'threshold' => $config->completionthreshold],
            ])->trigger();
        }

        $cm = $this->linked_cm($config);
        if (!$cm) {
            return;
        }
        $completion = new \completion_info(get_course($config->courseid));
        foreach ($peruser as $userid => $row) {
            if ($row->completed) {
                $completion->update_state($cm, COMPLETION_COMPLETE, (int) $userid);
            }
        }
    }

    /**
     * The linked course module, if it is usable (same course, manual completion).
     *
     * @param course_config $config
     * @return \cm_info|null
     */
    public function linked_cm(course_config $config): ?\cm_info {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        if (!$config->linkedcmid) {
            return null;
        }
        $modinfo = get_fast_modinfo($config->courseid);
        $cm = $modinfo->cms[$config->linkedcmid] ?? null;
        if (!$cm || (int) $cm->completion !== COMPLETION_TRACKING_MANUAL) {
            return null;
        }
        return $cm;
    }
}

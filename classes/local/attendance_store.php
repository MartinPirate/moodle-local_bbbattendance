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
 * Persists computed sessions and per-user attendance rows.
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class attendance_store {
    /** @var string Sessions table. */
    public const SESSIONS = 'local_bbbattendance_session';
    /** @var string Per-user per-session attendance table. */
    public const ATTENDANCE = 'local_bbbattendance_att';
    /** @var string Per-user per-course results table. */
    public const RESULTS = 'local_bbbattendance_result';
    /** @var string Marks table. */
    public const MARKS = 'local_bbbattendance_mark';

    /**
     * Replace everything stored for one activity with freshly detected sessions.
     *
     * Sessions are matched on their start time so their ids (used in report links)
     * survive a recompute; all writes happen in one transaction.
     *
     * @param int $courseid
     * @param int $bbbid
     * @param int $cmid
     * @param array $sessions output of session_detector::detect()
     * @param int $threshold percent needed to count as present
     */
    public function replace_instance(int $courseid, int $bbbid, int $cmid, array $sessions, int $threshold): void {
        global $DB;
        $now = time();
        $transaction = $DB->start_delegated_transaction();

        $existing = [];
        foreach ($DB->get_records(self::SESSIONS, ['bbbid' => $bbbid], '', 'id, sessionstart') as $row) {
            $existing[(int) $row->sessionstart] = (int) $row->id;
        }

        $keep = [];
        foreach ($sessions as $session) {
            $duration = max(0, $session['end'] - $session['start']);
            $record = (object) [
                'courseid' => $courseid,
                'bbbid' => $bbbid,
                'cmid' => $cmid,
                'sessionstart' => $session['start'],
                'sessionend' => $session['end'],
                'endsource' => $session['endsource'],
                'participants' => count($session['users']),
                'timemodified' => $now,
            ];
            if (isset($existing[$session['start']])) {
                $record->id = $existing[$session['start']];
                $DB->update_record(self::SESSIONS, $record);
                $DB->delete_records(self::ATTENDANCE, ['sessionid' => $record->id]);
            } else {
                $record->id = $DB->insert_record(self::SESSIONS, $record);
            }
            $keep[] = (int) $record->id;

            $rows = [];
            foreach ($session['users'] as $userid => $user) {
                $percent = interval_math::percent($user['seconds'], $duration);
                $rows[] = (object) [
                    'sessionid' => $record->id,
                    'courseid' => $courseid,
                    'bbbid' => $bbbid,
                    'userid' => $userid,
                    'seconds' => $user['seconds'],
                    'percent' => $percent,
                    'present' => attendance_rules::is_present($percent, $threshold) ? 1 : 0,
                    'joincount' => $user['joins'],
                    'firstjoin' => $user['firstjoin'],
                    'lastleave' => $user['lastleave'],
                    'timemodified' => $now,
                ];
            }
            if ($rows) {
                $DB->insert_records(self::ATTENDANCE, $rows);
            }
        }

        $stale = array_diff(array_values($existing), $keep);
        if ($stale) {
            [$insql, $params] = $DB->get_in_or_equal($stale);
            $DB->delete_records_select(self::ATTENDANCE, "sessionid $insql", $params);
            $DB->delete_records_select(self::SESSIONS, "id $insql", $params);
        }

        $transaction->allow_commit();
    }

    /**
     * Remove every computed row and mark for one activity (activity deleted).
     *
     * @param int $bbbid
     */
    public function delete_instance(int $bbbid): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records(self::ATTENDANCE, ['bbbid' => $bbbid]);
        $DB->delete_records(self::SESSIONS, ['bbbid' => $bbbid]);
        $DB->delete_records(self::MARKS, ['bbbid' => $bbbid]);
        $transaction->allow_commit();
    }

    /**
     * Remove everything stored for a course (course deleted).
     *
     * @param int $courseid
     */
    public function delete_course(int $courseid): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        foreach ([self::ATTENDANCE, self::SESSIONS, self::MARKS, self::RESULTS, 'local_bbbattendance_course'] as $table) {
            $DB->delete_records($table, ['courseid' => $courseid]);
        }
        $transaction->allow_commit();
    }
}

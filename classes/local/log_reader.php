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
 * Reads raw attendance evidence for one BigBlueButton activity and normalises it
 * into the event shape session_detector understands.
 *
 * Sources, all optional:
 *  - bigbluebuttonbn_logs 'Join' rows (written by core on every join);
 *  - bigbluebuttonbn_logs 'Logout' rows (written by some BBB integrations / imports);
 *  - bigbluebuttonbn_logs 'Summary' rows (learning-analytics callback after the
 *    meeting; their meta may carry per-attendee joins/leaves arrays);
 *  - local_bbbattendance_mark rows, written by this plugin's observers for the core
 *    meeting_left and meeting_ended events, which core only sends to the logstore.
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class log_reader {
    /** @var string Core log type for a join (mod_bigbluebuttonbn\logger::EVENT_JOIN). */
    public const LOG_JOIN = 'Join';
    /** @var string Core log type for a logout (mod_bigbluebuttonbn\logger::EVENT_LOGOUT). */
    public const LOG_LOGOUT = 'Logout';
    /** @var string Core log type for an analytics summary (mod_bigbluebuttonbn\logger::EVENT_SUMMARY). */
    public const LOG_SUMMARY = 'Summary';

    /**
     * All attendance events for an activity.
     *
     * @param int $bbbid bigbluebuttonbn instance id
     * @return array list of ['userid', 'type', 'time']
     */
    public function events_for_instance(int $bbbid): array {
        global $DB;
        $events = [];

        [$insql, $params] = $DB->get_in_or_equal([self::LOG_JOIN, self::LOG_LOGOUT, self::LOG_SUMMARY], SQL_PARAMS_NAMED);
        $params['bbbid'] = $bbbid;
        $rs = $DB->get_recordset_select(
            'bigbluebuttonbn_logs',
            "bigbluebuttonbnid = :bbbid AND userid IS NOT NULL AND userid > 0 AND log $insql",
            $params,
            'timecreated ASC, id ASC',
            'id, userid, timecreated, log, meta'
        );
        foreach ($rs as $row) {
            switch ($row->log) {
                case self::LOG_JOIN:
                    $events[] = $this->event((int) $row->userid, session_detector::JOIN, (int) $row->timecreated);
                    break;
                case self::LOG_LOGOUT:
                    $events[] = $this->event((int) $row->userid, session_detector::LEAVE, (int) $row->timecreated);
                    break;
                case self::LOG_SUMMARY:
                    array_push($events, ...$this->summary_events((int) $row->userid, (string) $row->meta));
                    break;
            }
        }
        $rs->close();

        $marks = $DB->get_recordset(
            'local_bbbattendance_mark',
            ['bbbid' => $bbbid],
            'timecreated ASC, id ASC',
            'id, userid, marktype, timecreated'
        );
        foreach ($marks as $mark) {
            if ($mark->marktype === mark_store::TYPE_END) {
                $events[] = $this->event(0, session_detector::END, (int) $mark->timecreated);
            } else if ($mark->marktype === mark_store::TYPE_LEAVE && !empty($mark->userid)) {
                $events[] = $this->event((int) $mark->userid, session_detector::LEAVE, (int) $mark->timecreated);
            }
        }
        $marks->close();

        return $events;
    }

    /**
     * Activities in a course that have any attendance evidence.
     *
     * @param int $courseid
     * @return int[] bigbluebuttonbn ids
     */
    public function instances_with_evidence(int $courseid): array {
        global $DB;
        $sql = "SELECT b.id
                  FROM {bigbluebuttonbn} b
                 WHERE b.course = :courseid
                   AND (EXISTS (SELECT 1 FROM {bigbluebuttonbn_logs} l
                                 WHERE l.bigbluebuttonbnid = b.id AND l.log IN (:j, :o, :s))
                        OR EXISTS (SELECT 1 FROM {local_bbbattendance_mark} m WHERE m.bbbid = b.id))
              ORDER BY b.id";
        return array_map('intval', $DB->get_fieldset_sql($sql, ['courseid' => $courseid, 'j' => self::LOG_JOIN,
            'o' => self::LOG_LOGOUT, 's' => self::LOG_SUMMARY]));
    }

    /**
     * Courses with new evidence since a given time (for the scheduled recompute).
     *
     * @param int $since unix time
     * @return int[] course ids
     */
    public function courses_changed_since(int $since): array {
        global $DB;
        $sql = "SELECT DISTINCT l.courseid
                  FROM {bigbluebuttonbn_logs} l
                 WHERE l.timecreated >= :since1 AND l.log IN (:j, :o, :s)
                 UNION
                SELECT DISTINCT m.courseid
                  FROM {local_bbbattendance_mark} m
                 WHERE m.timecreated >= :since2";
        return array_values(array_unique(array_map('intval', $DB->get_fieldset_sql($sql, ['since1' => $since,
            'since2' => $since, 'j' => self::LOG_JOIN, 'o' => self::LOG_LOGOUT, 's' => self::LOG_SUMMARY]))));
    }

    /**
     * Expand an analytics Summary row into join/leave events.
     *
     * The BigBlueButton learning-analytics callback reports, per attendee, arrays
     * "joins" and "leaves" of {timestamp: ...}. Older servers only send "duration";
     * those rows carry no timing and are skipped (core Join rows still count).
     *
     * @param int $userid
     * @param string $meta JSON from bigbluebuttonbn_logs.meta
     * @return array events
     */
    public function summary_events(int $userid, string $meta): array {
        $decoded = json_decode($meta);
        $data = $decoded->data ?? null;
        if (!is_object($data)) {
            return [];
        }
        $events = [];
        foreach ([session_detector::JOIN => 'joins', session_detector::LEAVE => 'leaves'] as $type => $key) {
            foreach ((array) ($data->{$key} ?? []) as $entry) {
                $time = $this->parse_time(is_object($entry) ? ($entry->timestamp ?? null) : $entry);
                if ($time !== null) {
                    $events[] = $this->event($userid, $type, $time);
                }
            }
        }
        return $events;
    }

    /**
     * Parse a BBB timestamp: unix seconds, unix milliseconds or an ISO 8601 string.
     *
     * @param mixed $value
     * @return int|null
     */
    private function parse_time(mixed $value): ?int {
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            $value = (int) $value;
            return $value > 100000000000 ? intdiv($value, 1000) : $value;
        }
        if (is_string($value) && $value !== '') {
            $parsed = strtotime($value);
            return $parsed === false ? null : $parsed;
        }
        return null;
    }

    /**
     * Build one normalised event.
     *
     * @param int $userid
     * @param string $type
     * @param int $time
     * @return array
     */
    private function event(int $userid, string $type, int $time): array {
        return ['userid' => $userid, 'type' => $type, 'time' => $time];
    }
}

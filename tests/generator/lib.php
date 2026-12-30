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
 * Test data generator for local_bbbattendance.
 *
 * @package    local_bbbattendance
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class local_bbbattendance_generator extends component_generator_base {
    /**
     * Insert a core BigBlueButton log row, exactly as mod_bigbluebuttonbn writes it.
     *
     * @param stdClass $bbb bigbluebuttonbn record
     * @param int $userid
     * @param string $log 'Join', 'Logout' or 'Summary'
     * @param int $time
     * @param string|null $meta
     * @return int id
     */
    public function create_log(stdClass $bbb, int $userid, string $log, int $time, ?string $meta = null): int {
        global $DB;
        return (int) $DB->insert_record('bigbluebuttonbn_logs', (object) [
            'courseid' => $bbb->course,
            'bigbluebuttonbnid' => $bbb->id,
            'userid' => $userid,
            'timecreated' => $time,
            'meetingid' => ($bbb->meetingid ?? 'm') . '-' . $bbb->course . '-' . $bbb->id,
            'log' => $log,
            'meta' => $meta ?? ($log === 'Join' ? '{"origin":0}' : null),
        ]);
    }

    /**
     * A join and (optionally) a leave for a user.
     *
     * @param stdClass $bbb
     * @param int $userid
     * @param int $join
     * @param int|null $leave null = leave never logged
     */
    public function create_visit(stdClass $bbb, int $userid, int $join, ?int $leave): void {
        $this->create_log($bbb, $userid, 'Join', $join);
        if ($leave !== null) {
            $this->create_log($bbb, $userid, 'Logout', $leave);
        }
    }

    /**
     * Record that the moderator ended the meeting.
     *
     * @param stdClass $bbb
     * @param int $time
     */
    public function create_end(stdClass $bbb, int $time): void {
        (new \local_bbbattendance\local\mark_store())->add(
            \local_bbbattendance\local\mark_store::TYPE_END,
            (int) $bbb->course,
            (int) $bbb->id,
            null,
            $time
        );
    }
}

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
 * Stores the leave / meeting-end moments that core only reports as Moodle events.
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mark_store {
    /** @var string A user left the meeting. */
    public const TYPE_LEAVE = 'leave';
    /** @var string The meeting was ended for everyone. */
    public const TYPE_END = 'end';

    /** @var string Table name. */
    private const TABLE = 'local_bbbattendance_mark';

    /**
     * Record a mark.
     *
     * @param string $type TYPE_LEAVE or TYPE_END
     * @param int $courseid
     * @param int $bbbid
     * @param int|null $userid null for meeting-wide marks
     * @param int $time
     * @return int new id
     */
    public function add(string $type, int $courseid, int $bbbid, ?int $userid, int $time): int {
        global $DB;
        if (!in_array($type, [self::TYPE_LEAVE, self::TYPE_END], true)) {
            throw new \coding_exception('Invalid mark type ' . $type);
        }
        return (int) $DB->insert_record(self::TABLE, (object) [
            'courseid' => $courseid,
            'bbbid' => $bbbid,
            'userid' => $userid ?: null,
            'marktype' => $type,
            'timecreated' => $time,
        ]);
    }
}

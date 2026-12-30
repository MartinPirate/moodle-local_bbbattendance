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
 * Keeps one "Live class attendance" grade item per course in sync (0-100).
 *
 * Core only accepts raw grades from activity modules (grade_item::is_raw_used()
 * is true for itemtype 'mod' alone), so a local plugin owns a manual-type item,
 * tagged with itemmodule 'bbbattendance', and writes final grades into it.
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grade_pusher {
    /** @var string Grade history source. */
    public const SOURCE = 'local/bbbattendance';
    /** @var string Grade item type. */
    public const ITEMTYPE = 'manual';
    /** @var string Tag that marks the item as ours. */
    public const ITEMMODULE = 'bbbattendance';
    /** @var string Preferred idnumber (used only if free in the course). */
    public const IDNUMBER = 'bbbattendance';

    /**
     * Push overall attendance for every tracked student.
     *
     * @param int $courseid
     * @param array $peruser output of attendance_summary::per_user()
     * @return int grades written or changed
     */
    public function push(int $courseid, array $peruser): int {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');

        $item = $this->fetch_item($courseid) ?? $this->create_item($courseid);
        if ($item->is_locked()) {
            return 0; // A teacher locked the column: respect it.
        }
        $existing = [];
        foreach (\grade_grade::fetch_all(['itemid' => $item->id]) ?: [] as $grade) {
            $existing[(int) $grade->userid] = $grade->finalgrade;
        }

        $changed = 0;
        foreach ($peruser as $userid => $row) {
            // No sessions held yet means no grade yet, not a zero.
            $value = $row->sessions > 0 ? round((float) $row->overall, 5) : null;
            $current = $existing[(int) $userid] ?? null;
            $same = ($value === null && $current === null)
                || ($value !== null && $current !== null && !grade_floats_different($value, (float) $current));
            if ($same) {
                continue;
            }
            if ($item->update_final_grade((int) $userid, $value, self::SOURCE)) {
                $changed++;
            } else {
                debugging(
                    "local_bbbattendance: could not write grade for user $userid in course $courseid",
                    DEBUG_DEVELOPER
                );
            }
        }
        return $changed;
    }

    /**
     * Remove the grade item (pushing switched off).
     *
     * @param int $courseid
     */
    public function remove(int $courseid): void {
        $item = $this->fetch_item($courseid);
        if ($item) {
            $item->delete(self::SOURCE);
        }
    }

    /**
     * Does the course already have our grade item?
     *
     * @param int $courseid
     * @return bool
     */
    public function item_exists(int $courseid): bool {
        return $this->fetch_item($courseid) !== null;
    }

    /**
     * Our grade item in a course, if any.
     *
     * @param int $courseid
     * @return \grade_item|null
     */
    public function fetch_item(int $courseid): ?\grade_item {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $item = \grade_item::fetch(['courseid' => $courseid, 'itemtype' => self::ITEMTYPE,
            'itemmodule' => self::ITEMMODULE, 'iteminstance' => $courseid]);
        return $item ?: null;
    }

    /**
     * Create the grade item in the course's top category.
     *
     * @param int $courseid
     * @return \grade_item
     */
    private function create_item(int $courseid): \grade_item {
        $item = new \grade_item([
            'courseid' => $courseid,
            'itemtype' => self::ITEMTYPE,
            'itemmodule' => self::ITEMMODULE,
            'iteminstance' => $courseid,
            'itemnumber' => 0,
            'itemname' => get_string('gradeitemname', 'local_bbbattendance'),
            'iteminfo' => get_string('gradeiteminfo', 'local_bbbattendance'),
            'gradetype' => GRADE_TYPE_VALUE,
            'grademax' => 100,
            'grademin' => 0,
        ], false);
        if (!\grade_item::fetch(['courseid' => $courseid, 'idnumber' => self::IDNUMBER])) {
            $item->idnumber = self::IDNUMBER;
        }
        $item->insert(self::SOURCE);
        return $item;
    }
}

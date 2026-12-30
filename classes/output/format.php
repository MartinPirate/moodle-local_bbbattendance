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

namespace local_bbbattendance\output;

/**
 * Small display helpers shared by the report pages and the CSV export.
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class format {
    /**
     * "1 h 05 min" style duration.
     *
     * @param int $seconds
     * @return string
     */
    public static function duration(int $seconds): string {
        $minutes = intdiv(max(0, $seconds) + 30, 60);
        if ($minutes < 60) {
            return get_string('durationmin', 'local_bbbattendance', $minutes);
        }
        return get_string(
            'durationhmin',
            'local_bbbattendance',
            (object) ['h' => intdiv($minutes, 60), 'min' => sprintf('%02d', $minutes % 60)]
        );
    }

    /**
     * Whole minutes, rounded.
     *
     * @param int $seconds
     * @return int
     */
    public static function minutes(int $seconds): int {
        return intdiv(max(0, $seconds) + 30, 60);
    }

    /**
     * Short date and time in the viewer's timezone.
     *
     * @param int|null $time
     * @return string
     */
    public static function datetime(?int $time): string {
        return $time ? userdate($time, get_string('strftimedatetimeshort', 'langconfig')) : '-';
    }

    /**
     * Time of day only.
     *
     * @param int|null $time
     * @return string
     */
    public static function time(?int $time): string {
        return $time ? userdate($time, get_string('strftimetime', 'langconfig')) : '-';
    }

    /**
     * Percentage with one decimal, trailing ".0" dropped.
     *
     * @param float $value
     * @return string
     */
    public static function percent(float $value): string {
        $text = format_float($value, 1, true, true);
        return $text . ' %';
    }

    /**
     * Bootstrap colour for a percentage against a threshold.
     *
     * @param float $value
     * @param int $threshold
     * @return string success | warning | danger
     */
    public static function tone(float $value, int $threshold): string {
        if ($value >= $threshold) {
            return 'success';
        }
        return $value >= $threshold / 2 ? 'warning' : 'danger';
    }
}

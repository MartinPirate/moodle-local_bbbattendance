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
 * Pure interval arithmetic: no database, no globals.
 *
 * An interval is a two element array [start, end] of unix timestamps with start <= end.
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class interval_math {
    /**
     * Merge overlapping or touching intervals into a minimal sorted set.
     *
     * Two browser tabs joined at the same time produce overlapping intervals;
     * counting both would give more minutes than the session lasted.
     *
     * @param array $intervals list of [start, end]
     * @return array sorted, non-overlapping list of [start, end]
     */
    public static function merge(array $intervals): array {
        $clean = [];
        foreach ($intervals as $interval) {
            [$start, $end] = array_values($interval);
            if ($end < $start) {
                // A leave logged before its join (clock skew) is treated as zero length, never negative.
                $end = $start;
            }
            $clean[] = [(int) $start, (int) $end];
        }
        usort($clean, static fn(array $a, array $b): int => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);

        $merged = [];
        foreach ($clean as $interval) {
            $last = count($merged) - 1;
            if ($last >= 0 && $interval[0] <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $interval[1]);
            } else {
                $merged[] = $interval;
            }
        }
        return $merged;
    }

    /**
     * Clip intervals to a window, dropping the parts outside it.
     *
     * @param array $intervals list of [start, end]
     * @param int $windowstart
     * @param int $windowend
     * @return array clipped intervals (zero-length results removed)
     */
    public static function clip(array $intervals, int $windowstart, int $windowend): array {
        $clipped = [];
        foreach ($intervals as $interval) {
            [$start, $end] = array_values($interval);
            $start = max((int) $start, $windowstart);
            $end = min((int) $end, $windowend);
            if ($end > $start) {
                $clipped[] = [$start, $end];
            }
        }
        return $clipped;
    }

    /**
     * Total covered seconds of a set of intervals (overlaps counted once).
     *
     * @param array $intervals list of [start, end]
     * @return int
     */
    public static function covered_seconds(array $intervals): int {
        $total = 0;
        foreach (self::merge($intervals) as [$start, $end]) {
            $total += $end - $start;
        }
        return $total;
    }

    /**
     * Percentage of a duration that was covered, rounded to 2 dp and capped to [0, 100].
     *
     * @param int $covered seconds present
     * @param int $duration seconds the session lasted
     * @return float
     */
    public static function percent(int $covered, int $duration): float {
        if ($duration <= 0) {
            return 0.0;
        }
        return round(min(100, max(0, $covered * 100 / $duration)), 2);
    }
}

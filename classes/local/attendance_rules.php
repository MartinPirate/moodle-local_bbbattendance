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
 * Threshold and aggregation rules (pure functions).
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class attendance_rules {
    /**
     * Is a student present in a session? Inclusive: exactly the threshold counts.
     *
     * @param float $percent percent of the session attended
     * @param int $threshold percent required
     * @return bool
     */
    public static function is_present(float $percent, int $threshold): bool {
        // Compare in hundredths to avoid 69.999999 float noise failing a 70 % rule.
        return (int) round($percent * 100) >= $threshold * 100;
    }

    /**
     * Overall attendance across sessions, 0-100.
     *
     * @param string $method course_config::METHOD_SESSIONS or METHOD_MINUTES
     * @param int $attended sessions marked present
     * @param int $sessions sessions held
     * @param int $seconds seconds present across sessions
     * @param int $sessionseconds seconds the sessions lasted in total
     * @return float
     */
    public static function overall(string $method, int $attended, int $sessions, int $seconds, int $sessionseconds): float {
        if ($method === course_config::METHOD_MINUTES) {
            return interval_math::percent($seconds, $sessionseconds);
        }
        if ($sessions <= 0) {
            return 0.0;
        }
        return round(min(100, $attended * 100 / $sessions), 2);
    }

    /**
     * Has a student earned the completion signal?
     *
     * @param float $overall overall attendance percent
     * @param int $sessions sessions held (no sessions = nothing to complete)
     * @param int $threshold required percent
     * @return bool
     */
    public static function meets_completion(float $overall, int $sessions, int $threshold): bool {
        return $sessions > 0 && self::is_present($overall, $threshold);
    }
}

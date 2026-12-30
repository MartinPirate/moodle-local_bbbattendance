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

namespace local_bbbattendance;

use local_bbbattendance\local\attendance_rules;
use local_bbbattendance\local\course_config;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_bbbattendance\local\attendance_rules::class)]
/**
 * Threshold and aggregation rules.
 *
 * @package    local_bbbattendance
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_bbbattendance\local\attendance_rules
 */
final class attendance_rules_test extends \basic_testcase {
    /**
     * Presence threshold cases.
     *
     * @return array
     */
    public static function presence_provider(): array {
        return [
            'exactly at threshold is present' => [70.0, 70, true],
            'just below is absent' => [69.99, 70, false],
            'float noise rounds correctly' => [69.999999, 70, true],
            'above' => [85.5, 70, true],
            'zero' => [0.0, 70, false],
            'full session at 100 % rule' => [100.0, 100, true],
            'lenient rule' => [10.0, 5, true],
        ];
    }

    /**
     * Present if >= threshold.
     *
     * @param float $percent
     * @param int $threshold
     * @param bool $expected
     * @dataProvider presence_provider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('presence_provider')]
    public function test_is_present(float $percent, int $threshold, bool $expected): void {
        $this->assertSame($expected, attendance_rules::is_present($percent, $threshold));
    }

    public function test_overall_by_sessions(): void {
        $this->assertSame(66.67, attendance_rules::overall(course_config::METHOD_SESSIONS, 4, 6, 0, 0));
        $this->assertSame(0.0, attendance_rules::overall(course_config::METHOD_SESSIONS, 0, 0, 0, 0));
        $this->assertSame(100.0, attendance_rules::overall(course_config::METHOD_SESSIONS, 6, 6, 0, 0));
    }

    public function test_overall_by_minutes(): void {
        // 3 h present of 4 h held, whatever the session count.
        $this->assertSame(75.0, attendance_rules::overall(course_config::METHOD_MINUTES, 1, 4, 3 * 3600, 4 * 3600));
    }

    public function test_completion_needs_sessions_and_threshold(): void {
        $this->assertTrue(attendance_rules::meets_completion(75.0, 4, 75));
        $this->assertFalse(attendance_rules::meets_completion(74.9, 4, 75));
        $this->assertFalse(attendance_rules::meets_completion(100.0, 0, 75), 'No sessions held: nothing to complete');
    }
}

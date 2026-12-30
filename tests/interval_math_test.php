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

use local_bbbattendance\local\interval_math;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_bbbattendance\local\interval_math::class)]
/**
 * Interval merging and percentage maths.
 *
 * @package    local_bbbattendance
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_bbbattendance\local\interval_math
 */
final class interval_math_test extends \basic_testcase {
    /**
     * Merge cases.
     *
     * @return array
     */
    public static function merge_provider(): array {
        return [
            'empty' => [[], []],
            'single' => [[[10, 20]], [[10, 20]]],
            'disjoint stays apart' => [[[10, 20], [30, 40]], [[10, 20], [30, 40]]],
            'overlap merges (two tabs)' => [[[10, 30], [20, 40]], [[10, 40]]],
            'contained interval absorbed' => [[[10, 50], [20, 30]], [[10, 50]]],
            'touching intervals join' => [[[10, 20], [20, 30]], [[10, 30]]],
            'unsorted input is sorted' => [[[50, 60], [10, 20], [15, 25]], [[10, 25], [50, 60]]],
            'chain of overlaps' => [[[0, 10], [5, 15], [14, 30], [29, 31]], [[0, 31]]],
            'reversed interval becomes zero length' => [[[30, 10]], [[30, 30]]],
        ];
    }

    /**
     * Overlapping joins are merged so time is never double counted.
     *
     * @param array $input
     * @param array $expected
     * @dataProvider merge_provider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('merge_provider')]
    public function test_merge(array $input, array $expected): void {
        $this->assertSame($expected, interval_math::merge($input));
    }

    /**
     * Covered seconds count overlaps once.
     */
    public function test_covered_seconds_counts_overlap_once(): void {
        // Tab 1: 0-1800, tab 2: 600-3600 -> one hour, not 80 minutes.
        $this->assertSame(3600, interval_math::covered_seconds([[0, 1800], [600, 3600]]));
        $this->assertSame(0, interval_math::covered_seconds([]));
        $this->assertSame(20, interval_math::covered_seconds([[0, 10], [20, 30]]));
    }

    /**
     * Clipping keeps only the part inside the session.
     */
    public function test_clip(): void {
        $this->assertSame(
            [[100, 150], [180, 200]],
            interval_math::clip([[50, 150], [180, 400], [500, 600], [10, 20]], 100, 200)
        );
        $this->assertSame([], interval_math::clip([[100, 100]], 0, 200), 'Zero-length intervals are dropped');
    }

    /**
     * Percent is bounded and safe on zero duration.
     */
    public function test_percent(): void {
        $this->assertSame(50.0, interval_math::percent(1800, 3600));
        $this->assertSame(100.0, interval_math::percent(4000, 3600));
        $this->assertSame(0.0, interval_math::percent(100, 0));
        $this->assertSame(33.33, interval_math::percent(1, 3));
    }
}

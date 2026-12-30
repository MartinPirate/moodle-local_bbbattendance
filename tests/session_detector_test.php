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

use local_bbbattendance\local\session_detector;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_bbbattendance\local\session_detector::class)]
/**
 * Session detection: join/leave pairing, missing leaves, gaps and end markers.
 *
 * @package    local_bbbattendance
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_bbbattendance\local\session_detector
 */
final class session_detector_test extends \basic_testcase {
    /** @var int A fixed session start. */
    private const T = 1767258000;

    /**
     * Build an event.
     *
     * @param int $userid
     * @param string $type
     * @param int $minute minutes after T
     * @return array
     */
    private static function ev(int $userid, string $type, int $minute): array {
        return ['userid' => $userid, 'type' => $type, 'time' => self::T + $minute * 60];
    }

    /**
     * Detector with a 60 minute gap and 60 minute default length.
     *
     * @return session_detector
     */
    private function detector(): session_detector {
        return new session_detector(3600, 3600);
    }

    public function test_single_session_with_end_marker(): void {
        $sessions = $this->detector()->detect([
            self::ev(1, 'join', 0),
            self::ev(2, 'join', 10),
            self::ev(2, 'leave', 40),
            self::ev(1, 'leave', 90),
            self::ev(0, 'end', 90),
        ]);
        $this->assertCount(1, $sessions);
        $this->assertSame(self::T, $sessions[0]['start']);
        $this->assertSame(self::T + 5400, $sessions[0]['end']);
        $this->assertSame(session_detector::ENDSOURCE_MARKER, $sessions[0]['endsource']);
        $this->assertSame(5400, $sessions[0]['users'][1]['seconds']);
        $this->assertSame(1800, $sessions[0]['users'][2]['seconds']);
    }

    public function test_overlapping_joins_are_merged(): void {
        // Two tabs: join 0, join 10, leave 30 (closes tab 1), leave 60 (closes tab 2) -> 60 minutes, not 80.
        $sessions = $this->detector()->detect([
            self::ev(1, 'join', 0),
            self::ev(5, 'join', 0),
            self::ev(5, 'join', 10),
            self::ev(5, 'leave', 30),
            self::ev(5, 'leave', 60),
            self::ev(0, 'end', 60),
        ]);
        $user = $sessions[0]['users'][5];
        $this->assertSame(3600, $user['seconds']);
        $this->assertSame([[self::T, self::T + 3600]], $user['intervals']);
        $this->assertSame(2, $user['joins']);
    }

    public function test_rejoin_after_drop_counts_both_visits(): void {
        $sessions = $this->detector()->detect([
            self::ev(1, 'join', 0),
            self::ev(2, 'join', 0),
            self::ev(2, 'leave', 20),
            self::ev(2, 'join', 30),
            self::ev(2, 'leave', 60),
            self::ev(0, 'end', 60),
        ]);
        $this->assertSame(50 * 60, $sessions[0]['users'][2]['seconds']);
        $this->assertSame(2, $sessions[0]['users'][2]['joins']);
        $this->assertSame(self::T + 3600, $sessions[0]['users'][2]['lastleave']);
    }

    public function test_missing_leave_counts_until_meeting_end(): void {
        $sessions = $this->detector()->detect([
            self::ev(1, 'join', 0),
            self::ev(2, 'join', 15), // Never leaves (closed the browser).
            self::ev(1, 'leave', 60),
            self::ev(0, 'end', 75),
        ]);
        $this->assertSame(self::T + 75 * 60, $sessions[0]['end']);
        $this->assertSame(60 * 60, $sessions[0]['users'][2]['seconds']);
        $this->assertNull($sessions[0]['users'][2]['lastleave']);
    }

    public function test_missing_leave_without_marker_uses_last_activity(): void {
        $sessions = $this->detector()->detect([
            self::ev(1, 'join', 0),
            self::ev(2, 'join', 5),
            self::ev(1, 'leave', 50),
        ]);
        $this->assertSame(session_detector::ENDSOURCE_ACTIVITY, $sessions[0]['endsource']);
        $this->assertSame(self::T + 50 * 60, $sessions[0]['end']);
        $this->assertSame(45 * 60, $sessions[0]['users'][2]['seconds']);
    }

    public function test_no_leaves_at_all_uses_default_duration(): void {
        $sessions = (new session_detector(3600, 45 * 60))->detect([
            self::ev(1, 'join', 0),
            self::ev(2, 'join', 15),
        ]);
        $this->assertSame(session_detector::ENDSOURCE_DEFAULT, $sessions[0]['endsource']);
        $this->assertSame(self::T + 45 * 60, $sessions[0]['end']);
        $this->assertSame(45 * 60, $sessions[0]['users'][1]['seconds']);
        $this->assertSame(30 * 60, $sessions[0]['users'][2]['seconds']);
    }

    public function test_gap_splits_sessions(): void {
        $sessions = $this->detector()->detect([
            self::ev(1, 'join', 0),
            self::ev(1, 'leave', 60),
            self::ev(1, 'join', 60 * 24 * 7), // Next week.
            self::ev(1, 'leave', 60 * 24 * 7 + 30),
        ]);
        $this->assertCount(2, $sessions);
        $this->assertSame(3600, $sessions[0]['users'][1]['seconds']);
        $this->assertSame(1800, $sessions[1]['users'][1]['seconds']);
    }

    public function test_end_marker_closes_session_even_within_gap(): void {
        $sessions = $this->detector()->detect([
            self::ev(1, 'join', 0),
            self::ev(0, 'end', 30),
            self::ev(1, 'join', 40), // Room reopened 10 minutes later: a new session.
            self::ev(1, 'leave', 70),
        ]);
        $this->assertCount(2, $sessions);
        $this->assertSame(1800, $sessions[0]['users'][1]['seconds']);
        $this->assertSame(self::T + 40 * 60, $sessions[1]['start']);
    }

    public function test_time_after_end_marker_is_not_counted(): void {
        $sessions = $this->detector()->detect([
            self::ev(1, 'join', 0),
            self::ev(2, 'join', 0),
            self::ev(0, 'end', 60),
            self::ev(2, 'leave', 70), // Late leave after the end: clipped, orphan.
        ]);
        $this->assertCount(1, $sessions);
        $this->assertSame(3600, $sessions[0]['users'][2]['seconds']);
    }

    public function test_orphan_leave_is_ignored(): void {
        $sessions = $this->detector()->detect([
            self::ev(9, 'leave', 0),
            self::ev(1, 'join', 10),
            self::ev(1, 'leave', 40),
        ]);
        $this->assertCount(1, $sessions);
        $this->assertArrayNotHasKey(9, $sessions[0]['users']);
        $this->assertSame(self::T + 600, $sessions[0]['start']);
    }

    public function test_unsorted_input_is_sorted(): void {
        $sessions = $this->detector()->detect([
            self::ev(1, 'leave', 30),
            self::ev(0, 'end', 30),
            self::ev(1, 'join', 0),
        ]);
        $this->assertCount(1, $sessions);
        $this->assertSame(1800, $sessions[0]['users'][1]['seconds']);
    }

    public function test_rejects_invalid_configuration(): void {
        $this->expectException(\coding_exception::class);
        new session_detector(0, 3600);
    }
}

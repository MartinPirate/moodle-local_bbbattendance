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

use local_bbbattendance\event\attendance_threshold_met;
use local_bbbattendance\local\course_config;
use local_bbbattendance\local\grade_pusher;
use local_bbbattendance\local\recompute_service;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_bbbattendance\local\recompute_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_bbbattendance\local\attendance_store::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_bbbattendance\local\attendance_summary::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_bbbattendance\local\grade_pusher::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_bbbattendance\local\completion_signal::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_bbbattendance\local\log_reader::class)]
/**
 * End-to-end recompute: logs -> stored attendance -> gradebook -> completion signal.
 *
 * @package    local_bbbattendance
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_bbbattendance\local\recompute_service
 * @covers \local_bbbattendance\local\attendance_store
 * @covers \local_bbbattendance\local\attendance_summary
 * @covers \local_bbbattendance\local\grade_pusher
 * @covers \local_bbbattendance\local\completion_signal
 * @covers \local_bbbattendance\local\log_reader
 */
final class recompute_service_test extends \advanced_testcase {
    /** @var int Session start used by the fixtures. */
    private const T = 1767258000;

    /** @var \stdClass */
    private \stdClass $course;
    /** @var \stdClass */
    private \stdClass $bbb;
    /** @var \stdClass[] students a (always), b (half), c (absent) */
    private array $s = [];
    /** @var \local_bbbattendance_generator */
    private $gen;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $dg = $this->getDataGenerator();
        $this->course = $dg->create_course(['enablecompletion' => 1]);
        $this->bbb = $dg->create_module('bigbluebuttonbn', ['course' => $this->course->id]);
        foreach (['a', 'b', 'c'] as $key) {
            $this->s[$key] = $dg->create_and_enrol($this->course, 'student');
        }
        $this->gen = $dg->get_plugin_generator('local_bbbattendance');
    }

    /**
     * Two 60 minute sessions: a attends both fully, b half of each, c never joins.
     */
    private function seed_two_sessions(): void {
        foreach ([0, WEEKSECS] as $offset) {
            $start = self::T + $offset;
            $this->gen->create_visit($this->bbb, $this->s['a']->id, $start, $start + 3600);
            $this->gen->create_visit($this->bbb, $this->s['b']->id, $start + 1800, $start + 3600);
            $this->gen->create_end($this->bbb, $start + 3600);
        }
    }

    public function test_recompute_stores_sessions_and_threshold(): void {
        global $DB;
        $this->seed_two_sessions();
        $stats = (new recompute_service())->recompute_course($this->course->id);

        $this->assertSame(2, $stats['sessions']);
        $this->assertSame(3, $stats['students']);
        $this->assertSame(2, $DB->count_records('local_bbbattendance_session', ['bbbid' => $this->bbb->id]));

        $a = $DB->get_records('local_bbbattendance_att', ['userid' => $this->s['a']->id]);
        $b = $DB->get_records('local_bbbattendance_att', ['userid' => $this->s['b']->id]);
        $this->assertCount(2, $a);
        foreach ($a as $row) {
            $this->assertEquals(100, $row->percent);
            $this->assertEquals(1, $row->present);
            $this->assertEquals(3600, $row->seconds);
        }
        foreach ($b as $row) {
            $this->assertEquals(50, $row->percent);
            $this->assertEquals(0, $row->present, '50 % is below the default 70 % threshold');
        }
        $this->assertSame(0, $DB->count_records('local_bbbattendance_att', ['userid' => $this->s['c']->id]));
    }

    public function test_lower_threshold_marks_partial_attendance_present(): void {
        global $DB;
        $this->seed_two_sessions();
        course_config::save($this->course->id, (object) ['threshold' => 50, 'completionthreshold' => 70,
            'grademethod' => 'sessions', 'pushgrades' => 1, 'linkedcmid' => 0]);
        (new recompute_service())->recompute_course($this->course->id);
        $this->assertSame(2, (int) $DB->get_field_sql(
            'SELECT SUM(present) FROM {local_bbbattendance_att} WHERE userid = ?',
            [$this->s['b']->id]
        ));
    }

    public function test_grades_are_pushed_to_gradebook(): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $this->seed_two_sessions();
        (new recompute_service())->recompute_course($this->course->id);

        $item = \grade_item::fetch(['courseid' => $this->course->id, 'itemtype' => grade_pusher::ITEMTYPE,
            'itemmodule' => grade_pusher::ITEMMODULE, 'iteminstance' => $this->course->id]);
        $this->assertNotFalse($item);
        $this->assertEquals(100, $item->grademax);
        $this->assertEquals(100, $item->get_grade($this->s['a']->id, false)->finalgrade);
        $this->assertEquals(0, $item->get_grade($this->s['b']->id, false)->finalgrade);
        $this->assertEquals(0, $item->get_grade($this->s['c']->id, false)->finalgrade);

        // Minutes method: b attended half the minutes -> 50.
        course_config::save($this->course->id, (object) ['threshold' => 70, 'completionthreshold' => 70,
            'grademethod' => 'minutes', 'pushgrades' => 1, 'linkedcmid' => 0]);
        (new recompute_service())->recompute_course($this->course->id);
        $item = \grade_item::fetch(['id' => $item->id]);
        $this->assertEquals(50, $item->get_grade($this->s['b']->id, false)->finalgrade);
    }

    public function test_disabling_grades_removes_the_item(): void {
        $this->seed_two_sessions();
        $service = new recompute_service();
        $service->recompute_course($this->course->id);
        $this->assertTrue((new grade_pusher())->item_exists($this->course->id));

        course_config::save($this->course->id, (object) ['threshold' => 70, 'completionthreshold' => 70,
            'grademethod' => 'sessions', 'pushgrades' => 0, 'linkedcmid' => 0]);
        $service->recompute_course($this->course->id);
        $this->assertFalse((new grade_pusher())->item_exists($this->course->id));
    }

    public function test_completion_signal_fires_once_and_ticks_linked_activity(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/completionlib.php');
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id,
            'completion' => COMPLETION_TRACKING_MANUAL]);
        course_config::save($this->course->id, (object) ['threshold' => 70, 'completionthreshold' => 75,
            'grademethod' => 'sessions', 'pushgrades' => 1, 'linkedcmid' => $page->cmid]);
        $this->seed_two_sessions();

        $sink = $this->redirectEvents();
        (new recompute_service())->recompute_course($this->course->id);
        $events = array_values(array_filter(
            $sink->get_events(),
            static fn($e) => $e instanceof attendance_threshold_met
        ));
        $this->assertCount(1, $events);
        $this->assertEquals($this->s['a']->id, $events[0]->relateduserid);

        $completion = new \completion_info(get_course($this->course->id));
        $cm = get_fast_modinfo($this->course->id)->get_cm($page->cmid);
        $this->assertEquals(COMPLETION_COMPLETE, $completion->get_data($cm, false, $this->s['a']->id)->completionstate);
        $this->assertEquals(COMPLETION_INCOMPLETE, $completion->get_data($cm, false, $this->s['b']->id)->completionstate);
        $this->assertEquals(1, $DB->get_field(
            'local_bbbattendance_result',
            'completed',
            ['courseid' => $this->course->id, 'userid' => $this->s['a']->id]
        ));

        // Recomputing again must not fire the event a second time.
        $sink->clear();
        (new recompute_service())->recompute_course($this->course->id);
        $again = array_filter($sink->get_events(), static fn($e) => $e instanceof attendance_threshold_met);
        $this->assertCount(0, $again);
        $sink->close();
    }

    public function test_session_ids_survive_recompute_and_stale_sessions_go(): void {
        global $DB;
        $this->seed_two_sessions();
        $service = new recompute_service();
        $service->recompute_course($this->course->id);
        $before = $DB->get_fieldset_select(
            'local_bbbattendance_session',
            'id',
            'bbbid = ? ORDER BY sessionstart',
            [$this->bbb->id]
        );

        $service->recompute_course($this->course->id);
        $after = $DB->get_fieldset_select(
            'local_bbbattendance_session',
            'id',
            'bbbid = ? ORDER BY sessionstart',
            [$this->bbb->id]
        );
        $this->assertSame($before, $after);

        // Remove the second week's evidence: its session disappears with its rows.
        $DB->delete_records_select('bigbluebuttonbn_logs', 'timecreated >= ?', [self::T + WEEKSECS]);
        $DB->delete_records_select('local_bbbattendance_mark', 'timecreated >= ?', [self::T + WEEKSECS]);
        $service->recompute_course($this->course->id);
        $this->assertSame(1, $DB->count_records('local_bbbattendance_session', ['bbbid' => $this->bbb->id]));
        $this->assertSame(0, $DB->count_records('local_bbbattendance_att', ['sessionid' => $before[1]]));
    }

    public function test_summary_rows_with_analytics_timing_are_used(): void {
        global $DB;
        $meta = json_encode(['recordid' => 'x', 'data' => [
            'ext_user_id' => $this->s['c']->id,
            'joins' => [['timestamp' => gmdate('c', self::T)]],
            'leaves' => [['timestamp' => (self::T + 2700) * 1000]],
        ]]);
        $this->gen->create_visit($this->bbb, $this->s['a']->id, self::T, self::T + 3600);
        $this->gen->create_log($this->bbb, $this->s['c']->id, 'Summary', self::T + 3700, $meta);
        $this->gen->create_end($this->bbb, self::T + 3600);
        (new recompute_service())->recompute_course($this->course->id);
        $this->assertEquals(75, $DB->get_field('local_bbbattendance_att', 'percent', ['userid' => $this->s['c']->id]));
    }

    public function test_other_course_data_is_not_mixed_in(): void {
        global $DB;
        $dg = $this->getDataGenerator();
        $other = $dg->create_course();
        $otherbbb = $dg->create_module('bigbluebuttonbn', ['course' => $other->id]);
        $dg->enrol_user($this->s['b']->id, $other->id, 'student');
        $this->gen->create_visit($otherbbb, $this->s['b']->id, self::T, self::T + 3600);
        $this->gen->create_end($otherbbb, self::T + 3600);
        $this->seed_two_sessions();

        (new recompute_service())->recompute_course($this->course->id);
        $this->assertSame(
            0,
            $DB->count_records('local_bbbattendance_session', ['courseid' => $other->id]),
            'Recomputing one course must not touch another'
        );
        $peruser = (new local\attendance_summary())->per_user(course_config::for_course($this->course->id));
        $this->assertSame(0, $peruser[$this->s['b']->id]->attended);
    }
}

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

use local_bbbattendance\local\mark_store;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_bbbattendance\task\recompute_attendance::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_bbbattendance\task\recompute_course::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_bbbattendance\observer::class)]
/**
 * Scheduled recompute task, ad hoc task and meeting event observers.
 *
 * @package    local_bbbattendance
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_bbbattendance\task\recompute_attendance
 * @covers \local_bbbattendance\task\recompute_course
 * @covers \local_bbbattendance\observer
 */
final class task_test extends \advanced_testcase {
    public function test_scheduled_task_recomputes_courses_with_new_logs(): void {
        global $DB;
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $course = $dg->create_course();
        $idle = $dg->create_course();
        $bbb = $dg->create_module('bigbluebuttonbn', ['course' => $course->id]);
        $dg->create_module('bigbluebuttonbn', ['course' => $idle->id]);
        $student = $dg->create_and_enrol($course, 'student');
        $gen = $dg->get_plugin_generator('local_bbbattendance');
        $now = time();
        $gen->create_visit($bbb, $student->id, $now - 3600, $now - 600);

        $task = new task\recompute_attendance();
        $task->set_last_run_time($now - 2 * HOURSECS);
        ob_start();
        $task->execute();
        $output = ob_get_clean();

        $this->assertStringContainsString('for 1 course(s)', $output);
        $this->assertSame(1, $DB->count_records('local_bbbattendance_session', ['courseid' => $course->id]));
        $this->assertSame(1, $DB->count_records('local_bbbattendance_result', ['courseid' => $course->id]));
        $this->assertSame(0, $DB->count_records('local_bbbattendance_session', ['courseid' => $idle->id]));
    }

    public function test_scheduled_task_skips_old_evidence(): void {
        global $DB;
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $course = $dg->create_course();
        $bbb = $dg->create_module('bigbluebuttonbn', ['course' => $course->id]);
        $student = $dg->create_and_enrol($course, 'student');
        $old = time() - 30 * DAYSECS;
        $dg->get_plugin_generator('local_bbbattendance')->create_visit($bbb, $student->id, $old, $old + 3600);

        $task = new task\recompute_attendance();
        $task->set_last_run_time(time() - HOURSECS);
        ob_start();
        $task->execute();
        ob_end_clean();
        $this->assertSame(0, $DB->count_records('local_bbbattendance_session'));
    }

    public function test_meeting_left_event_stores_mark_and_queues_recompute(): void {
        global $DB;
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $course = $dg->create_course();
        $bbb = $dg->create_module('bigbluebuttonbn', ['course' => $course->id]);
        $student = $dg->create_and_enrol($course, 'student');
        $this->setUser($student);
        $join = time() - 1800;
        $dg->get_plugin_generator('local_bbbattendance')->create_log($bbb, $student->id, 'Join', $join);

        \mod_bigbluebuttonbn\event\meeting_left::create([
            'context' => \context_module::instance($bbb->cmid),
            'objectid' => $bbb->id,
        ])->trigger();

        $this->assertSame(1, $DB->count_records(
            'local_bbbattendance_mark',
            ['bbbid' => $bbb->id, 'userid' => $student->id, 'marktype' => mark_store::TYPE_LEAVE]
        ));
        $queued = \core\task\manager::get_adhoc_tasks(task\recompute_course::class);
        $this->assertCount(1, $queued);

        // A second event for the same course does not queue a duplicate.
        \mod_bigbluebuttonbn\event\meeting_joined::create([
            'context' => \context_module::instance($bbb->cmid),
            'objectid' => $bbb->id,
        ])->trigger();
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(task\recompute_course::class));

        $this->setAdminUser();
        ob_start();
        $this->runAdhocTasks(task\recompute_course::class);
        ob_end_clean();
        $att = $DB->get_record('local_bbbattendance_att', ['userid' => $student->id], '*', MUST_EXIST);
        $this->assertGreaterThanOrEqual(1799, (int) $att->seconds);
        $this->assertNotEmpty($att->lastleave);
    }

    public function test_meeting_ended_event_sets_true_session_end(): void {
        global $DB;
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $course = $dg->create_course();
        $bbb = $dg->create_module('bigbluebuttonbn', ['course' => $course->id]);
        $teacher = $dg->create_and_enrol($course, 'editingteacher');
        $student = $dg->create_and_enrol($course, 'student');
        $gen = $dg->get_plugin_generator('local_bbbattendance');
        $start = time() - 3600;
        $gen->create_log($bbb, $student->id, 'Join', $start); // Never leaves.

        $this->setUser($teacher);
        \mod_bigbluebuttonbn\event\meeting_ended::create([
            'context' => \context_module::instance($bbb->cmid),
            'objectid' => $bbb->id,
        ])->trigger();

        $this->setAdminUser();
        ob_start();
        $this->runAdhocTasks(task\recompute_course::class);
        ob_end_clean();
        $session = $DB->get_record('local_bbbattendance_session', ['bbbid' => $bbb->id], '*', MUST_EXIST);
        $this->assertSame('marker', $session->endsource);
        $this->assertEquals(100, $DB->get_field('local_bbbattendance_att', 'percent', ['userid' => $student->id]));
    }

    public function test_deleting_activity_removes_its_rows(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $dg = $this->getDataGenerator();
        $course = $dg->create_course();
        $bbb = $dg->create_module('bigbluebuttonbn', ['course' => $course->id]);
        $student = $dg->create_and_enrol($course, 'student');
        $gen = $dg->get_plugin_generator('local_bbbattendance');
        $gen->create_visit($bbb, $student->id, time() - 3600, time() - 60);
        $gen->create_end($bbb, time() - 60);
        (new local\recompute_service())->recompute_course($course->id);
        $this->assertSame(1, $DB->count_records('local_bbbattendance_session', ['bbbid' => $bbb->id]));

        course_delete_module($bbb->cmid);
        $this->assertSame(0, $DB->count_records('local_bbbattendance_session', ['bbbid' => $bbb->id]));
        $this->assertSame(0, $DB->count_records('local_bbbattendance_att', ['bbbid' => $bbb->id]));
        $this->assertSame(0, $DB->count_records('local_bbbattendance_mark', ['bbbid' => $bbb->id]));
    }
}

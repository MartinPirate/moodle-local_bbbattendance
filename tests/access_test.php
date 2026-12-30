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

#[\PHPUnit\Framework\Attributes\CoversNothing]
/**
 * Capability isolation: who can see and change attendance, and only in their own course.
 *
 * @package    local_bbbattendance
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class access_test extends \advanced_testcase {
    public function test_role_defaults(): void {
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $course = $dg->create_course();
        $context = \context_course::instance($course->id);
        $teacher = $dg->create_and_enrol($course, 'editingteacher');
        $assistant = $dg->create_and_enrol($course, 'teacher');
        $student = $dg->create_and_enrol($course, 'student');

        $this->assertTrue(has_capability('local/bbbattendance:view', $context, $teacher));
        $this->assertTrue(has_capability('local/bbbattendance:manage', $context, $teacher));
        $this->assertTrue(has_capability('local/bbbattendance:view', $context, $assistant));
        $this->assertFalse(has_capability('local/bbbattendance:manage', $context, $assistant));
        $this->assertFalse(has_capability('local/bbbattendance:view', $context, $student));
        $this->assertFalse(has_capability('local/bbbattendance:manage', $context, $student));
        $this->assertTrue(has_capability('local/bbbattendance:betracked', $context, $student));
        $this->assertFalse(has_capability('local/bbbattendance:betracked', $context, $teacher));
    }

    public function test_teacher_of_one_course_cannot_view_another(): void {
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $mine = $dg->create_course();
        $theirs = $dg->create_course();
        $teacher = $dg->create_and_enrol($mine, 'editingteacher');

        $this->assertTrue(has_capability('local/bbbattendance:view', \context_course::instance($mine->id), $teacher));
        $this->assertFalse(has_capability('local/bbbattendance:view', \context_course::instance($theirs->id), $teacher));

        $this->setUser($teacher);
        $this->expectException(\required_capability_exception::class);
        require_capability('local/bbbattendance:view', \context_course::instance($theirs->id));
    }

    public function test_student_is_refused_the_report(): void {
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $course = $dg->create_course();
        $student = $dg->create_and_enrol($course, 'student');
        $this->setUser($student);
        $this->expectException(\required_capability_exception::class);
        require_capability('local/bbbattendance:view', \context_course::instance($course->id));
    }

    public function test_only_tracked_users_appear_in_summary(): void {
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $course = $dg->create_course();
        $student = $dg->create_and_enrol($course, 'student');
        $teacher = $dg->create_and_enrol($course, 'editingteacher');
        $outsider = $dg->create_user();

        $users = (new local\attendance_summary())->tracked_users($course->id);
        $this->assertArrayHasKey($student->id, $users);
        $this->assertArrayNotHasKey($teacher->id, $users);
        $this->assertArrayNotHasKey($outsider->id, $users);
    }

    public function test_navigation_link_only_for_viewers(): void {
        global $CFG, $PAGE;
        require_once($CFG->dirroot . '/local/bbbattendance/lib.php');
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $course = $dg->create_course();
        $context = \context_course::instance($course->id);
        $student = $dg->create_and_enrol($course, 'student');
        $teacher = $dg->create_and_enrol($course, 'editingteacher');

        foreach ([[$teacher, true], [$student, false]] as [$user, $expected]) {
            $this->setUser($user);
            $PAGE->set_url('/course/view.php', ['id' => $course->id]);
            $root = \navigation_node::create('root');
            local_bbbattendance_extend_navigation_course($root, $course, $context);
            $this->assertSame($expected, (bool) $root->find('local_bbbattendance', null));
        }
    }
}

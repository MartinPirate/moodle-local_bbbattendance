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

namespace local_bbbattendance\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use local_bbbattendance\local\mark_store;
use local_bbbattendance\local\recompute_service;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_bbbattendance\privacy\provider::class)]
/**
 * Privacy provider.
 *
 * @package    local_bbbattendance
 * @category   test
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_bbbattendance\privacy\provider
 */
final class provider_test extends provider_testcase {
    /** @var \stdClass */
    private \stdClass $course;
    /** @var \stdClass */
    private \stdClass $othercourse;
    /** @var \stdClass */
    private \stdClass $u1;
    /** @var \stdClass */
    private \stdClass $u2;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $dg = $this->getDataGenerator();
        $gen = $dg->get_plugin_generator('local_bbbattendance');
        $this->course = $dg->create_course();
        $this->othercourse = $dg->create_course();
        $this->u1 = $dg->create_and_enrol($this->course, 'student');
        $this->u2 = $dg->create_and_enrol($this->course, 'student');
        $dg->enrol_user($this->u1->id, $this->othercourse->id, 'student');
        $t = time() - DAYSECS;
        foreach ([$this->course, $this->othercourse] as $course) {
            $bbb = $dg->create_module('bigbluebuttonbn', ['course' => $course->id]);
            $gen->create_visit($bbb, $this->u1->id, $t, $t + 3600);
            if ((int) $course->id === (int) $this->course->id) {
                $gen->create_visit($bbb, $this->u2->id, $t, $t + 1200);
            }
            (new mark_store())->add(
                mark_store::TYPE_LEAVE,
                (int) $course->id,
                (int) $bbb->id,
                (int) $this->u1->id,
                $t + 3600
            );
            $gen->create_end($bbb, $t + 3600);
            (new recompute_service())->recompute_course($course->id);
        }
    }

    public function test_get_metadata(): void {
        $collection = provider::get_metadata(new \core_privacy\local\metadata\collection('local_bbbattendance'));
        $this->assertCount(4, $collection->get_collection());
    }

    public function test_get_contexts_for_userid(): void {
        $contexts = provider::get_contexts_for_userid($this->u1->id)->get_contextids();
        sort($contexts);
        $expected = [\context_course::instance($this->course->id)->id, \context_course::instance($this->othercourse->id)->id];
        sort($expected);
        $this->assertEquals($expected, array_values(array_unique($contexts)));
        $this->assertEquals(
            [\context_course::instance($this->course->id)->id],
            array_values(array_unique(provider::get_contexts_for_userid($this->u2->id)->get_contextids()))
        );
    }

    public function test_get_users_in_context(): void {
        $userlist = new userlist(\context_course::instance($this->course->id), 'local_bbbattendance');
        provider::get_users_in_context($userlist);
        $ids = $userlist->get_userids();
        sort($ids);
        $expected = [(int) $this->u1->id, (int) $this->u2->id];
        sort($expected);
        $this->assertEquals($expected, array_map('intval', $ids));
    }

    public function test_export_user_data(): void {
        $context = \context_course::instance($this->course->id);
        $this->export_context_data_for_user($this->u1->id, $context, 'local_bbbattendance');
        $writer = writer::with_context($context);
        $this->assertTrue($writer->has_any_data());
        $data = $writer->get_data([get_string('pluginname', 'local_bbbattendance')]);
        $this->assertCount(1, $data->sessions);
        $this->assertEquals(100, $data->sessions[0]->percent);
        $this->assertEquals(100, $data->overall->overallpercent);
        $this->assertCount(1, $data->leaves);
    }

    public function test_delete_data_for_user(): void {
        global $DB;
        $context = \context_course::instance($this->course->id);
        provider::delete_data_for_user(new approved_contextlist($this->u1, 'local_bbbattendance', [$context->id]));
        foreach (['local_bbbattendance_att', 'local_bbbattendance_result', 'local_bbbattendance_mark'] as $table) {
            $this->assertSame(0, $DB->count_records($table, ['courseid' => $this->course->id, 'userid' => $this->u1->id]));
            $this->assertGreaterThan(0, $DB->count_records($table, ['courseid' => $this->othercourse->id,
                'userid' => $this->u1->id]), "Other course kept in $table");
        }
        $this->assertGreaterThan(0, $DB->count_records('local_bbbattendance_att', ['courseid' => $this->course->id,
            'userid' => $this->u2->id]));
    }

    public function test_delete_data_for_users(): void {
        global $DB;
        $context = \context_course::instance($this->course->id);
        provider::delete_data_for_users(new approved_userlist($context, 'local_bbbattendance', [$this->u2->id]));
        $this->assertSame(0, $DB->count_records('local_bbbattendance_att', ['courseid' => $this->course->id,
            'userid' => $this->u2->id]));
        $this->assertGreaterThan(0, $DB->count_records('local_bbbattendance_att', ['courseid' => $this->course->id,
            'userid' => $this->u1->id]));
    }

    public function test_delete_data_for_all_users_in_context(): void {
        global $DB;
        provider::delete_data_for_all_users_in_context(\context_course::instance($this->course->id));
        $this->assertSame(0, $DB->count_records('local_bbbattendance_att', ['courseid' => $this->course->id]));
        $this->assertSame(0, $DB->count_records('local_bbbattendance_result', ['courseid' => $this->course->id]));
        $this->assertGreaterThan(0, $DB->count_records('local_bbbattendance_att', ['courseid' => $this->othercourse->id]));
    }
}

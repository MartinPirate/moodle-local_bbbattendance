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

use local_bbbattendance\local\attendance_store;
use local_bbbattendance\local\mark_store;
use local_bbbattendance\local\recompute_service;

/**
 * Event observers: capture leave / end moments core only sends to the logstore,
 * and queue a near-real-time recompute of the course.
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * A user joined: the Join row is already in bigbluebuttonbn_logs, just queue a recompute.
     *
     * @param \mod_bigbluebuttonbn\event\meeting_joined $event
     */
    public static function meeting_joined(\mod_bigbluebuttonbn\event\meeting_joined $event): void {
        recompute_service::queue_course((int) $event->courseid);
    }

    /**
     * A user left: store the leave moment, then queue a recompute.
     *
     * @param \mod_bigbluebuttonbn\event\meeting_left $event
     */
    public static function meeting_left(\mod_bigbluebuttonbn\event\meeting_left $event): void {
        (new mark_store())->add(
            mark_store::TYPE_LEAVE,
            (int) $event->courseid,
            (int) $event->objectid,
            (int) $event->userid,
            (int) $event->timecreated
        );
        recompute_service::queue_course((int) $event->courseid);
    }

    /**
     * The meeting was ended for everyone: store the true session end, then queue a recompute.
     *
     * @param \mod_bigbluebuttonbn\event\meeting_ended $event
     */
    public static function meeting_ended(\mod_bigbluebuttonbn\event\meeting_ended $event): void {
        (new mark_store())->add(
            mark_store::TYPE_END,
            (int) $event->courseid,
            (int) $event->objectid,
            null,
            (int) $event->timecreated
        );
        recompute_service::queue_course((int) $event->courseid);
    }

    /**
     * A BigBlueButton activity was deleted: drop its computed rows and marks.
     *
     * @param \core\event\course_module_deleted $event
     */
    public static function course_module_deleted(\core\event\course_module_deleted $event): void {
        if (($event->other['modulename'] ?? '') !== 'bigbluebuttonbn') {
            return;
        }
        (new attendance_store())->delete_instance((int) $event->other['instanceid']);
        recompute_service::queue_course((int) $event->courseid);
    }

    /**
     * A course was deleted: drop everything stored for it.
     *
     * @param \core\event\course_deleted $event
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        (new attendance_store())->delete_course((int) $event->objectid);
    }
}

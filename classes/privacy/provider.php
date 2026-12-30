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

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider: attendance rows, course results and captured leave marks are personal data,
 * stored per course.
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var string[] Tables with a userid column, all scoped by courseid. */
    private const USER_TABLES = ['local_bbbattendance_att', 'local_bbbattendance_result', 'local_bbbattendance_mark'];

    /**
     * Describe stored data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_bbbattendance_att', [
            'userid' => 'privacy:metadata:att:userid',
            'seconds' => 'privacy:metadata:att:seconds',
            'percent' => 'privacy:metadata:att:percent',
            'present' => 'privacy:metadata:att:present',
            'joincount' => 'privacy:metadata:att:joincount',
            'firstjoin' => 'privacy:metadata:att:firstjoin',
            'lastleave' => 'privacy:metadata:att:lastleave',
        ], 'privacy:metadata:att');
        $collection->add_database_table('local_bbbattendance_result', [
            'userid' => 'privacy:metadata:result:userid',
            'overall' => 'privacy:metadata:result:overall',
            'completed' => 'privacy:metadata:result:completed',
            'timecompleted' => 'privacy:metadata:result:timecompleted',
        ], 'privacy:metadata:result');
        $collection->add_database_table('local_bbbattendance_mark', [
            'userid' => 'privacy:metadata:mark:userid',
            'marktype' => 'privacy:metadata:mark:marktype',
            'timecreated' => 'privacy:metadata:mark:timecreated',
        ], 'privacy:metadata:mark');
        $collection->add_subsystem_link('core_grades', [], 'privacy:metadata:core_grades');
        return $collection;
    }

    /**
     * Course contexts holding data for a user.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        foreach (self::USER_TABLES as $index => $table) {
            $sql = "SELECT ctx.id
                      FROM {context} ctx
                      JOIN {{$table}} t ON t.courseid = ctx.instanceid AND ctx.contextlevel = :level{$index}
                     WHERE t.userid = :userid{$index}";
            $contextlist->add_from_sql($sql, ["level{$index}" => CONTEXT_COURSE, "userid{$index}" => $userid]);
        }
        return $contextlist;
    }

    /**
     * Users with data in a course context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof \context_course) {
            return;
        }
        foreach (self::USER_TABLES as $table) {
            $userlist->add_from_sql(
                'userid',
                "SELECT userid FROM {{$table}} WHERE courseid = :courseid AND userid IS NOT NULL",
                ['courseid' => $context->instanceid]
            );
        }
    }

    /**
     * Export a user's attendance per course.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_course) {
                continue;
            }
            $courseid = (int) $context->instanceid;
            $sessions = $DB->get_records_sql("SELECT a.id, b.name, s.sessionstart, s.sessionend, a.seconds, a.percent,
                                                     a.present, a.joincount, a.firstjoin, a.lastleave
                                                FROM {local_bbbattendance_att} a
                                                JOIN {local_bbbattendance_session} s ON s.id = a.sessionid
                                           LEFT JOIN {bigbluebuttonbn} b ON b.id = a.bbbid
                                               WHERE a.courseid = :courseid AND a.userid = :userid
                                            ORDER BY s.sessionstart", ['courseid' => $courseid, 'userid' => $userid]);
            $result = $DB->get_record('local_bbbattendance_result', ['courseid' => $courseid, 'userid' => $userid]);
            $marks = $DB->get_records(
                'local_bbbattendance_mark',
                ['courseid' => $courseid, 'userid' => $userid],
                'timecreated',
                'id, marktype, timecreated'
            );
            if (!$sessions && !$result && !$marks) {
                continue;
            }
            $data = (object) [
                'sessions' => array_values(array_map(static fn($r) => (object) [
                    'activity' => format_string((string) $r->name),
                    'sessionstart' => transform::datetime($r->sessionstart),
                    'sessionend' => transform::datetime($r->sessionend),
                    'minutespresent' => round($r->seconds / 60, 1),
                    'percent' => (float) $r->percent,
                    'present' => transform::yesno($r->present),
                    'joins' => (int) $r->joincount,
                    'firstjoin' => $r->firstjoin ? transform::datetime($r->firstjoin) : null,
                    'lastleave' => $r->lastleave ? transform::datetime($r->lastleave) : null,
                ], $sessions)),
                'overall' => $result ? (object) [
                    'sessions' => (int) $result->sessions,
                    'attended' => (int) $result->attended,
                    'overallpercent' => (float) $result->overall,
                    'completed' => transform::yesno($result->completed),
                    'timecompleted' => $result->timecompleted ? transform::datetime($result->timecompleted) : null,
                ] : null,
                'leaves' => array_values(array_map(static fn($m) => transform::datetime($m->timecreated), $marks)),
            ];
            writer::with_context($context)->export_data([get_string('pluginname', 'local_bbbattendance')], $data);
        }
    }

    /**
     * Delete everything for all users in a course context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if (!$context instanceof \context_course) {
            return;
        }
        foreach (self::USER_TABLES as $table) {
            $DB->delete_records_select(
                $table,
                'courseid = :courseid AND userid IS NOT NULL',
                ['courseid' => $context->instanceid]
            );
        }
    }

    /**
     * Delete one user's data in the approved contexts.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_course) {
                continue;
            }
            foreach (self::USER_TABLES as $table) {
                $DB->delete_records($table, ['courseid' => $context->instanceid, 'userid' => $userid]);
            }
        }
    }

    /**
     * Delete several users' data in one course context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        $context = $userlist->get_context();
        $userids = $userlist->get_userids();
        if (!$context instanceof \context_course || !$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['courseid'] = $context->instanceid;
        foreach (self::USER_TABLES as $table) {
            $DB->delete_records_select($table, "courseid = :courseid AND userid $insql", $params);
        }
    }
}

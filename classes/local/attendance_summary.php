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
 * Read-side aggregation over the computed attendance rows: per student and per session.
 *
 * Every query is scoped by course id; an optional activity id narrows it further.
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class attendance_summary {
    /**
     * Students whose attendance is tracked: active enrolments holding local/bbbattendance:betracked.
     *
     * @param int $courseid
     * @return array userid => user record (with name fields and email)
     */
    public function tracked_users(int $courseid): array {
        $context = \context_course::instance($courseid);
        $fields = 'u.id, u.email, u.idnumber, ' . implode(', ', array_map(
            static fn(string $f): string => 'u.' . $f,
            \core_user\fields::get_name_fields()
        ));
        return get_enrolled_users(
            $context,
            'local/bbbattendance:betracked',
            0,
            $fields,
            'u.lastname, u.firstname',
            0,
            0,
            true
        );
    }

    /**
     * Sessions of the course (or of one activity), oldest first.
     *
     * @param int $courseid
     * @param int|null $bbbid
     * @return array session records with bbbname
     */
    public function sessions(int $courseid, ?int $bbbid = null): array {
        global $DB;
        $params = ['courseid' => $courseid];
        $where = 's.courseid = :courseid';
        if ($bbbid) {
            $where .= ' AND s.bbbid = :bbbid';
            $params['bbbid'] = $bbbid;
        }
        return $DB->get_records_sql("SELECT s.*, b.name AS bbbname
                                       FROM {" . attendance_store::SESSIONS . "} s
                                       JOIN {bigbluebuttonbn} b ON b.id = s.bbbid
                                      WHERE $where
                                   ORDER BY s.sessionstart ASC, s.id ASC", $params);
    }

    /**
     * Per-student totals.
     *
     * @param course_config $config
     * @param int|null $bbbid restrict to one activity
     * @return array userid => object {user, sessions, attended, seconds, sessionseconds, overall, completed}
     */
    public function per_user(course_config $config, ?int $bbbid = null): array {
        global $DB;
        $courseid = $config->courseid;
        $users = $this->tracked_users($courseid);
        $sessions = $this->sessions($courseid, $bbbid);
        $sessioncount = count($sessions);
        $sessionseconds = 0;
        foreach ($sessions as $session) {
            $sessionseconds += max(0, $session->sessionend - $session->sessionstart);
        }

        $totals = [];
        if ($users && $sessions) {
            [$usersql, $params] = $DB->get_in_or_equal(array_keys($users), SQL_PARAMS_NAMED, 'u');
            $params['courseid'] = $courseid;
            $where = "a.courseid = :courseid AND a.userid $usersql";
            if ($bbbid) {
                $where .= ' AND a.bbbid = :bbbid';
                $params['bbbid'] = $bbbid;
            }
            $totals = $DB->get_records_sql("SELECT a.userid, SUM(a.present) AS attended, SUM(a.seconds) AS seconds,
                                                   COUNT(a.id) AS joinedsessions
                                              FROM {" . attendance_store::ATTENDANCE . "} a
                                             WHERE $where
                                          GROUP BY a.userid", $params);
        }

        $result = [];
        foreach ($users as $userid => $user) {
            $attended = (int) ($totals[$userid]->attended ?? 0);
            $seconds = (int) ($totals[$userid]->seconds ?? 0);
            $overall = attendance_rules::overall($config->grademethod, $attended, $sessioncount, $seconds, $sessionseconds);
            $result[$userid] = (object) [
                'user' => $user,
                'sessions' => $sessioncount,
                'joinedsessions' => (int) ($totals[$userid]->joinedsessions ?? 0),
                'attended' => $attended,
                'seconds' => $seconds,
                'sessionseconds' => $sessionseconds,
                'overall' => $overall,
                'completed' => attendance_rules::meets_completion($overall, $sessioncount, $config->completionthreshold),
            ];
        }
        return $result;
    }

    /**
     * Per-session rates among tracked students (absent students count as 0 %).
     *
     * @param int $courseid
     * @param int|null $bbbid
     * @return array sessionid => object {session, tracked, present, joined, avgpercent, rate}
     */
    public function per_session(int $courseid, ?int $bbbid = null): array {
        global $DB;
        $users = $this->tracked_users($courseid);
        $sessions = $this->sessions($courseid, $bbbid);
        $tracked = count($users);

        $stats = [];
        if ($users && $sessions) {
            [$usersql, $params] = $DB->get_in_or_equal(array_keys($users), SQL_PARAMS_NAMED, 'u');
            [$sessql, $sesparams] = $DB->get_in_or_equal(array_keys($sessions), SQL_PARAMS_NAMED, 's');
            $params += $sesparams;
            $params['courseid'] = $courseid;
            $stats = $DB->get_records_sql("SELECT a.sessionid, SUM(a.present) AS present, COUNT(a.id) AS joined,
                                                  SUM(a.percent) AS percentsum
                                             FROM {" . attendance_store::ATTENDANCE . "} a
                                            WHERE a.courseid = :courseid AND a.userid $usersql AND a.sessionid $sessql
                                         GROUP BY a.sessionid", $params);
        }

        $result = [];
        foreach ($sessions as $id => $session) {
            $present = (int) ($stats[$id]->present ?? 0);
            $result[$id] = (object) [
                'session' => $session,
                'tracked' => $tracked,
                'present' => $present,
                'joined' => (int) ($stats[$id]->joined ?? 0),
                'avgpercent' => $tracked ? round(((float) ($stats[$id]->percentsum ?? 0)) / $tracked, 1) : 0.0,
                'rate' => $tracked ? round($present * 100 / $tracked, 1) : 0.0,
            ];
        }
        return $result;
    }

    /**
     * Rows for one session: every tracked student, with their attendance (or absent).
     *
     * @param \stdClass $session session record
     * @return array list of objects {user, att|null}
     */
    public function session_rows(\stdClass $session): array {
        global $DB;
        $users = $this->tracked_users((int) $session->courseid);
        $att = $DB->get_records(
            attendance_store::ATTENDANCE,
            ['sessionid' => $session->id, 'courseid' => $session->courseid],
            '',
            'userid, seconds, percent, present, joincount, firstjoin, lastleave'
        );
        $rows = [];
        foreach ($users as $userid => $user) {
            $rows[] = (object) ['user' => $user, 'att' => $att[$userid] ?? null];
        }
        return $rows;
    }
}

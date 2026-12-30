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

/**
 * Demo seeder: two BigBlueButton activities and realistic join/leave logs for 20 students over 6 sessions.
 *
 * No BigBlueButton server is needed. The rows written are exactly what core
 * mod_bigbluebuttonbn writes ('Join' rows in bigbluebuttonbn_logs) plus 'Logout'
 * rows for leaves and meeting-end marks (what this plugin's observer records when
 * a moderator ends the meeting). Re-running it replaces the demo data.
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/course/lib.php');

use local_bbbattendance\local\course_config;
use local_bbbattendance\local\mark_store;
use local_bbbattendance\local\recompute_service;

[$options, $unrecognised] = cli_get_params(
    ['courseid' => 0, 'shortname' => '', 'students' => 20, 'seed' => 2027, 'help' => false],
    ['h' => 'help']
);
if ($unrecognised) {
    cli_error(get_string('cliunknowoption', 'admin', implode("\n  ", $unrecognised)));
}
if ($options['help']) {
    echo "Seed demo BigBlueButton attendance data.

Options:
  --courseid=ID      Course to seed (default: the first non-site course, or a new BBB101 course).
  --shortname=NAME   Course to seed by shortname (created if missing).
  --students=N       Students to have enrolled (default 20, max 200).
  --seed=N           Random seed for reproducible data (default 2027).
  -h, --help         Print this help.

Example:
  php local/bbbattendance/cli/seed_demo.php --shortname=BBB101
";
    exit(0);
}

\core\session\manager::set_user(get_admin());
$generator = new testing_data_generator();
$studentcount = min(200, max(1, (int) $options['students']));
mt_srand((int) $options['seed']);

// 1. Course.
if ($options['courseid']) {
    $course = get_course((int) $options['courseid']);
} else if ($options['shortname'] !== '') {
    $course = $DB->get_record('course', ['shortname' => $options['shortname']]);
    if (!$course) {
        $course = $generator->create_course(['shortname' => $options['shortname'],
            'fullname' => 'Live Classes Demo (' . $options['shortname'] . ')', 'enablecompletion' => 1]);
    }
} else {
    $course = $DB->get_records_select('course', 'id <> ?', [SITEID], 'id ASC', '*', 0, 1);
    $course = $course ? reset($course) : $generator->create_course(['shortname' => 'BBB101',
        'fullname' => 'Live Classes Demo', 'enablecompletion' => 1]);
}
if (empty($course->enablecompletion)) {
    $DB->set_field('course', 'enablecompletion', 1, ['id' => $course->id]);
    rebuild_course_cache($course->id, true);
    $course = get_course($course->id);
}
cli_writeln("Course: {$course->fullname} (id {$course->id})");

// 2. BigBlueButton must be enabled (it ships disabled).
\core\plugininfo\mod::enable_plugin('bigbluebuttonbn', 1);

// 3. People.
$context = context_course::instance($course->id);
$studentrole = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
$teacherrole = $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
$names = [
    ['Amina', 'Otieno'], ['Brian', 'Kamau'], ['Chloe', 'Njeri'], ['David', 'Mwangi'], ['Esther', 'Wanjiru'],
    ['Faith', 'Achieng'], ['George', 'Kiprop'], ['Hannah', 'Mutua'], ['Isaac', 'Omondi'], ['Joy', 'Chebet'],
    ['Kevin', 'Waweru'], ['Lucy', 'Atieno'], ['Moses', 'Kariuki'], ['Naomi', 'Wambui'], ['Oscar', 'Kibet'],
    ['Purity', 'Nyambura'], ['Quincy', 'Ouma'], ['Ruth', 'Jeptoo'], ['Samuel', 'Gitau'], ['Tabitha', 'Moraa'],
];
$students = array_values(get_enrolled_users(
    $context,
    'local/bbbattendance:betracked',
    0,
    'u.id, u.firstname, u.lastname',
    'u.id',
    0,
    0,
    true
));
for ($i = count($students); $i < $studentcount; $i++) {
    $username = sprintf('bbbstudent%02d', $i + 1);
    $user = $DB->get_record('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id]);
    if (!$user) {
        [$first, $last] = $names[$i % count($names)];
        $user = $generator->create_user(['username' => $username, 'firstname' => $first, 'lastname' => $last,
            'email' => $username . '@example.com']);
    }
    $generator->enrol_user($user->id, $course->id, $studentrole);
    $students[] = $user;
}
$students = array_slice($students, 0, $studentcount);

$teachers = get_enrolled_users($context, 'local/bbbattendance:manage', 0, 'u.id', 'u.id', 0, 1, true);
if ($teachers) {
    $teacher = reset($teachers);
} else {
    $teacher = $DB->get_record('user', ['username' => 'bbbteacher', 'mnethostid' => $CFG->mnet_localhost_id]) ?:
        $generator->create_user(['username' => 'bbbteacher', 'firstname' => 'Grace', 'lastname' => 'Mutiso',
            'email' => 'bbbteacher@example.com']);
    $generator->enrol_user($teacher->id, $course->id, $teacherrole);
}
cli_writeln(count($students) . " students, teacher id {$teacher->id}");

// 4. Activities (reused on re-run; their old demo logs are cleared).
$bbbgenerator = $generator->get_plugin_generator('mod_bigbluebuttonbn');
$plan = [
    // Name => [sessions, minutes, weekday offset from Monday, start hour].
    'Weekly live lecture' => [4, 90, 0, 9],
    'Tutorial clinic' => [2, 60, 3, 14],
];
$instances = [];
foreach (array_keys($plan) as $name) {
    $bbb = $DB->get_record('bigbluebuttonbn', ['course' => $course->id, 'name' => $name]);
    if (!$bbb) {
        $bbb = $bbbgenerator->create_instance(['course' => $course->id, 'name' => $name,
            'intro' => 'Live class on BigBlueButton.']);
        $bbb = $DB->get_record('bigbluebuttonbn', ['id' => $bbb->id], '*', MUST_EXIST);
    }
    $DB->delete_records('bigbluebuttonbn_logs', ['bigbluebuttonbnid' => $bbb->id]);
    $DB->delete_records('local_bbbattendance_mark', ['bbbid' => $bbb->id]);
    $instances[$name] = $bbb;
}

// 5. Student behaviour profiles: most are steady, some drift in late, drop and rejoin, leave early or skip.
$profiles = [];
foreach ($students as $index => $student) {
    $profiles[$student->id] = match (true) {
        $index === 7 => 'chronic',
        $index % 10 === 3 => 'late',
        $index % 10 === 5 => 'dropper',
        $index % 10 === 8 => 'early',
        $index % 10 === 9 => 'twotabs',
        default => 'steady',
    };
}

$marks = new mark_store();
$rows = 0;
$monday = strtotime('monday this week', time());
$sessionindex = 0;
foreach ($plan as $name => [$sessions, $minutes, $weekday, $hour]) {
    $bbb = $instances[$name];
    $meetingid = $bbb->meetingid . '-' . $course->id . '-' . $bbb->id;
    for ($s = 0; $s < $sessions; $s++) {
        $sessionindex++;
        $start = $monday - ($sessions - $s) * WEEKSECS + $weekday * DAYSECS + $hour * HOURSECS;
        $end = $start + $minutes * MINSECS;
        $log = static function (int $userid, string $type, int $time) use (&$rows, $DB, $course, $bbb, $meetingid): void {
            $DB->insert_record('bigbluebuttonbn_logs', (object) [
                'courseid' => $course->id,
                'bigbluebuttonbnid' => $bbb->id,
                'userid' => $userid,
                'timecreated' => $time,
                'meetingid' => $meetingid,
                'log' => $type,
                'meta' => $type === 'Join' ? json_encode(['origin' => 0]) : null,
            ]);
            $rows++;
        };
        $rand = static fn(int $min, int $max): int => mt_rand($min * MINSECS, $max * MINSECS);

        // The moderator opens the room a few minutes early and stays to the end.
        $log((int) $teacher->id, 'Join', $start - $rand(2, 5));
        $log((int) $teacher->id, 'Logout', $end);

        foreach ($students as $student) {
            $uid = (int) $student->id;
            $profile = $profiles[$uid];
            $absentchance = $profile === 'chronic' ? 70 : 6;
            if (mt_rand(1, 100) <= $absentchance) {
                continue;
            }
            $missingleave = mt_rand(1, 100) <= 8; // Browser closed: no leave reaches Moodle.
            switch ($profile) {
                case 'late':
                    $log($uid, 'Join', $start + $rand(15, 40));
                    break;
                case 'dropper':
                    $join = $start + $rand(0, 5);
                    $drop = $join + $rand(20, 40);
                    $log($uid, 'Join', $join);
                    $log($uid, 'Logout', $drop);
                    $log($uid, 'Join', $drop + $rand(3, 12));
                    break;
                case 'early':
                    $log($uid, 'Join', $start + $rand(0, 6));
                    $log($uid, 'Logout', $start + (int) ($minutes * MINSECS * mt_rand(30, 60) / 100));
                    continue 2;
                case 'twotabs':
                    $join = $start + $rand(0, 4);
                    $log($uid, 'Join', $join);
                    $log($uid, 'Join', $join + $rand(8, 15)); // Second tab: overlaps the first.
                    $log($uid, 'Logout', $join + $rand(30, 45));
                    break;
                case 'chronic':
                    $log($uid, 'Join', $start + $rand(10, 30));
                    $log($uid, 'Logout', $start + $rand(35, 55));
                    continue 2;
                default:
                    $log($uid, 'Join', $start + $rand(0, 7));
            }
            if (!$missingleave) {
                $log($uid, 'Logout', $end - $rand(0, 4));
            }
        }

        // The moderator ends the meeting (except once, to show an estimated end).
        if ($sessionindex !== 3) {
            $marks->add(mark_store::TYPE_END, (int) $course->id, (int) $bbb->id, (int) $teacher->id, $end);
        }
        cli_writeln(sprintf('  %s session %d: %s', $name, $s + 1, userdate($start)));
    }
}
cli_writeln("Inserted $rows log rows.");

// 6. A manual-completion page that the completion signal ticks, and course rules.
$pagename = 'Live class attendance requirement';
$cmid = $DB->get_field_sql("SELECT cm.id FROM {course_modules} cm
                              JOIN {modules} m ON m.id = cm.module AND m.name = 'page'
                              JOIN {page} p ON p.id = cm.instance
                             WHERE cm.course = ? AND p.name = ?", [$course->id, $pagename]);
if (!$cmid) {
    $page = $generator->create_module('page', ['course' => $course->id, 'name' => $pagename,
        'intro' => 'Ticked automatically when your live class attendance reaches the course threshold.',
        'content' => '<p>Attend at least 75 % of live classes to complete this requirement.</p>',
        'completion' => COMPLETION_TRACKING_MANUAL]);
    $cmid = $page->cmid;
}
course_config::save((int) $course->id, (object) ['threshold' => 70, 'completionthreshold' => 75,
    'grademethod' => course_config::METHOD_SESSIONS, 'pushgrades' => 1, 'linkedcmid' => (int) $cmid]);

$stats = (new recompute_service())->recompute_course((int) $course->id);
cli_writeln("Recomputed: {$stats['sessions']} sessions, {$stats['students']} students, " .
    "{$stats['newlycompleted']} newly reached the threshold.");
cli_writeln('Report: ' . (new moodle_url('/local/bbbattendance/report.php', ['courseid' => $course->id]))->out(false));

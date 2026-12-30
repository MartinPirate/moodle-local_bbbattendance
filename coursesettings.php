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
 * Per-course attendance rules.
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_bbbattendance\form\course_settings;
use local_bbbattendance\local\course_config;
use local_bbbattendance\local\recompute_service;

$courseid = required_param('courseid', PARAM_INT);
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/bbbattendance:manage', $context);

$url = new moodle_url('/local/bbbattendance/coursesettings.php', ['courseid' => $course->id]);
$reporturl = new moodle_url('/local/bbbattendance/report.php', ['courseid' => $course->id]);
$title = get_string('coursesettings', 'local_bbbattendance');

$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title($title . ' | ' . format_string($course->shortname));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->navbar->add(get_string('reportname', 'local_bbbattendance'), $reporturl);
$PAGE->navbar->add($title);

$form = new course_settings($url, ['courseid' => $course->id]);
$config = course_config::for_course($course->id);
$form->set_data([
    'courseid' => $course->id,
    'threshold' => $config->threshold,
    'completionthreshold' => $config->completionthreshold,
    'grademethod' => $config->grademethod,
    'pushgrades' => (int) $config->pushgrades,
    'linkedcmid' => $config->linkedcmid,
]);

if ($form->is_cancelled()) {
    redirect($reporturl);
} else if ($data = $form->get_data()) {
    course_config::save($course->id, $data);
    $stats = (new recompute_service())->recompute_course($course->id);
    redirect(
        $reporturl,
        get_string('settingssaved', 'local_bbbattendance', (object) $stats),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo html_writer::div(get_string('coursesettings_intro', 'local_bbbattendance'), 'text-muted mb-4');
$form->display();
echo $OUTPUT->footer();

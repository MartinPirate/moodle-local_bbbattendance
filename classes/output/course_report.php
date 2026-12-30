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

namespace local_bbbattendance\output;

use local_bbbattendance\local\course_config;
use moodle_url;

/**
 * Course (or single activity) attendance report.
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_report implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param \stdClass $course
     * @param course_config $config
     * @param int $bbbid selected activity, 0 = all
     * @param array $activities bbbid => name
     * @param array $peruser attendance_summary::per_user()
     * @param array $persession attendance_summary::per_session()
     * @param bool $canmanage
     */
    public function __construct(
        /** @var \stdClass Course. */
        private readonly \stdClass $course,
        /** @var course_config Config. */
        private readonly course_config $config,
        /** @var int selected activity, 0 = all */
        private readonly int $bbbid,
        /** @var array bbbid => name */
        private readonly array $activities,
        /** @var array attendance_summary::per_user() */
        private readonly array $peruser,
        /** @var array attendance_summary::per_session() */
        private readonly array $persession,
        /** @var bool Canmanage. */
        private readonly bool $canmanage,
    ) {
    }

    /**
     * Template context.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $base = ['courseid' => $this->course->id];
        $tabs = [[
            'name' => get_string('allliveclasses', 'local_bbbattendance'),
            'url' => (new moodle_url('/local/bbbattendance/report.php', $base))->out(false),
            'active' => $this->bbbid === 0,
        ]];
        foreach ($this->activities as $id => $name) {
            $tabs[] = [
                'name' => format_string($name),
                'url' => (new moodle_url('/local/bbbattendance/report.php', $base + ['bbbid' => $id]))->out(false),
                'active' => $this->bbbid === (int) $id,
            ];
        }

        $students = [];
        $completed = 0;
        $atrisk = 0;
        $overallsum = 0.0;
        foreach ($this->peruser as $row) {
            $tone = format::tone($row->overall, $this->config->completionthreshold);
            $completed += $row->completed ? 1 : 0;
            $atrisk += ($row->sessions > 0 && $tone === 'danger') ? 1 : 0;
            $overallsum += $row->overall;
            $students[] = [
                'fullname' => fullname($row->user),
                'profileurl' => (new moodle_url('/user/view.php', ['id' => $row->user->id, 'course' => $this->course->id]))
                    ->out(false),
                'initials' => \core_text::strtoupper(\core_text::substr($row->user->firstname, 0, 1) .
                    \core_text::substr($row->user->lastname, 0, 1)),
                'attended' => $row->attended,
                'sessions' => $row->sessions,
                'joinedsessions' => $row->joinedsessions,
                'time' => format::duration($row->seconds),
                'overall' => format::percent($row->overall),
                'overallwidth' => round($row->overall, 1),
                'tone' => $tone,
                'completed' => $row->completed,
                'atrisk' => $row->sessions > 0 && $tone === 'danger',
            ];
        }
        $tracked = count($this->peruser);

        $sessions = [];
        $labels = [];
        $rates = [];
        $avgtimes = [];
        foreach ($this->persession as $id => $stat) {
            $s = $stat->session;
            $name = format_string($s->bbbname);
            $label = userdate($s->sessionstart, get_string('strftimedateshortmonthabbr', 'langconfig'));
            if (!$this->bbbid) {
                $label .= ' · ' . (\core_text::strlen($name) > 14 ? \core_text::substr($name, 0, 13) . '…' : $name);
            }
            $labels[] = $label;
            $rates[] = $stat->rate;
            $avgtimes[] = $stat->avgpercent;
            $sessions[] = [
                'url' => (new moodle_url('/local/bbbattendance/session.php', ['id' => $id]))->out(false),
                'activity' => format_string($s->bbbname),
                'start' => format::datetime((int) $s->sessionstart),
                'duration' => format::duration((int) ($s->sessionend - $s->sessionstart)),
                'endsource' => get_string('endsource_' . $s->endsource, 'local_bbbattendance'),
                'endestimated' => $s->endsource !== 'marker',
                'present' => $stat->present,
                'tracked' => $stat->tracked,
                'rate' => format::percent($stat->rate),
                'ratewidth' => $stat->rate,
                'tone' => format::tone($stat->rate, $this->config->threshold),
            ];
        }

        $chart = '';
        if ($labels) {
            $chart = $output->render($this->build_chart($labels, $rates, $avgtimes));
        }

        $avg = $tracked ? $overallsum / $tracked : 0.0;
        $exporturl = new moodle_url('/local/bbbattendance/report.php', $base + ['bbbid' => $this->bbbid,
            'download' => 'csv']);
        return [
            'tabs' => $tabs,
            'hastabs' => count($tabs) > 1,
            'cards' => [
                ['label' => get_string('card_sessions', 'local_bbbattendance'), 'value' => count($this->persession),
                    'sub' => $this->bbbid ? get_string('card_sessions_sub_one', 'local_bbbattendance')
                        : get_string('card_sessions_sub', 'local_bbbattendance', count($this->activities)), 'icon' => 'fa-video'],
                ['label' => get_string('card_average', 'local_bbbattendance'), 'value' => format::percent($avg),
                    'sub' => get_string('grademethod_' . $this->config->grademethod, 'local_bbbattendance'),
                    'tone' => format::tone($avg, $this->config->completionthreshold), 'icon' => 'fa-chart-column'],
                ['label' => get_string('card_completed', 'local_bbbattendance'), 'value' => "$completed / $tracked",
                    'sub' => get_string('card_completed_sub', 'local_bbbattendance', $this->config->completionthreshold),
                    'tone' => 'success', 'icon' => 'fa-circle-check'],
                ['label' => get_string('card_atrisk', 'local_bbbattendance'), 'value' => $atrisk,
                    'sub' => get_string('card_atrisk_sub', 'local_bbbattendance', $this->config->completionthreshold / 2),
                    'tone' => $atrisk ? 'danger' : 'success', 'icon' => 'fa-triangle-exclamation'],
            ],
            'threshold' => $this->config->threshold,
            'charthint' => get_string('chart_hint', 'local_bbbattendance', $this->config->threshold),
            'completionthreshold' => $this->config->completionthreshold,
            'chart' => $chart,
            'haschart' => $chart !== '',
            'students' => $students,
            'hasstudents' => !empty($students),
            'sessions' => $sessions,
            'hassessions' => !empty($sessions),
            'exporturl' => $exporturl->out(false),
            'canmanage' => $this->canmanage,
            'settingsurl' => (new moodle_url('/local/bbbattendance/coursesettings.php', $base))->out(false),
            'recomputeurl' => (new moodle_url('/local/bbbattendance/report.php', $base + ['bbbid' => $this->bbbid]))
                ->out(false),
            'sesskey' => sesskey(),
            'bbbid' => $this->bbbid,
            'courseid' => $this->course->id,
        ];
    }

    /**
     * Attendance-rate chart: bars = % of students present, line = average % of the session attended.
     *
     * @param array $labels
     * @param array $rates
     * @param array $avgtimes
     * @return \core\chart_bar
     */
    private function build_chart(array $labels, array $rates, array $avgtimes): \core\chart_bar {
        $chart = new \core\chart_bar();
        $present = new \core\chart_series(
            get_string('chart_presentrate', 'local_bbbattendance', $this->config->threshold),
            $rates
        );
        $present->set_color('#0f6cbf');
        $avg = new \core\chart_series(get_string('chart_avgtime', 'local_bbbattendance'), $avgtimes);
        $avg->set_type(\core\chart_series::TYPE_LINE);
        $avg->set_color('#f0ad4e');
        $chart->add_series($present);
        $chart->add_series($avg);
        $chart->set_labels($labels);
        $yaxis = $chart->get_yaxis(0, true);
        $yaxis->set_min(0);
        $yaxis->set_stepsize(20);
        $yaxis->set_label(get_string('percentofstudents', 'local_bbbattendance'));
        $chart->set_legend_options(['position' => 'bottom']);
        return $chart;
    }
}

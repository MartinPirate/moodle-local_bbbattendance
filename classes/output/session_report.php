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
 * One live session: who was there, for how long.
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class session_report implements \renderable, \templatable {
    /** @var int[] Upper bounds of the histogram buckets, in percent of the session. */
    private const BUCKETS = [0, 25, 50, 70, 90, 100];

    /**
     * Constructor.
     *
     * @param \stdClass $session session record (with bbbname)
     * @param course_config $config
     * @param array $rows attendance_summary::session_rows()
     */
    public function __construct(
        /** @var \stdClass session record (with bbbname) */
        private readonly \stdClass $session,
        /** @var course_config Config. */
        private readonly course_config $config,
        /** @var array attendance_summary::session_rows() */
        private readonly array $rows,
    ) {
    }

    /**
     * Template context.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $duration = (int) ($this->session->sessionend - $this->session->sessionstart);
        $students = [];
        $present = 0;
        $joined = 0;
        $sumpercent = 0.0;
        $histogram = array_fill(0, count(self::BUCKETS), 0);
        foreach ($this->rows as $row) {
            $att = $row->att;
            $percent = $att ? (float) $att->percent : 0.0;
            $ispresent = $att && (int) $att->present === 1;
            $present += $ispresent ? 1 : 0;
            $joined += $att ? 1 : 0;
            $sumpercent += $percent;
            $histogram[$this->bucket($att ? $percent : null)]++;
            $students[] = [
                'fullname' => fullname($row->user),
                'initials' => \core_text::strtoupper(\core_text::substr($row->user->firstname, 0, 1) .
                    \core_text::substr($row->user->lastname, 0, 1)),
                'joined' => (bool) $att,
                'joins' => $att ? (int) $att->joincount : 0,
                'multijoin' => $att && (int) $att->joincount > 1,
                'firstjoin' => $att ? format::time((int) $att->firstjoin) : '-',
                'lastleave' => $att && $att->lastleave ? format::time((int) $att->lastleave) : null,
                'minutes' => $att ? format::duration((int) $att->seconds) : '-',
                'percent' => format::percent($percent),
                'percentwidth' => round($percent, 1),
                'tone' => format::tone($percent, $this->config->threshold),
                'present' => $ispresent,
            ];
        }
        $tracked = count($this->rows);

        return [
            'activity' => format_string($this->session->bbbname),
            'start' => format::datetime((int) $this->session->sessionstart),
            'end' => format::time((int) $this->session->sessionend),
            'duration' => format::duration($duration),
            'endsource' => get_string('endsource_' . $this->session->endsource, 'local_bbbattendance'),
            'endestimated' => $this->session->endsource !== 'marker',
            'threshold' => $this->config->threshold,
            'cards' => [
                ['label' => get_string('card_present', 'local_bbbattendance'), 'value' => "$present / $tracked",
                    'sub' => get_string('card_present_sub', 'local_bbbattendance', $this->config->threshold),
                    'tone' => 'success', 'icon' => 'fa-circle-check'],
                ['label' => get_string('card_joined', 'local_bbbattendance'), 'value' => "$joined / $tracked",
                    'sub' => get_string('card_joined_sub', 'local_bbbattendance', $tracked - $joined), 'icon' => 'fa-video'],
                ['label' => get_string('card_avgtime', 'local_bbbattendance'),
                    'value' => format::percent($tracked ? $sumpercent / $tracked : 0),
                    'sub' => get_string('card_duration_sub', 'local_bbbattendance', format::duration($duration)),
                    'icon' => 'fa-chart-column'],
            ],
            'chart' => $tracked ? $output->render($this->build_chart($histogram)) : '',
            'students' => $students,
            'hasstudents' => !empty($students),
            'backurl' => (new moodle_url('/local/bbbattendance/report.php', ['courseid' => $this->session->courseid,
                'bbbid' => $this->session->bbbid]))->out(false),
            'exporturl' => (new moodle_url('/local/bbbattendance/session.php', ['id' => $this->session->id,
                'download' => 'csv']))->out(false),
        ];
    }

    /**
     * Histogram bucket index; null (never joined) goes to the first bucket.
     *
     * @param float|null $percent
     * @return int
     */
    private function bucket(?float $percent): int {
        if ($percent === null || $percent <= 0) {
            return 0;
        }
        foreach (self::BUCKETS as $index => $upper) {
            if ($index > 0 && $percent < $upper) {
                return $index;
            }
        }
        return count(self::BUCKETS) - 1;
    }

    /**
     * Distribution of students by share of the session attended.
     *
     * @param array $histogram counts per bucket
     * @return \core\chart_bar
     */
    private function build_chart(array $histogram): \core\chart_bar {
        $labels = [get_string('bucket_absent', 'local_bbbattendance')];
        for ($i = 1; $i < count(self::BUCKETS) - 1; $i++) {
            $labels[] = self::BUCKETS[$i - 1] . '–' . self::BUCKETS[$i] . ' %';
        }
        $labels[] = self::BUCKETS[count(self::BUCKETS) - 2] . '–100 %';
        $colors = [];
        foreach (array_keys($histogram) as $i) {
            $lower = $i === 0 ? -1 : self::BUCKETS[$i - 1];
            $colors[] = $lower >= $this->config->threshold ? '#357a32' : ($i === 0 ? '#ca3120' : '#f0ad4e');
        }
        $chart = new \core\chart_bar();
        $chart->set_horizontal(true);
        $series = new \core\chart_series(get_string('students'), array_values($histogram));
        $series->set_colors($colors);
        $chart->add_series($series);
        $chart->set_labels($labels);
        $xaxis = $chart->get_xaxis(0, true);
        $xaxis->set_min(0);
        $xaxis->set_stepsize(1);
        $xaxis->set_label(get_string('students'));
        $chart->set_legend_options(['display' => false]);
        return $chart;
    }
}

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


namespace local_bbbattendance\event;

/**
 * A student's overall live-class attendance reached the course's completion threshold.
 *
 * Other plugins (badges, certificates, notifications) can observe this as the
 * completion-style signal.
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class attendance_threshold_met extends \core\event\base {
    /**
     * Init.
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event_threshold_met', 'local_bbbattendance');
    }

    /**
     * Description.
     *
     * @return string
     */
    public function get_description() {
        $overall = format_float((float) ($this->other['overall'] ?? 0), 1);
        return "The user with id '{$this->relateduserid}' reached {$overall}% live-class attendance in the course " .
            "with id '{$this->courseid}'.";
    }

    /**
     * Link to the course attendance report.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/local/bbbattendance/report.php', ['courseid' => $this->courseid]);
    }

    /**
     * Validate.
     */
    protected function validate_data() {
        parent::validate_data();
        if (empty($this->relateduserid)) {
            throw new \coding_exception('The \'relateduserid\' must be set.');
        }
        if ($this->contextlevel !== CONTEXT_COURSE) {
            throw new \coding_exception('Context level must be CONTEXT_COURSE.');
        }
    }

    /**
     * Other mapping for backup/restore.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}

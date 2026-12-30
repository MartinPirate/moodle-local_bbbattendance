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

namespace local_bbbattendance\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');
require_once($CFG->libdir . '/completionlib.php');

use local_bbbattendance\local\course_config;

/**
 * Per-course attendance rules.
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_settings extends \moodleform {
    /**
     * Form definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $courseid = (int) $this->_customdata['courseid'];

        $percent = [];
        foreach (range(5, 100, 5) as $value) {
            $percent[$value] = $value . ' %';
        }

        $mform->addElement('header', 'rules', get_string('settings_rules', 'local_bbbattendance'));
        $mform->setExpanded('rules');
        $mform->addElement('select', 'threshold', get_string('threshold', 'local_bbbattendance'), $percent);
        $mform->addHelpButton('threshold', 'threshold', 'local_bbbattendance');
        $mform->addElement(
            'select',
            'grademethod',
            get_string('grademethod', 'local_bbbattendance'),
            course_config::method_options()
        );
        $mform->addHelpButton('grademethod', 'grademethod', 'local_bbbattendance');

        $mform->addElement('header', 'outputs', get_string('settings_outputs', 'local_bbbattendance'));
        $mform->setExpanded('outputs');
        $mform->addElement(
            'advcheckbox',
            'pushgrades',
            get_string('pushgrades', 'local_bbbattendance'),
            get_string('pushgrades_label', 'local_bbbattendance')
        );
        $mform->addHelpButton('pushgrades', 'pushgrades', 'local_bbbattendance');
        $mform->addElement(
            'select',
            'completionthreshold',
            get_string('completionthreshold', 'local_bbbattendance'),
            $percent
        );
        $mform->addHelpButton('completionthreshold', 'completionthreshold', 'local_bbbattendance');
        $mform->addElement(
            'select',
            'linkedcmid',
            get_string('linkedcm', 'local_bbbattendance'),
            self::linkable_activities($courseid)
        );
        $mform->addHelpButton('linkedcmid', 'linkedcm', 'local_bbbattendance');

        $mform->addElement('hidden', 'courseid', $courseid);
        $mform->setType('courseid', PARAM_INT);

        $this->add_action_buttons(true, get_string('saveandrecompute', 'local_bbbattendance'));
    }

    /**
     * Validation: the linked activity must be one we offered.
     *
     * @param array $data
     * @param array $files
     * @return array errors
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $options = self::linkable_activities((int) $data['courseid']);
        if (!array_key_exists((int) ($data['linkedcmid'] ?? 0), $options)) {
            $errors['linkedcmid'] = get_string('linkedcm_invalid', 'local_bbbattendance');
        }
        foreach (['threshold', 'completionthreshold'] as $field) {
            $value = (int) ($data[$field] ?? 0);
            if ($value < 1 || $value > 100) {
                $errors[$field] = get_string('percentrange', 'local_bbbattendance');
            }
        }
        return $errors;
    }

    /**
     * Activities that can carry the signal: visible course modules with manual completion.
     *
     * @param int $courseid
     * @return array cmid => name (0 = none)
     */
    public static function linkable_activities(int $courseid): array {
        $options = [0 => get_string('linkedcm_none', 'local_bbbattendance')];
        foreach (get_fast_modinfo($courseid)->get_cms() as $cm) {
            if ((int) $cm->completion === COMPLETION_TRACKING_MANUAL && !$cm->deletioninprogress) {
                $options[$cm->id] = $cm->get_formatted_name() . ' (' . get_string('modulename', $cm->modname) . ')';
            }
        }
        return $options;
    }
}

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
 * Site-wide defaults for local_bbbattendance.
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_bbbattendance', new lang_string('pluginname', 'local_bbbattendance'));
    $ADMIN->add('localplugins', $settings);

    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_heading(
            'local_bbbattendance/rules',
            new lang_string('settings_rules', 'local_bbbattendance'),
            new lang_string('settings_rules_desc', 'local_bbbattendance')
        ));

        $percent = [];
        foreach (range(5, 100, 5) as $value) {
            $percent[$value] = $value . ' %';
        }
        $settings->add(new admin_setting_configselect(
            'local_bbbattendance/threshold',
            new lang_string('threshold', 'local_bbbattendance'),
            new lang_string('threshold_help', 'local_bbbattendance'),
            70,
            $percent
        ));
        $settings->add(new admin_setting_configselect(
            'local_bbbattendance/completionthreshold',
            new lang_string('completionthreshold', 'local_bbbattendance'),
            new lang_string('completionthreshold_help', 'local_bbbattendance'),
            70,
            $percent
        ));
        $settings->add(new admin_setting_configselect(
            'local_bbbattendance/grademethod',
            new lang_string('grademethod', 'local_bbbattendance'),
            new lang_string('grademethod_help', 'local_bbbattendance'),
            'sessions',
            [
                'sessions' => new lang_string('grademethod_sessions', 'local_bbbattendance'),
                'minutes' => new lang_string('grademethod_minutes', 'local_bbbattendance'),
            ]
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_bbbattendance/pushgrades',
            new lang_string('pushgrades', 'local_bbbattendance'),
            new lang_string('pushgrades_help', 'local_bbbattendance'),
            1
        ));

        $settings->add(new admin_setting_heading(
            'local_bbbattendance/detection',
            new lang_string('settings_detection', 'local_bbbattendance'),
            new lang_string('settings_detection_desc', 'local_bbbattendance')
        ));
        $settings->add(new admin_setting_configtext(
            'local_bbbattendance/sessiongap',
            new lang_string('sessiongap', 'local_bbbattendance'),
            new lang_string('sessiongap_desc', 'local_bbbattendance'),
            60,
            PARAM_INT,
            5
        ));
        $settings->add(new admin_setting_configtext(
            'local_bbbattendance/defaultduration',
            new lang_string('defaultduration', 'local_bbbattendance'),
            new lang_string('defaultduration_desc', 'local_bbbattendance'),
            60,
            PARAM_INT,
            5
        ));
    }
}

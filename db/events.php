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
 * Event observers for local_bbbattendance.
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    [
        'eventname' => '\mod_bigbluebuttonbn\event\meeting_joined',
        'callback' => '\local_bbbattendance\observer::meeting_joined',
    ],
    [
        'eventname' => '\mod_bigbluebuttonbn\event\meeting_left',
        'callback' => '\local_bbbattendance\observer::meeting_left',
    ],
    [
        'eventname' => '\mod_bigbluebuttonbn\event\meeting_ended',
        'callback' => '\local_bbbattendance\observer::meeting_ended',
    ],
    [
        'eventname' => '\core\event\course_module_deleted',
        'callback' => '\local_bbbattendance\observer::course_module_deleted',
    ],
    [
        'eventname' => '\core\event\course_deleted',
        'callback' => '\local_bbbattendance\observer::course_deleted',
    ],
];

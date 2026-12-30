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
 * Attendance rules for one course: site defaults overlaid with the course's own settings.
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_config {
    /** @var string Overall attendance = sessions marked present / sessions held. */
    public const METHOD_SESSIONS = 'sessions';
    /** @var string Overall attendance = minutes present / minutes held. */
    public const METHOD_MINUTES = 'minutes';

    /** @var string Table holding per-course overrides. */
    private const TABLE = 'local_bbbattendance_course';

    /**
     * Constructor.
     *
     * @param int $courseid
     * @param int $threshold percent of a session a student must attend to be "present" (1-100)
     * @param int $completionthreshold overall attendance percent that triggers the completion signal (1-100)
     * @param string $grademethod one of the METHOD_ constants
     * @param bool $pushgrades whether to keep a gradebook item in sync
     * @param int $linkedcmid course module (manual completion) to mark complete, 0 for none
     */
    public function __construct(
        /** @var int Courseid. */
        public readonly int $courseid,
        /** @var int percent of a session a student must attend to be "present" (1-100) */
        public readonly int $threshold,
        /** @var int overall attendance percent that triggers the completion signal (1-100) */
        public readonly int $completionthreshold,
        /** @var string one of the METHOD_ constants */
        public readonly string $grademethod,
        /** @var bool whether to keep a gradebook item in sync */
        public readonly bool $pushgrades,
        /** @var int course module (manual completion) to mark complete, 0 for none */
        public readonly int $linkedcmid,
    ) {
    }

    /**
     * Load the effective configuration for a course.
     *
     * @param int $courseid
     * @return self
     */
    public static function for_course(int $courseid): self {
        global $DB;
        $row = $DB->get_record(self::TABLE, ['courseid' => $courseid]);
        $defaults = self::site_defaults();
        if (!$row) {
            return new self(
                $courseid,
                $defaults['threshold'],
                $defaults['completionthreshold'],
                $defaults['grademethod'],
                $defaults['pushgrades'],
                0
            );
        }
        return new self(
            $courseid,
            self::clamp_percent((int) $row->threshold),
            self::clamp_percent((int) $row->completionthreshold),
            self::valid_method($row->grademethod),
            (bool) $row->pushgrades,
            (int) ($row->linkedcmid ?? 0),
        );
    }

    /**
     * Persist a course's settings (upsert on the unique courseid).
     *
     * @param int $courseid
     * @param \stdClass $data form data with threshold, completionthreshold, grademethod, pushgrades, linkedcmid
     * @return self the saved configuration
     */
    public static function save(int $courseid, \stdClass $data): self {
        global $DB;
        $record = (object) [
            'courseid' => $courseid,
            'threshold' => self::clamp_percent((int) $data->threshold),
            'completionthreshold' => self::clamp_percent((int) $data->completionthreshold),
            'grademethod' => self::valid_method((string) $data->grademethod),
            'pushgrades' => empty($data->pushgrades) ? 0 : 1,
            'linkedcmid' => empty($data->linkedcmid) ? null : (int) $data->linkedcmid,
            'timemodified' => time(),
        ];
        $transaction = $DB->start_delegated_transaction();
        $existing = $DB->get_record(self::TABLE, ['courseid' => $courseid], 'id', IGNORE_MISSING);
        if ($existing) {
            $record->id = $existing->id;
            $DB->update_record(self::TABLE, $record);
        } else {
            $DB->insert_record(self::TABLE, $record);
        }
        $transaction->allow_commit();
        return self::for_course($courseid);
    }

    /**
     * Site defaults from admin settings.
     *
     * @return array
     */
    public static function site_defaults(): array {
        $config = get_config('local_bbbattendance');
        return [
            'threshold' => self::clamp_percent((int) ($config->threshold ?? 70)),
            'completionthreshold' => self::clamp_percent((int) ($config->completionthreshold ?? 70)),
            'grademethod' => self::valid_method((string) ($config->grademethod ?? self::METHOD_SESSIONS)),
            'pushgrades' => (bool) ($config->pushgrades ?? 1),
        ];
    }

    /**
     * Seconds of silence that split two sessions of the same activity.
     *
     * @return int
     */
    public static function session_gap(): int {
        $minutes = (int) (get_config('local_bbbattendance', 'sessiongap') ?: 60);
        return min(24 * 60, max(5, $minutes)) * MINSECS;
    }

    /**
     * Seconds a session is assumed to last when no leave was logged at all.
     *
     * @return int
     */
    public static function default_duration(): int {
        $minutes = (int) (get_config('local_bbbattendance', 'defaultduration') ?: 60);
        return min(12 * 60, max(5, $minutes)) * MINSECS;
    }

    /**
     * Grade method options for forms.
     *
     * @return array
     */
    public static function method_options(): array {
        return [
            self::METHOD_SESSIONS => get_string('grademethod_sessions', 'local_bbbattendance'),
            self::METHOD_MINUTES => get_string('grademethod_minutes', 'local_bbbattendance'),
        ];
    }

    /**
     * Bound a percentage to 1..100.
     *
     * @param int $value
     * @return int
     */
    private static function clamp_percent(int $value): int {
        return min(100, max(1, $value));
    }

    /**
     * Fall back to the sessions method for unknown values.
     *
     * @param string $method
     * @return string
     */
    private static function valid_method(string $method): string {
        return in_array($method, [self::METHOD_SESSIONS, self::METHOD_MINUTES], true) ? $method : self::METHOD_SESSIONS;
    }
}

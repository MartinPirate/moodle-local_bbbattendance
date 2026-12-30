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
 * Turns a flat stream of join / leave / meeting-end events for one BigBlueButton
 * activity into sessions, each with the time every user was present.
 *
 * Pure logic: it gets plain arrays in and returns plain arrays out, so every rule
 * (gap splitting, missing leaves, duplicate tabs) is unit tested without a database.
 *
 * Rules:
 *  - A session starts at the first join. A join more than $gap seconds after the
 *    last activity of the running session starts a new session.
 *  - A meeting-end event closes the running session at that moment.
 *  - Without a meeting-end event the session ends at its last activity, or, when
 *    nobody's leave was logged at all, at start + $defaultduration.
 *  - Each join opens its own interval; each leave closes the oldest open interval
 *    of that user (FIFO), so two tabs give overlapping intervals that are merged.
 *  - A join with no leave counts until the session end.
 *
 * @package    local_bbbattendance
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class session_detector {
    /** @var string Event type: a user joined. */
    public const JOIN = 'join';
    /** @var string Event type: a user left. */
    public const LEAVE = 'leave';
    /** @var string Event type: the meeting was ended. */
    public const END = 'end';

    /** @var string Session end came from a meeting-ended event. */
    public const ENDSOURCE_MARKER = 'marker';
    /** @var string Session end inferred from the last logged activity. */
    public const ENDSOURCE_ACTIVITY = 'activity';
    /** @var string Session end assumed from the default duration (no leaves logged). */
    public const ENDSOURCE_DEFAULT = 'default';

    /** @var array<string,int> Sort order for events sharing a timestamp. */
    private const TYPEORDER = [self::JOIN => 0, self::LEAVE => 1, self::END => 2];

    /**
     * Constructor.
     *
     * @param int $gap seconds of silence that split two sessions
     * @param int $defaultduration seconds assumed when no leave was logged in a session
     */
    public function __construct(
        /** @var int seconds of silence that split two sessions */
        private readonly int $gap,
        /** @var int seconds assumed when no leave was logged in a session */
        private readonly int $defaultduration,
    ) {
        if ($gap <= 0 || $defaultduration <= 0) {
            throw new \coding_exception('Session gap and default duration must be positive');
        }
    }

    /**
     * Detect sessions.
     *
     * @param array $events list of ['userid' => int, 'type' => join|leave|end, 'time' => int]
     * @return array list of sessions: ['start', 'end', 'endsource', 'users' => [userid => [
     *               'intervals' => [[s, e], ...], 'seconds' => int, 'joins' => int,
     *               'firstjoin' => int, 'lastleave' => int|null]]]
     */
    public function detect(array $events): array {
        usort($events, static fn(array $a, array $b): int =>
            [$a['time'], self::TYPEORDER[$a['type']] ?? 9] <=> [$b['time'], self::TYPEORDER[$b['type']] ?? 9]);

        $sessions = [];
        $current = null;
        foreach ($events as $event) {
            $time = (int) $event['time'];
            $userid = (int) ($event['userid'] ?? 0);
            switch ($event['type']) {
                case self::END:
                    if ($current !== null) {
                        $current['endmark'] = $time;
                        $sessions[] = $this->close($current);
                        $current = null;
                    }
                    break;

                case self::JOIN:
                    if ($current !== null && $time - $current['last'] > $this->gap) {
                        $sessions[] = $this->close($current);
                        $current = null;
                    }
                    if ($current === null) {
                        $current = ['start' => $time, 'last' => $time, 'events' => [], 'open' => [], 'hasleave' => false,
                            'endmark' => null];
                    }
                    $current['events'][] = [$userid, self::JOIN, $time];
                    $current['open'][$userid] = ($current['open'][$userid] ?? 0) + 1;
                    $current['last'] = max($current['last'], $time);
                    break;

                case self::LEAVE:
                    if ($current === null) {
                        break; // Orphan leave with no session: nothing to close.
                    }
                    $useropen = ($current['open'][$userid] ?? 0) > 0;
                    if (!$useropen && $time - $current['last'] > $this->gap) {
                        break; // Orphan leave long after the session went quiet.
                    }
                    if ($useropen) {
                        $current['open'][$userid]--;
                    }
                    $current['events'][] = [$userid, self::LEAVE, $time];
                    $current['hasleave'] = true;
                    $current['last'] = max($current['last'], $time);
                    break;

                default:
                    throw new \coding_exception('Unknown attendance event type: ' . $event['type']);
            }
        }
        if ($current !== null) {
            $sessions[] = $this->close($current);
        }
        return $sessions;
    }

    /**
     * Finalise a session: decide its end and build each user's merged intervals.
     *
     * @param array $session working state
     * @return array finished session
     */
    private function close(array $session): array {
        $start = $session['start'];
        if ($session['endmark'] !== null) {
            $end = $session['endmark'];
            $endsource = self::ENDSOURCE_MARKER;
        } else if ($session['hasleave']) {
            $end = $session['last'];
            $endsource = self::ENDSOURCE_ACTIVITY;
        } else {
            $end = $start + $this->defaultduration;
            $endsource = self::ENDSOURCE_DEFAULT;
        }
        $end = max($end, $start);

        $queues = [];
        $users = [];
        foreach ($session['events'] as [$userid, $type, $time]) {
            $users[$userid] ??= ['intervals' => [], 'joins' => 0, 'firstjoin' => null, 'lastleave' => null];
            if ($type === self::JOIN) {
                $queues[$userid][] = $time;
                $users[$userid]['joins']++;
                $users[$userid]['firstjoin'] ??= $time;
            } else if (!empty($queues[$userid])) {
                $opened = array_shift($queues[$userid]);
                $users[$userid]['intervals'][] = [$opened, $time];
                $users[$userid]['lastleave'] = $time;
            }
        }
        foreach ($queues as $userid => $opens) {
            foreach ($opens as $opened) {
                // Missing leave: the user is counted as present until the meeting ended.
                $users[$userid]['intervals'][] = [$opened, $end];
            }
        }
        foreach ($users as $userid => $user) {
            $intervals = interval_math::merge(interval_math::clip($user['intervals'], $start, $end));
            $users[$userid]['intervals'] = $intervals;
            $users[$userid]['seconds'] = interval_math::covered_seconds($intervals);
        }
        ksort($users);

        return ['start' => $start, 'end' => $end, 'endsource' => $endsource, 'users' => $users];
    }
}

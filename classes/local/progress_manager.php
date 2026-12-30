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

namespace mod_privatevideo\local;

use completion_info;
use stdClass;

/**
 * Stores watch progress and keeps activity completion in sync.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class progress_manager {
    /** @var float Upper bound for a reported duration (24h). */
    const MAX_DURATION = 86400.0;

    /** @var float Credit allowed on the very first beacon, in seconds. */
    const FIRST_BEACON_ALLOWANCE = 60.0;

    /** @var float Fastest playback rate we credit (HTML5 players allow 2x). */
    const MAX_RATE = 2.0;

    /** @var float Slack added to the wall-clock allowance, in seconds. */
    const SLACK = 15.0;

    /**
     * Fetch a user's progress row, or null.
     *
     * @param int $privatevideoid
     * @param int $userid
     * @return stdClass|null
     */
    public static function get(int $privatevideoid, int $userid): ?stdClass {
        global $DB;
        return $DB->get_record('privatevideo_progress', ['privatevideoid' => $privatevideoid, 'userid' => $userid]) ?: null;
    }

    /**
     * Record newly watched segments for a user.
     *
     * Credit per beacon is capped by elapsed wall-clock time since the previous beacon,
     * so a forged request cannot mark a whole video as watched in one call.
     *
     * @param stdClass $privatevideo Activity instance record.
     * @param \cm_info|stdClass $cm Course module.
     * @param int $userid
     * @param array $rawsegments Untrusted [start, end] pairs.
     * @param float $duration Untrusted duration reported by the player.
     * @param float $position Current playback position.
     * @param int|null $now Current time (injectable for tests).
     * @return stdClass The stored progress row.
     */
    public static function record(
        stdClass $privatevideo,
        $cm,
        int $userid,
        array $rawsegments,
        float $duration,
        float $position,
        ?int $now = null
    ): stdClass {
        global $DB;
        $now = $now ?? time();

        $transaction = $DB->start_delegated_transaction();
        $existing = self::get($privatevideo->id, $userid);

        // Duration: trust the first sane value, then only allow it to grow (metadata can load late).
        $duration = max(0.0, min(self::MAX_DURATION, $duration));
        if ($existing && (float) $existing->duration > 0) {
            $duration = max((float) $existing->duration, $duration);
        }

        $old = $existing ? (json_decode((string) $existing->segments, true) ?: []) : [];
        $new = segments::sanitise($rawsegments, $duration);

        $allowance = $existing
            ? max(0, $now - (int) $existing->timemodified) * self::MAX_RATE + self::SLACK
            : self::FIRST_BEACON_ALLOWANCE;
        $new = segments::cap($new, $allowance);

        $merged = segments::merge(array_merge($old, $new));
        $watched = segments::total($merged);
        $percent = segments::percent($watched, $duration);

        $record = $existing ?: (object) [
            'privatevideoid' => $privatevideo->id,
            'userid' => $userid,
            'timecreated' => $now,
        ];
        $record->duration = round($duration, 2);
        $record->segments = json_encode($merged);
        $record->watchedseconds = round($watched, 2);
        // Never decrease: a shorter late-reported duration must not take progress away.
        $record->percent = max($existing ? (int) $existing->percent : 0, $percent);
        $record->lastposition = round(max(0.0, min($position, $duration ?: $position)), 2);
        $record->timemodified = $now;

        if ($existing) {
            $DB->update_record('privatevideo_progress', $record);
        } else {
            $record->id = $DB->insert_record('privatevideo_progress', $record);
        }
        $transaction->allow_commit();

        self::update_completion($privatevideo, $cm, $userid, (int) $record->percent);
        return $record;
    }

    /**
     * Tell the completion API to re-evaluate once the threshold is reached.
     *
     * @param stdClass $privatevideo
     * @param \cm_info|stdClass $cm
     * @param int $userid
     * @param int $percent
     */
    public static function update_completion(stdClass $privatevideo, $cm, int $userid, int $percent): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        if (empty($privatevideo->completionminpercent) || $percent < (int) $privatevideo->completionminpercent) {
            return;
        }
        $course = get_course($cm->course);
        $completion = new completion_info($course);
        if ($completion->is_enabled($cm) == COMPLETION_TRACKING_AUTOMATIC) {
            $completion->update_state($cm, COMPLETION_COMPLETE, $userid);
        }
    }

    /**
     * Report rows: every user who can view the activity, with their progress.
     *
     * @param stdClass $privatevideo
     * @param \context_module $context
     * @param int $groupid 0 for all groups.
     * @return array of stdClass with user fields + percent, watchedseconds, timemodified.
     */
    public static function report_rows(stdClass $privatevideo, \context_module $context, int $groupid = 0): array {
        global $DB;
        $userfields = \core_user\fields::for_name()->with_userpic()->including('email')
            ->get_sql('u', false, '', '', false)->selects;
        [$esql, $params] = get_enrolled_sql($context, 'mod/privatevideo:view', $groupid, true);
        $params['pvid'] = $privatevideo->id;
        $sql = "SELECT $userfields, p.percent, p.watchedseconds, p.duration, p.timemodified AS lastwatched
                  FROM {user} u
                  JOIN ($esql) je ON je.id = u.id
             LEFT JOIN {privatevideo_progress} p ON p.userid = u.id AND p.privatevideoid = :pvid
                 WHERE u.deleted = 0
              ORDER BY u.lastname, u.firstname, u.id";
        $rows = $DB->get_records_sql($sql, $params);
        // Hide people who manage the report (teachers) from the learner list.
        return array_filter($rows, fn($r) => !has_capability('mod/privatevideo:viewreport', $context, $r->id));
    }
}

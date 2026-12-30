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

namespace mod_privatevideo\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_privatevideo\local\access;
use mod_privatevideo\local\progress_manager;

/**
 * Beacon endpoint: store watched segments for the current user.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class record_progress extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'segments' => new external_multiple_structure(
                new external_single_structure([
                    'start' => new external_value(PARAM_FLOAT, 'Segment start, seconds'),
                    'end' => new external_value(PARAM_FLOAT, 'Segment end, seconds'),
                ]),
                'Watched segments since the last beacon',
                VALUE_DEFAULT,
                []
            ),
            'duration' => new external_value(PARAM_FLOAT, 'Video duration, seconds'),
            'position' => new external_value(PARAM_FLOAT, 'Current playback position, seconds', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Record progress.
     *
     * @param int $cmid
     * @param array $segments
     * @param float $duration
     * @param float $position
     * @return array
     */
    public static function execute(int $cmid, array $segments, float $duration, float $position = 0): array {
        global $DB, $USER;
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid, 'segments' => $segments, 'duration' => $duration, 'position' => $position,
        ]);
        [$course, $cm] = get_course_and_cm_from_cmid($params['cmid'], 'privatevideo');
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/privatevideo:view', $context);
        if (access::check_user($cm, (int) $USER->id) !== access::OK) {
            throw new \moodle_exception('nopermissions', 'error', '', get_string('privatevideo:view', 'privatevideo'));
        }
        if (!is_finite($params['duration']) || !is_finite($params['position'])) {
            throw new \invalid_parameter_exception('Non-finite duration or position');
        }

        $privatevideo = $DB->get_record('privatevideo', ['id' => $cm->instance], '*', MUST_EXIST);
        $record = progress_manager::record(
            $privatevideo,
            $cm,
            (int) $USER->id,
            $params['segments'],
            $params['duration'],
            $params['position']
        );

        $completed = $privatevideo->completionminpercent > 0 && $record->percent >= $privatevideo->completionminpercent;
        return [
            'percent' => (int) $record->percent,
            'watchedseconds' => (float) $record->watchedseconds,
            'completed' => $completed,
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'percent' => new external_value(PARAM_INT, 'Percent watched, 0-100'),
            'watchedseconds' => new external_value(PARAM_FLOAT, 'Unique seconds watched'),
            'completed' => new external_value(PARAM_BOOL, 'Whether the watch threshold is met'),
        ]);
    }
}

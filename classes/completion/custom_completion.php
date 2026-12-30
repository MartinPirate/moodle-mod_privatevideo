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

declare(strict_types=1);

namespace mod_privatevideo\completion;

use core_completion\activity_custom_completion;

/**
 * Custom completion rule: the learner watched at least N percent of the video.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class custom_completion extends activity_custom_completion {
    /**
     * Completion state for a rule.
     *
     * @param string $rule
     * @return int COMPLETION_COMPLETE or COMPLETION_INCOMPLETE.
     */
    public function get_state(string $rule): int {
        global $DB;
        $this->validate_rule($rule);
        $min = (int) $DB->get_field('privatevideo', 'completionminpercent', ['id' => $this->cm->instance], MUST_EXIST);
        $percent = (int) $DB->get_field(
            'privatevideo_progress',
            'percent',
            ['privatevideoid' => $this->cm->instance, 'userid' => $this->userid]
        );
        return ($min > 0 && $percent >= $min) ? COMPLETION_COMPLETE : COMPLETION_INCOMPLETE;
    }

    /**
     * Rules defined by this module.
     *
     * @return array
     */
    public static function get_defined_custom_rules(): array {
        return ['completionminpercent'];
    }

    /**
     * Human descriptions of the active rules.
     *
     * @return array
     */
    public function get_custom_rule_descriptions(): array {
        $percent = $this->cm->customdata['customcompletionrules']['completionminpercent'] ?? 0;
        return ['completionminpercent' => get_string('completiondetail:minpercent', 'privatevideo', $percent)];
    }

    /**
     * Display order of rules.
     *
     * @return array
     */
    public function get_sort_order(): array {
        return ['completionview', 'completionminpercent'];
    }
}

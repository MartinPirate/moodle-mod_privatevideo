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

namespace mod_privatevideo\event;

/**
 * A teacher viewed the watch report.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_viewed extends \core\event\base {
    /**
     * Init.
     */
    protected function init() {
        $this->data['objecttable'] = 'privatevideo';
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventreportviewed', 'privatevideo');
    }

    /**
     * Description.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '{$this->userid}' viewed the watch report for the private video " .
            "with course module id '{$this->contextinstanceid}'.";
    }

    /**
     * URL of the report.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/mod/privatevideo/report.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * Backup/restore mapping.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'privatevideo', 'restore' => 'privatevideo'];
    }
}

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
 * Restore structure for mod_privatevideo.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restores the instance, its video file and (with user data) progress rows.
 */
class restore_privatevideo_activity_structure_step extends restore_activity_structure_step {
    /**
     * Paths.
     *
     * @return array
     */
    protected function define_structure() {
        $paths = [new restore_path_element('privatevideo', '/activity/privatevideo')];
        if ($this->get_setting_value('userinfo')) {
            $paths[] = new restore_path_element('privatevideo_progress', '/activity/privatevideo/progresses/progress');
        }
        return $this->prepare_activity_structure($paths);
    }

    /**
     * Restore the instance.
     *
     * @param array $data
     */
    protected function process_privatevideo($data) {
        global $DB;
        $data = (object) $data;
        $data->course = $this->get_courseid();
        $newid = $DB->insert_record('privatevideo', $data);
        $this->apply_activity_instance($newid);
    }

    /**
     * Restore one progress row.
     *
     * @param array $data
     */
    protected function process_privatevideo_progress($data) {
        global $DB;
        $data = (object) $data;
        $oldid = $data->id;
        $data->privatevideoid = $this->get_new_parentid('privatevideo');
        $data->userid = $this->get_mappingid('user', $data->userid);
        if (!$data->userid) {
            return;
        }
        $newid = $DB->insert_record('privatevideo_progress', $data);
        $this->set_mapping('privatevideo_progress', $oldid, $newid);
    }

    /**
     * Restore files.
     */
    protected function after_execute() {
        $this->add_related_files('mod_privatevideo', 'intro', null);
        $this->add_related_files('mod_privatevideo', 'video', null);
    }
}

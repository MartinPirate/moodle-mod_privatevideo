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
 * Backup structure for mod_privatevideo.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Defines the backup structure: instance, video file and (with user data) progress.
 */
class backup_privatevideo_activity_structure_step extends backup_activity_structure_step {
    /**
     * Structure.
     *
     * @return backup_nested_element
     */
    protected function define_structure() {
        $userinfo = $this->get_setting_value('userinfo');

        $privatevideo = new backup_nested_element('privatevideo', ['id'], [
            'name', 'intro', 'introformat', 'sourcetype', 'externalurl',
            'completionminpercent', 'timecreated', 'timemodified',
        ]);
        $progresses = new backup_nested_element('progresses');
        $progress = new backup_nested_element('progress', ['id'], [
            'userid', 'duration', 'segments', 'watchedseconds', 'percent',
            'lastposition', 'timecreated', 'timemodified',
        ]);

        $privatevideo->add_child($progresses);
        $progresses->add_child($progress);

        $privatevideo->set_source_table('privatevideo', ['id' => backup::VAR_ACTIVITYID]);
        if ($userinfo) {
            $progress->set_source_table('privatevideo_progress', ['privatevideoid' => backup::VAR_PARENTID]);
        }

        $progress->annotate_ids('user', 'userid');
        $privatevideo->annotate_files('mod_privatevideo', 'intro', null);
        $privatevideo->annotate_files('mod_privatevideo', 'video', null);

        return $this->prepare_activity_structure($privatevideo);
    }
}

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
 * Data generator for mod_privatevideo.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Generator: creates instances, optionally with an uploaded video file.
 */
class mod_privatevideo_generator extends testing_module_generator {
    /**
     * Create an instance.
     *
     * @param array|stdClass|null $record Pass 'videocontent' to attach a file.
     * @param array|null $options
     * @return stdClass
     */
    public function create_instance($record = null, ?array $options = null) {
        $record = (object) (array) $record;
        $record->sourcetype = $record->sourcetype ?? 'upload';
        $record->completionminpercent = $record->completionminpercent ?? 0;
        $content = $record->videocontent ?? null;
        unset($record->videocontent);
        $instance = parent::create_instance($record, (array) $options);

        if ($content !== null) {
            $context = context_module::instance($instance->cmid);
            get_file_storage()->create_file_from_string([
                'contextid' => $context->id,
                'component' => 'mod_privatevideo',
                'filearea' => 'video',
                'itemid' => 0,
                'filepath' => '/',
                'filename' => 'lecture.mp4',
                'mimetype' => 'video/mp4',
            ], $content);
        }
        return $instance;
    }
}

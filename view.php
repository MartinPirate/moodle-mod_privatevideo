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
 * Learner view: protected player plus own progress.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use mod_privatevideo\local\access;
use mod_privatevideo\local\progress_manager;

$id = required_param('id', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'privatevideo');
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/privatevideo:view', $context);

$privatevideo = $DB->get_record('privatevideo', ['id' => $cm->instance], '*', MUST_EXIST);
privatevideo_view($privatevideo, $course, $cm, $context);

$PAGE->set_url('/mod/privatevideo/view.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($privatevideo->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
$PAGE->add_body_class('limitedwidth');

$mimetype = null;
if ($privatevideo->sourcetype === 'external') {
    $hasvideo = !empty($privatevideo->externalurl);
} else {
    $files = get_file_storage()->get_area_files($context->id, 'mod_privatevideo', 'video', 0, 'id', false);
    $file = reset($files);
    $hasvideo = (bool) $file;
    $mimetype = $file ? $file->get_mimetype() : null;
}
$hasvideo = $hasvideo && access::check_user($cm, (int) $USER->id) === access::OK;

$progress = progress_manager::get($privatevideo->id, (int) $USER->id);
$player = new \mod_privatevideo\output\player($privatevideo, $cm, (int) $USER->id, $progress, $mimetype, $hasvideo);

if ($hasvideo) {
    $interval = max(5, min(60, (int) (get_config('mod_privatevideo', 'beaconinterval') ?: 10)));
    $PAGE->requires->js_call_amd('mod_privatevideo/player', 'init', [
        (int) $cm->id,
        $interval,
        $progress ? (float) $progress->lastposition : 0,
    ]);
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_privatevideo/player', $player->export_for_template($OUTPUT));
echo $OUTPUT->footer();

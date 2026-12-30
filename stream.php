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
 * Streaming endpoint: the only way video bytes leave the server.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Video elements issue many parallel Range requests; skip the HTML-oriented bits of setup.
define('NO_DEBUG_DISPLAY', true);

require(__DIR__ . '/../../config.php');

use mod_privatevideo\local\access;
use mod_privatevideo\local\streamer;

$id = optional_param('id', 0, PARAM_INT);
$tokenvalue = optional_param('token', '', PARAM_RAW_TRIMMED);
if (!$id || !preg_match('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/', $tokenvalue) || strlen($tokenvalue) > 512) {
    http_response_code(400);
    die();
}

// Plain status codes instead of HTML error pages: the client is a <video> element, not a person.
try {
    [$course, $cm] = get_course_and_cm_from_cmid($id, 'privatevideo');
    require_login($course, false, $cm, false, true);
} catch (\dml_missing_record_exception $e) {
    http_response_code(404);
    die();
} catch (\moodle_exception $e) {
    // Not logged in, session expired, not allowed into the course, or module unavailable.
    debugging('mod_privatevideo: stream login refused: ' . $e->errorcode, DEBUG_DEVELOPER);
    http_response_code(403);
    die();
}

$result = access::check_stream($cm, (int) $USER->id, $tokenvalue);
if ($result !== access::OK) {
    debugging("mod_privatevideo: stream refused for user {$USER->id} cm {$cm->id}: {$result}", DEBUG_DEVELOPER);
    http_response_code($result === 'expired' ? 410 : 403);
    die();
}

// Release the session lock: a seeking player opens several requests at once.
\core\session\manager::write_close();

$privatevideo = $DB->get_record('privatevideo', ['id' => $cm->instance], '*', MUST_EXIST);
$range = $_SERVER['HTTP_RANGE'] ?? null;

if ($privatevideo->sourcetype === 'external') {
    streamer::send_external((string) $privatevideo->externalurl, $range);
    die();
}

$context = context_module::instance($cm->id);
$fs = get_file_storage();
$files = $fs->get_area_files($context->id, 'mod_privatevideo', 'video', 0, 'sortorder DESC, id ASC', false, 0, 0, 1);
$file = reset($files);
if (!$file) {
    http_response_code(404);
    die();
}
streamer::send_stored_file($file, $range);

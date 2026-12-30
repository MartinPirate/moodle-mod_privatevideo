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
 * Teacher report: watch progress for every learner.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use mod_privatevideo\local\progress_manager;

$id = required_param('id', PARAM_INT);
$download = optional_param('download', '', PARAM_ALPHA);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'privatevideo');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/privatevideo:viewreport', $context);

$privatevideo = $DB->get_record('privatevideo', ['id' => $cm->instance], '*', MUST_EXIST);
$url = new moodle_url('/mod/privatevideo/report.php', ['id' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_title(format_string($privatevideo->name) . ': ' . get_string('watchreport', 'privatevideo'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_secondary_active_tab('privatevideo_report');
$PAGE->activityheader->set_attrs(['description' => '', 'hidecompletion' => true]);

$groupid = groups_get_activity_group($cm, true) ?: 0;
$rows = progress_manager::report_rows($privatevideo, $context, (int) $groupid);

\mod_privatevideo\event\report_viewed::create([
    'objectid' => $privatevideo->id,
    'context' => $context,
])->trigger();

if ($download === 'csv') {
    $columns = [
        'fullname' => get_string('fullname'),
        'email' => get_string('email'),
        'percent' => get_string('watched', 'privatevideo') . ' (%)',
        'watchedseconds' => get_string('uniquetime', 'privatevideo') . ' (s)',
        'lastwatched' => get_string('lastwatched', 'privatevideo'),
    ];
    $data = array_map(fn($r) => [
        'fullname' => fullname($r),
        'email' => $r->email ?? '',
        'percent' => (int) ($r->percent ?? 0),
        'watchedseconds' => (float) ($r->watchedseconds ?? 0),
        'lastwatched' => $r->lastwatched ? userdate($r->lastwatched) : '',
    ], array_values($rows));
    \core\dataformat::download_data(
        clean_filename(format_string($privatevideo->name) . '-watch-report'),
        'csv',
        $columns,
        $data
    );
    die();
}

$report = new \mod_privatevideo\output\watch_report(
    $privatevideo,
    $cm,
    $rows,
    new moodle_url($url, ['download' => 'csv'])
);

echo $OUTPUT->header();
groups_print_activity_menu($cm, $url);
echo $OUTPUT->render_from_template('mod_privatevideo/report', $report->export_for_template($OUTPUT));
echo $OUTPUT->footer();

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
 * Library callbacks for mod_privatevideo.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Declare supported features.
 *
 * @param string $feature FEATURE_xx constant.
 * @return mixed True/false/null or a value for the feature.
 */
function privatevideo_supports($feature) {
    switch ($feature) {
        case FEATURE_MOD_INTRO:
        case FEATURE_SHOW_DESCRIPTION:
        case FEATURE_COMPLETION_TRACKS_VIEWS:
        case FEATURE_COMPLETION_HAS_RULES:
        case FEATURE_BACKUP_MOODLE2:
        case FEATURE_GROUPS:
        case FEATURE_GROUPINGS:
            return true;
        case FEATURE_GRADE_HAS_GRADE:
            return false;
        case FEATURE_MOD_PURPOSE:
            return MOD_PURPOSE_CONTENT;
        default:
            return null;
    }
}

/**
 * Normalise form data shared by add and update.
 *
 * @param stdClass $data
 * @return stdClass
 */
function privatevideo_prepare_instance_data(stdClass $data): stdClass {
    $data->sourcetype = ($data->sourcetype ?? 'upload') === 'external' ? 'external' : 'upload';
    $data->externalurl = $data->sourcetype === 'external' ? trim((string) ($data->externalurl ?? '')) : '';
    $data->completionminpercent = max(0, min(100, (int) ($data->completionminpercent ?? 0)));
    $data->timemodified = time();
    return $data;
}

/**
 * Save the uploaded video from the form draft area into the protected file area.
 *
 * @param stdClass $data Form data with coursemodule and videofile draft id.
 */
function privatevideo_save_video_file(stdClass $data): void {
    $context = context_module::instance($data->coursemodule);
    if ($data->sourcetype === 'upload' && !empty($data->videofile)) {
        file_save_draft_area_files(
            $data->videofile,
            $context->id,
            'mod_privatevideo',
            'video',
            0,
            privatevideo_video_filemanager_options()
        );
    } else if ($data->sourcetype === 'external') {
        get_file_storage()->delete_area_files($context->id, 'mod_privatevideo', 'video');
    }
}

/**
 * File manager options for the video upload.
 *
 * @return array
 */
function privatevideo_video_filemanager_options(): array {
    return [
        'subdirs' => 0,
        'maxfiles' => 1,
        'accepted_types' => ['.mp4', '.m4v', '.webm', '.ogv'],
        'return_types' => FILE_INTERNAL,
    ];
}

/**
 * Create a new instance.
 *
 * @param stdClass $data Form data.
 * @param mod_privatevideo_mod_form|null $mform
 * @return int New instance id.
 */
function privatevideo_add_instance($data, $mform = null) {
    global $DB;
    $data = privatevideo_prepare_instance_data($data);
    $data->timecreated = $data->timemodified;
    $data->id = $DB->insert_record('privatevideo', $data);
    // The course module (and so its context) exists before add_instance is called.
    privatevideo_save_video_file($data);

    $completiontimeexpected = !empty($data->completionexpected) ? $data->completionexpected : null;
    \core_completion\api::update_completion_date_event(
        $data->coursemodule,
        'privatevideo',
        $data->id,
        $completiontimeexpected
    );
    return $data->id;
}

/**
 * Update an instance.
 *
 * @param stdClass $data Form data.
 * @param mod_privatevideo_mod_form|null $mform
 * @return bool
 */
function privatevideo_update_instance($data, $mform = null) {
    global $DB;
    $data = privatevideo_prepare_instance_data($data);
    $data->id = $data->instance;
    $DB->update_record('privatevideo', $data);
    privatevideo_save_video_file($data);

    $completiontimeexpected = !empty($data->completionexpected) ? $data->completionexpected : null;
    \core_completion\api::update_completion_date_event(
        $data->coursemodule,
        'privatevideo',
        $data->id,
        $completiontimeexpected
    );
    return true;
}

/**
 * Delete an instance and all its progress.
 *
 * @param int $id Instance id.
 * @return bool
 */
function privatevideo_delete_instance($id) {
    global $DB;
    if (!$privatevideo = $DB->get_record('privatevideo', ['id' => $id])) {
        return false;
    }
    $cm = get_coursemodule_from_instance('privatevideo', $id);
    if ($cm) {
        \core_completion\api::update_completion_date_event($cm->id, 'privatevideo', $id, null);
    }
    $transaction = $DB->start_delegated_transaction();
    $DB->delete_records('privatevideo_progress', ['privatevideoid' => $id]);
    $DB->delete_records('privatevideo', ['id' => $id]);
    $transaction->allow_commit();
    return true;
}

/**
 * Add completion rule data to the cached course module info.
 *
 * @param stdClass $coursemodule
 * @return cached_cm_info|false
 */
function privatevideo_get_coursemodule_info($coursemodule) {
    global $DB;
    $fields = 'id, name, intro, introformat, completionminpercent';
    if (!$privatevideo = $DB->get_record('privatevideo', ['id' => $coursemodule->instance], $fields)) {
        return false;
    }
    $info = new cached_cm_info();
    $info->name = $privatevideo->name;
    if ($coursemodule->showdescription) {
        $info->content = format_module_intro('privatevideo', $privatevideo, $coursemodule->id, false);
    }
    if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC) {
        $info->customdata['customcompletionrules']['completionminpercent'] = (int) $privatevideo->completionminpercent;
    }
    return $info;
}

/**
 * Video files are never served through pluginfile.php: only stream.php may send them.
 *
 * Intro files are handled by core before this callback is reached.
 *
 * @param stdClass $course
 * @param stdClass $cm
 * @param context $context
 * @param string $filearea
 * @param array $args
 * @param bool $forcedownload
 * @param array $options
 * @return bool false
 */
function privatevideo_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    return false;
}

/**
 * Mark the activity viewed and trigger the viewed event.
 *
 * @param stdClass $privatevideo
 * @param stdClass $course
 * @param cm_info|stdClass $cm
 * @param context_module $context
 */
function privatevideo_view($privatevideo, $course, $cm, $context) {
    global $CFG;
    require_once($CFG->libdir . '/completionlib.php');
    $event = \mod_privatevideo\event\course_module_viewed::create([
        'objectid' => $privatevideo->id,
        'context' => $context,
    ]);
    $event->add_record_snapshot('course', $course);
    $event->add_record_snapshot('privatevideo', $privatevideo);
    $event->trigger();

    $completion = new completion_info($course);
    $completion->set_module_viewed($cm);
}

/**
 * Add the watch report to the activity's secondary navigation.
 *
 * @param settings_navigation $settings
 * @param navigation_node $node
 */
function privatevideo_extend_settings_navigation(settings_navigation $settings, navigation_node $node) {
    $cm = $settings->get_page()->cm;
    if (!$cm || !has_capability('mod/privatevideo:viewreport', $cm->context)) {
        return;
    }
    $url = new moodle_url('/mod/privatevideo/report.php', ['id' => $cm->id]);
    $node->add(
        get_string('watchreport', 'privatevideo'),
        $url,
        navigation_node::TYPE_SETTING,
        null,
        'privatevideo_report',
        new pix_icon('i/report', '')
    );
}

/**
 * Course reset form elements.
 *
 * @param MoodleQuickForm $mform
 */
function privatevideo_reset_course_form_definition(&$mform) {
    $mform->addElement('header', 'privatevideoheader', get_string('modulenameplural', 'privatevideo'));
    $mform->addElement('advcheckbox', 'reset_privatevideo_progress', get_string('resetprogress', 'privatevideo'));
}

/**
 * Course reset defaults.
 *
 * @param stdClass $course
 * @return array
 */
function privatevideo_reset_course_form_defaults($course) {
    return ['reset_privatevideo_progress' => 1];
}

/**
 * Remove watch progress on course reset.
 *
 * @param stdClass $data
 * @return array Status lines.
 */
function privatevideo_reset_userdata($data) {
    global $DB;
    $status = [];
    if (!empty($data->reset_privatevideo_progress)) {
        $sql = "privatevideoid IN (SELECT id FROM {privatevideo} WHERE course = :courseid)";
        $DB->delete_records_select('privatevideo_progress', $sql, ['courseid' => $data->courseid]);
        $status[] = [
            'component' => get_string('modulenameplural', 'privatevideo'),
            'item' => get_string('resetprogress', 'privatevideo'),
            'error' => false,
        ];
    }
    return $status;
}

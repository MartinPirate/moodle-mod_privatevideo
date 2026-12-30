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
 * Activity settings form.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');
require_once($CFG->dirroot . '/mod/privatevideo/lib.php');

/**
 * Settings form for a private video.
 */
class mod_privatevideo_mod_form extends moodleform_mod {
    /**
     * Form definition.
     */
    public function definition() {
        $mform = $this->_form;

        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->addElement('text', 'name', get_string('name'), ['size' => '64']);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $this->standard_intro_elements();

        $mform->addElement('header', 'videosource', get_string('videosource', 'privatevideo'));
        $mform->setExpanded('videosource');
        $mform->addElement('select', 'sourcetype', get_string('sourcetype', 'privatevideo'), [
            'upload' => get_string('sourcetype_upload', 'privatevideo'),
            'external' => get_string('sourcetype_external', 'privatevideo'),
        ]);
        $mform->addHelpButton('sourcetype', 'sourcetype', 'privatevideo');

        $options = privatevideo_video_filemanager_options();
        $options['maxbytes'] = $this->course->maxbytes ?? 0;
        $mform->addElement('filemanager', 'videofile', get_string('videofile', 'privatevideo'), null, $options);
        $mform->hideIf('videofile', 'sourcetype', 'eq', 'external');

        $mform->addElement('text', 'externalurl', get_string('externalurl', 'privatevideo'), ['size' => '64']);
        $mform->setType('externalurl', PARAM_URL);
        $mform->addHelpButton('externalurl', 'externalurl', 'privatevideo');
        $mform->hideIf('externalurl', 'sourcetype', 'eq', 'upload');

        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    /**
     * Load the existing video into a draft area and tick the completion checkbox.
     *
     * @param array $defaultvalues
     */
    public function data_preprocessing(&$defaultvalues) {
        parent::data_preprocessing($defaultvalues);
        $draftitemid = file_get_submitted_draft_itemid('videofile');
        $contextid = $this->context ? $this->context->id : null;
        file_prepare_draft_area(
            $draftitemid,
            $contextid,
            'mod_privatevideo',
            'video',
            0,
            privatevideo_video_filemanager_options()
        );
        $defaultvalues['videofile'] = $draftitemid;

        $suffix = $this->get_suffix();
        $percentel = 'completionminpercent' . $suffix;
        $defaultvalues['completionminpercentenabled' . $suffix] = !empty($defaultvalues[$percentel]) ? 1 : 0;
        if (empty($defaultvalues[$percentel])) {
            $defaultvalues[$percentel] = 80;
        }
    }

    /**
     * Custom completion rule: watched at least N percent.
     *
     * @return array Element names.
     */
    public function add_completion_rules() {
        $mform = $this->_form;
        $suffix = $this->get_suffix();
        $enabledel = 'completionminpercentenabled' . $suffix;
        $percentel = 'completionminpercent' . $suffix;
        $groupel = 'completionminpercentgroup' . $suffix;

        $group = [];
        $group[] = $mform->createElement('checkbox', $enabledel, '', get_string('completionminpercent', 'privatevideo'));
        $group[] = $mform->createElement('text', $percentel, '', ['size' => 3]);
        $group[] = $mform->createElement('static', 'completionminpercentunit' . $suffix, '', '%');
        $mform->setType($percentel, PARAM_INT);
        $mform->addGroup($group, $groupel, '', ' ', false);
        $mform->hideIf($percentel, $enabledel, 'notchecked');
        $mform->addHelpButton($groupel, 'completionminpercent', 'privatevideo');
        return [$groupel];
    }

    /**
     * Whether the custom rule is switched on.
     *
     * @param array $data
     * @return bool
     */
    public function completion_rule_enabled($data) {
        $suffix = $this->get_suffix();
        return !empty($data['completionminpercentenabled' . $suffix]) && !empty($data['completionminpercent' . $suffix]);
    }

    /**
     * Zero the threshold when the rule is not ticked.
     *
     * @param stdClass $data
     */
    public function data_postprocessing($data) {
        parent::data_postprocessing($data);
        if (!empty($data->completionunlocked)) {
            $suffix = $this->get_suffix();
            $completion = $data->{'completion' . $suffix} ?? 0;
            $auto = $completion == COMPLETION_TRACKING_AUTOMATIC;
            if (empty($data->{'completionminpercentenabled' . $suffix}) || !$auto) {
                $data->{'completionminpercent' . $suffix} = 0;
            }
        }
    }

    /**
     * Validate the source and threshold.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        global $USER;
        $errors = parent::validation($data, $files);

        if (($data['sourcetype'] ?? 'upload') === 'external') {
            $url = trim($data['externalurl'] ?? '');
            if (!preg_match('#^https?://#i', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
                $errors['externalurl'] = get_string('errorexternalurl', 'privatevideo');
            }
        } else {
            $usercontext = context_user::instance($USER->id);
            $draftfiles = get_file_storage()->get_area_files(
                $usercontext->id,
                'user',
                'draft',
                $data['videofile'] ?? 0,
                'id',
                false
            );
            if (!$draftfiles) {
                $errors['videofile'] = get_string('errornovideo', 'privatevideo');
            }
        }

        $suffix = $this->get_suffix();
        if (!empty($data['completionminpercentenabled' . $suffix])) {
            $percent = (int) ($data['completionminpercent' . $suffix] ?? 0);
            if ($percent < 1 || $percent > 100) {
                $errors['completionminpercentgroup' . $suffix] = get_string('errorpercent', 'privatevideo');
            }
        }
        return $errors;
    }
}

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

namespace mod_privatevideo\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\helper;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * GDPR provider: the plugin stores per-user watch progress.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe stored personal data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('privatevideo_progress', [
            'userid' => 'privacy:metadata:privatevideo_progress:userid',
            'segments' => 'privacy:metadata:privatevideo_progress:segments',
            'watchedseconds' => 'privacy:metadata:privatevideo_progress:watchedseconds',
            'percent' => 'privacy:metadata:privatevideo_progress:percent',
            'lastposition' => 'privacy:metadata:privatevideo_progress:lastposition',
            'timemodified' => 'privacy:metadata:privatevideo_progress:timemodified',
        ], 'privacy:metadata:privatevideo_progress');
        return $collection;
    }

    /**
     * Contexts holding data for a user.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextlevel
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {privatevideo_progress} p ON p.privatevideoid = cm.instance
                 WHERE p.userid = :userid";
        $contextlist = new contextlist();
        $contextlist->add_from_sql($sql, [
            'contextlevel' => CONTEXT_MODULE, 'modname' => 'privatevideo', 'userid' => $userid,
        ]);
        return $contextlist;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if (!$context instanceof \context_module) {
            return;
        }
        $sql = "SELECT p.userid
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {privatevideo_progress} p ON p.privatevideoid = cm.instance
                 WHERE cm.id = :cmid";
        $userlist->add_from_sql('userid', $sql, ['modname' => 'privatevideo', 'cmid' => $context->instanceid]);
    }

    /**
     * Export a user's progress.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $user = $contextlist->get_user();
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_module) {
                continue;
            }
            $instanceid = self::instance_for_context($context);
            if (!$instanceid) {
                continue;
            }
            $row = $DB->get_record('privatevideo_progress', ['privatevideoid' => $instanceid, 'userid' => $user->id]);
            if (!$row) {
                continue;
            }
            $data = helper::get_context_data($context, $user);
            $data->progress = (object) [
                'percent' => (int) $row->percent,
                'watchedseconds' => (float) $row->watchedseconds,
                'duration' => (float) $row->duration,
                'segments' => json_decode((string) $row->segments, true) ?: [],
                'lastposition' => (float) $row->lastposition,
                'timecreated' => transform::datetime($row->timecreated),
                'timemodified' => transform::datetime($row->timemodified),
            ];
            writer::with_context($context)->export_data([], $data);
            helper::export_context_files($context, $user);
        }
    }

    /**
     * Delete everyone's data in a context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if ($instanceid = self::instance_for_context($context)) {
            $DB->delete_records('privatevideo_progress', ['privatevideoid' => $instanceid]);
        }
    }

    /**
     * Delete one user's data in the given contexts.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($instanceid = self::instance_for_context($context)) {
                $DB->delete_records('privatevideo_progress', ['privatevideoid' => $instanceid, 'userid' => $userid]);
            }
        }
    }

    /**
     * Delete data for several users in one context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;
        $instanceid = self::instance_for_context($userlist->get_context());
        $userids = $userlist->get_userids();
        if (!$instanceid || !$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['pvid'] = $instanceid;
        $DB->delete_records_select('privatevideo_progress', "privatevideoid = :pvid AND userid $insql", $params);
    }

    /**
     * Map a module context to a privatevideo instance id.
     *
     * @param \context $context
     * @return int|null
     */
    protected static function instance_for_context(\context $context): ?int {
        if (!$context instanceof \context_module) {
            return null;
        }
        $cm = get_coursemodule_from_id('privatevideo', $context->instanceid);
        return $cm ? (int) $cm->instance : null;
    }
}

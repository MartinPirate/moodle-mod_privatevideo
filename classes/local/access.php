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

namespace mod_privatevideo\local;

use context_module;
use moodle_url;

/**
 * Access rules for streaming a private video.
 *
 * A request may stream only if all hold: the user can see the course module,
 * holds mod/privatevideo:view, is enrolled (or can view the course without
 * enrolment, e.g. a manager), and presents a valid token for this user and module.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class access {
    /** Result: allowed. */
    const OK = 'ok';
    /** Result: module hidden or not available to this user. */
    const NOTVISIBLE = 'notvisible';
    /** Result: missing capability. */
    const NOCAPABILITY = 'nocapability';
    /** Result: not enrolled in the course. */
    const NOTENROLLED = 'notenrolled';

    /**
     * Check whether a user may stream this module, ignoring the token.
     *
     * @param \cm_info $cm
     * @param int $userid
     * @return string self::OK or a reason code.
     */
    public static function check_user(\cm_info $cm, int $userid): string {
        $context = context_module::instance($cm->id);
        $modinfo = get_fast_modinfo($cm->course, $userid);
        $usercm = $modinfo->get_cm($cm->id);
        if (!$usercm->uservisible) {
            return self::NOTVISIBLE;
        }
        if (!has_capability('mod/privatevideo:view', $context, $userid)) {
            return self::NOCAPABILITY;
        }
        $coursecontext = $context->get_course_context();
        if (
            !is_enrolled($coursecontext, $userid, '', true)
                && !has_capability('moodle/course:view', $coursecontext, $userid)
        ) {
            return self::NOTENROLLED;
        }
        return self::OK;
    }

    /**
     * Full check for a stream request: user rules plus token.
     *
     * @param \cm_info $cm
     * @param int $userid
     * @param string $tokenvalue
     * @param int|null $now
     * @return string self::OK, an access reason code, or a token::* failure code.
     */
    public static function check_stream(\cm_info $cm, int $userid, string $tokenvalue, ?int $now = null): string {
        $result = self::check_user($cm, $userid);
        if ($result !== self::OK) {
            return $result;
        }
        $tokenresult = token::verify($tokenvalue, $userid, (int) $cm->id, $now);
        return $tokenresult === token::VALID ? self::OK : $tokenresult;
    }

    /**
     * Build a signed stream URL for a user.
     *
     * @param \cm_info $cm
     * @param int $userid
     * @return moodle_url
     */
    public static function stream_url(\cm_info $cm, int $userid): moodle_url {
        return new moodle_url('/mod/privatevideo/stream.php', [
            'id' => $cm->id,
            'token' => token::create($userid, (int) $cm->id),
        ]);
    }
}

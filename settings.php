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
 * Admin settings for mod_privatevideo.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_configduration(
        'mod_privatevideo/tokenttl',
        get_string('tokenttl', 'privatevideo'),
        get_string('tokenttl_desc', 'privatevideo'),
        \mod_privatevideo\local\token::DEFAULT_TTL,
        60
    ));
    $settings->add(new admin_setting_configtext(
        'mod_privatevideo/beaconinterval',
        get_string('beaconinterval', 'privatevideo'),
        get_string('beaconinterval_desc', 'privatevideo'),
        10,
        PARAM_INT,
        4
    ));
}

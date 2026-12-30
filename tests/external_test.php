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

namespace mod_privatevideo;

use core_external\external_api;
use mod_privatevideo\external\get_stream_url;
use mod_privatevideo\external\record_progress;
use mod_privatevideo\local\token;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(record_progress::class)]
#[CoversClass(get_stream_url::class)]
/**
 * Tests for the external functions used by the player.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_privatevideo\external\record_progress
 * @covers \mod_privatevideo\external\get_stream_url
 */
final class external_test extends \advanced_testcase {
    public function test_record_progress_as_student(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->enablecompletion = 1;
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $pv = $this->getDataGenerator()->create_module('privatevideo', [
            'course' => $course->id, 'completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionminpercent' => 40,
        ]);
        $this->setUser($student);

        $result = record_progress::execute($pv->cmid, [['start' => 0, 'end' => 9]], 20, 9);
        $result = external_api::clean_returnvalue(record_progress::execute_returns(), $result);
        $this->assertSame(45, $result['percent']);
        $this->assertTrue($result['completed']);
    }

    public function test_record_progress_refused_for_outsider(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $pv = $this->getDataGenerator()->create_module('privatevideo', ['course' => $course->id]);
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\require_login_exception::class);
        record_progress::execute($pv->cmid, [['start' => 0, 'end' => 9]], 20, 9);
    }

    public function test_get_stream_url_returns_signed_url(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $pv = $this->getDataGenerator()->create_module('privatevideo', ['course' => $course->id]);
        $this->setUser($student);

        $result = external_api::clean_returnvalue(get_stream_url::execute_returns(), get_stream_url::execute($pv->cmid));
        $url = new \moodle_url($result['url']);
        $this->assertSame(token::VALID, token::verify($url->get_param('token'), $student->id, $pv->cmid));
        $this->assertGreaterThan(time(), $result['expires']);
    }
}

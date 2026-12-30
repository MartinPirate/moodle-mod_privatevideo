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

use mod_privatevideo\local\access;
use mod_privatevideo\local\token;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(access::class)]
/**
 * Tests for who may stream.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_privatevideo\local\access
 */
final class access_test extends \advanced_testcase {
    /** @var \stdClass */
    private $course;
    /** @var \stdClass */
    private $pv;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course();
        $this->pv = $this->getDataGenerator()->create_module(
            'privatevideo',
            ['course' => $this->course->id, 'videocontent' => 'fake']
        );
    }

    /**
     * Fresh cm_info.
     *
     * @return \cm_info
     */
    private function cm(): \cm_info {
        return get_fast_modinfo($this->course)->get_cm($this->pv->cmid);
    }

    public function test_enrolled_student_with_valid_token_may_stream(): void {
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $t = token::create($student->id, $this->pv->cmid);
        $this->assertSame(access::OK, access::check_stream($this->cm(), $student->id, $t));
    }

    public function test_unenrolled_user_is_refused_even_with_token(): void {
        $outsider = $this->getDataGenerator()->create_user();
        $t = token::create($outsider->id, $this->pv->cmid);
        $this->assertNotSame(access::OK, access::check_stream($this->cm(), $outsider->id, $t));
    }

    public function test_suspended_enrolment_is_refused(): void {
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user(
            $student->id,
            $this->course->id,
            'student',
            'manual',
            0,
            0,
            ENROL_USER_SUSPENDED
        );
        $this->assertNotSame(access::OK, access::check_user($this->cm(), $student->id));
    }

    public function test_token_of_another_student_is_refused(): void {
        $alice = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $bob = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $alicetoken = token::create($alice->id, $this->pv->cmid);
        $this->assertSame(token::WRONGUSER, access::check_stream($this->cm(), $bob->id, $alicetoken));
    }

    public function test_token_for_another_activity_is_refused(): void {
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $other = $this->getDataGenerator()->create_module('privatevideo', ['course' => $this->course->id]);
        $t = token::create($student->id, $other->cmid);
        $this->assertSame(token::WRONGCM, access::check_stream($this->cm(), $student->id, $t));
    }

    public function test_expired_token_is_refused(): void {
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $t = token::create($student->id, $this->pv->cmid, time() - 3600, 60);
        $this->assertSame(token::EXPIRED, access::check_stream($this->cm(), $student->id, $t));
    }

    public function test_hidden_activity_is_refused(): void {
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        set_coursemodule_visible($this->pv->cmid, 0);
        $this->assertSame(access::NOTVISIBLE, access::check_user($this->cm(), $student->id));
    }

    public function test_capability_prohibited_is_refused(): void {
        global $DB;
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('mod/privatevideo:view', CAP_PROHIBIT, $roleid, \context_module::instance($this->pv->cmid));
        // Core modinfo already hides a module whose :view capability is missing, so either code is a refusal.
        $this->assertContains(access::check_user($this->cm(), $student->id), [access::NOTVISIBLE, access::NOCAPABILITY]);
    }

    public function test_stream_url_carries_a_valid_token(): void {
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $url = access::stream_url($this->cm(), $student->id);
        $this->assertStringContainsString('/mod/privatevideo/stream.php', $url->out(false));
        $this->assertSame(token::VALID, token::verify($url->get_param('token'), $student->id, $this->pv->cmid));
    }

    public function test_pluginfile_never_serves_the_video(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/privatevideo/lib.php');
        $cm = get_coursemodule_from_id('privatevideo', $this->pv->cmid);
        $this->assertFalse(privatevideo_pluginfile(
            $this->course,
            $cm,
            \context_module::instance($cm->id),
            'video',
            [0, 'lecture.mp4'],
            false
        ));
    }
}

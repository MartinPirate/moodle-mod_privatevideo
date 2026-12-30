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
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use mod_privatevideo\local\progress_manager;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the GDPR provider.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_privatevideo\privacy\provider
 */
#[CoversClass(provider::class)]
final class provider_test extends provider_testcase {
    /** @var \stdClass */
    private $pv;
    /** @var \cm_info */
    private $cm;
    /** @var \context_module */
    private $context;
    /** @var \stdClass */
    private $alice;
    /** @var \stdClass */
    private $bob;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->pv = $this->getDataGenerator()->create_module('privatevideo', ['course' => $course->id]);
        $this->cm = get_fast_modinfo($course)->get_cm($this->pv->cmid);
        $this->context = \context_module::instance($this->pv->cmid);
        $this->alice = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->bob = $this->getDataGenerator()->create_and_enrol($course, 'student');
        progress_manager::record($this->pv, $this->cm, $this->alice->id, [['start' => 0, 'end' => 30]], 60, 30, 1000);
        progress_manager::record($this->pv, $this->cm, $this->bob->id, [['start' => 0, 'end' => 6]], 60, 6, 1000);
    }

    public function test_metadata(): void {
        $items = provider::get_metadata(new collection('mod_privatevideo'))->get_collection();
        $this->assertCount(1, $items);
        $this->assertSame('privatevideo_progress', reset($items)->get_name());
    }

    public function test_contexts_and_users(): void {
        $this->assertEquals([$this->context->id], provider::get_contexts_for_userid($this->alice->id)->get_contextids());
        $outsider = $this->getDataGenerator()->create_user();
        $this->assertEmpty(provider::get_contexts_for_userid($outsider->id)->get_contextids());

        $userlist = new userlist($this->context, 'mod_privatevideo');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$this->alice->id, $this->bob->id], $userlist->get_userids());
    }

    public function test_export_user_data(): void {
        $list = new approved_contextlist($this->alice, 'mod_privatevideo', [$this->context->id]);
        provider::export_user_data($list);
        $data = writer::with_context($this->context)->get_data([]);
        $this->assertSame(50, $data->progress->percent);
        $this->assertSame([[0, 30]], $data->progress->segments);
    }

    public function test_delete_for_all_users(): void {
        global $DB;
        provider::delete_data_for_all_users_in_context($this->context);
        $this->assertSame(0, $DB->count_records('privatevideo_progress'));
    }

    public function test_delete_for_one_user(): void {
        global $DB;
        provider::delete_data_for_user(new approved_contextlist($this->alice, 'mod_privatevideo', [$this->context->id]));
        $this->assertFalse($DB->record_exists('privatevideo_progress', ['userid' => $this->alice->id]));
        $this->assertTrue($DB->record_exists('privatevideo_progress', ['userid' => $this->bob->id]));
    }

    public function test_delete_for_users(): void {
        global $DB;
        provider::delete_data_for_users(new approved_userlist($this->context, 'mod_privatevideo', [$this->bob->id]));
        $this->assertTrue($DB->record_exists('privatevideo_progress', ['userid' => $this->alice->id]));
        $this->assertFalse($DB->record_exists('privatevideo_progress', ['userid' => $this->bob->id]));
    }
}

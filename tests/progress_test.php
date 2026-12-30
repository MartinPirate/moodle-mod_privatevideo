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

use mod_privatevideo\completion\custom_completion;
use mod_privatevideo\local\progress_manager;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(progress_manager::class)]
#[CoversClass(custom_completion::class)]
/**
 * Tests for progress recording and the watched-N% completion rule.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_privatevideo\local\progress_manager
 * @covers \mod_privatevideo\completion\custom_completion
 */
final class progress_test extends \advanced_testcase {
    /** @var \stdClass */
    private $course;
    /** @var \stdClass */
    private $student;

    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/completionlib.php');
        $this->resetAfterTest();
        $CFG->enablecompletion = 1;
        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
    }

    /**
     * Create an activity with the custom rule.
     *
     * @param int $minpercent
     * @return array [instance, cm_info]
     */
    private function create_video(int $minpercent = 80): array {
        $pv = $this->getDataGenerator()->create_module('privatevideo', [
            'course' => $this->course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionminpercent' => $minpercent,
            'videocontent' => 'fake',
        ]);
        $cm = get_fast_modinfo($this->course)->get_cm($pv->cmid);
        return [$pv, $cm];
    }

    public function test_first_beacon_creates_row(): void {
        global $DB;
        [$pv, $cm] = $this->create_video();
        $rec = progress_manager::record($pv, $cm, $this->student->id, [['start' => 0, 'end' => 10]], 100, 10, 1000);
        $this->assertSame(10, (int) $rec->percent);
        $this->assertEquals(10.0, (float) $rec->watchedseconds);
        $this->assertEquals(1, $DB->count_records('privatevideo_progress', ['privatevideoid' => $pv->id]));
    }

    public function test_segments_merge_across_beacons_and_rewatch_counts_once(): void {
        [$pv, $cm] = $this->create_video();
        progress_manager::record($pv, $cm, $this->student->id, [['start' => 0, 'end' => 20]], 100, 20, 1000);
        progress_manager::record($pv, $cm, $this->student->id, [['start' => 10, 'end' => 30]], 100, 30, 1010);
        $rec = progress_manager::record($pv, $cm, $this->student->id, [['start' => 0, 'end' => 15]], 100, 15, 1020);
        $this->assertEquals(30.0, (float) $rec->watchedseconds);
        $this->assertSame(30, (int) $rec->percent);
        $this->assertSame([[0, 30]], json_decode($rec->segments, true));
    }

    public function test_credit_is_capped_by_wall_clock(): void {
        [$pv, $cm] = $this->create_video();
        // First beacon claims the whole hour: only FIRST_BEACON_ALLOWANCE is credited.
        $rec = progress_manager::record($pv, $cm, $this->student->id, [['start' => 0, 'end' => 3600]], 3600, 3600, 1000);
        $this->assertEquals(progress_manager::FIRST_BEACON_ALLOWANCE, (float) $rec->watchedseconds);
        // 10 s later: at most 10 * MAX_RATE + SLACK = 35 s more.
        $rec = progress_manager::record($pv, $cm, $this->student->id, [['start' => 60, 'end' => 3600]], 3600, 3600, 1010);
        $this->assertEquals(60 + 10 * progress_manager::MAX_RATE + progress_manager::SLACK, (float) $rec->watchedseconds);
    }

    public function test_percent_never_decreases(): void {
        [$pv, $cm] = $this->create_video();
        progress_manager::record($pv, $cm, $this->student->id, [['start' => 0, 'end' => 50]], 100, 50, 1000);
        // A bogus larger duration would lower the ratio; stored percent must hold.
        $rec = progress_manager::record($pv, $cm, $this->student->id, [], 1000, 50, 1010);
        $this->assertSame(50, (int) $rec->percent);
    }

    public function test_completion_reached_at_threshold(): void {
        [$pv, $cm] = $this->create_video(50);
        $completion = new \completion_info($this->course);

        progress_manager::record($pv, $cm, $this->student->id, [['start' => 0, 'end' => 20]], 60, 20, 1000);
        $this->assertEquals(
            COMPLETION_INCOMPLETE,
            $completion->get_data($cm, false, $this->student->id)->completionstate
        );
        $rule = new custom_completion($cm, (int) $this->student->id);
        $this->assertSame(COMPLETION_INCOMPLETE, $rule->get_state('completionminpercent'));

        progress_manager::record($pv, $cm, $this->student->id, [['start' => 20, 'end' => 35]], 60, 35, 1010);
        $this->assertEquals(
            COMPLETION_COMPLETE,
            $completion->get_data($cm, false, $this->student->id)->completionstate
        );
        $rule = new custom_completion($cm, (int) $this->student->id);
        $this->assertSame(COMPLETION_COMPLETE, $rule->get_state('completionminpercent'));
    }

    public function test_custom_completion_metadata(): void {
        [, $cm] = $this->create_video(75);
        $this->assertSame(['completionminpercent'], custom_completion::get_defined_custom_rules());
        $rule = new custom_completion($cm, (int) $this->student->id);
        $this->assertStringContainsString('75%', $rule->get_custom_rule_descriptions()['completionminpercent']);
    }

    public function test_report_rows_list_learners_only(): void {
        [$pv, $cm] = $this->create_video();
        $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        progress_manager::record($pv, $cm, $this->student->id, [['start' => 0, 'end' => 40]], 100, 40, 1000);

        $rows = progress_manager::report_rows($pv, $cm->context);
        $this->assertCount(2, $rows);
        $this->assertSame(40, (int) $rows[$this->student->id]->percent);
        $this->assertNull($rows[$other->id]->percent);
    }

    public function test_delete_instance_removes_progress(): void {
        global $DB;
        [$pv, $cm] = $this->create_video();
        progress_manager::record($pv, $cm, $this->student->id, [['start' => 0, 'end' => 5]], 100, 5, 1000);
        course_delete_module($cm->id);
        $this->assertFalse($DB->record_exists('privatevideo_progress', ['privatevideoid' => $pv->id]));
    }
}

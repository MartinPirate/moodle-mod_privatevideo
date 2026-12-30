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

use PHPUnit\Framework\Attributes\CoversNothing;

#[CoversNothing]
/**
 * Backup and restore round trip (via activity duplication, which uses both).
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class backup_restore_test extends \advanced_testcase {
    public function test_duplicate_keeps_settings_and_video(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $pv = $this->getDataGenerator()->create_module('privatevideo', [
            'course' => $course->id, 'name' => 'Lecture 1', 'completionminpercent' => 70,
            'videocontent' => 'not-really-an-mp4',
        ]);
        $cm = get_coursemodule_from_id('privatevideo', $pv->cmid);

        $newcm = duplicate_module($course, $cm);

        $copy = $DB->get_record('privatevideo', ['id' => $newcm->instance], '*', MUST_EXIST);
        $this->assertSame('upload', $copy->sourcetype);
        $this->assertEquals(70, $copy->completionminpercent);
        $files = get_file_storage()->get_area_files(
            \context_module::instance($newcm->id)->id,
            'mod_privatevideo',
            'video',
            0,
            'id',
            false
        );
        $this->assertCount(1, $files);
        $this->assertSame('not-really-an-mp4', reset($files)->get_content());
    }
}

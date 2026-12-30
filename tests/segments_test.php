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

use mod_privatevideo\local\segments;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for watched-interval arithmetic.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_privatevideo\local\segments
 */
#[CoversClass(segments::class)]
final class segments_test extends \basic_testcase {
    public function test_merge_overlapping_and_touching(): void {
        $merged = segments::merge([[10, 20], [0, 5], [15, 30], [30.3, 40], [50, 60]]);
        $this->assertSame([[0, 5], [10, 40], [50, 60]], $merged);
        $this->assertEquals(45.0, segments::total($merged));
    }

    public function test_rewatching_does_not_double_count(): void {
        $merged = segments::merge([[0, 10], [0, 10], [2, 8]]);
        $this->assertEquals(10.0, segments::total($merged));
    }

    public function test_sanitise_clamps_and_drops_junk(): void {
        $clean = segments::sanitise([
            ['start' => -5, 'end' => 3],
            ['start' => 8, 'end' => 500],
            ['start' => 'x', 'end' => 4],
            ['start' => 6, 'end' => 6],
            [12, 14],
        ], 20.0);
        $this->assertSame([[0.0, 3.0], [8.0, 20.0], [12.0, 14.0]], $clean);
    }

    public function test_sanitise_limits_segment_count(): void {
        $many = array_fill(0, 500, ['start' => 0, 'end' => 1]);
        $this->assertCount(segments::MAX_PER_REQUEST, segments::sanitise($many, 10.0));
    }

    public function test_cap_trims_to_allowance(): void {
        $this->assertEquals([[0, 10], [20, 25]], segments::cap([[0, 10], [20, 40], [50, 60]], 15));
        $this->assertSame([], segments::cap([[0, 10]], 0));
    }

    public function test_percent(): void {
        $this->assertSame(0, segments::percent(5, 0));
        $this->assertSame(50, segments::percent(10, 20));
        $this->assertSame(49, segments::percent(9.9, 20));
        $this->assertSame(100, segments::percent(19.2, 20), 'Last second counts as watched.');
        $this->assertSame(100, segments::percent(25, 20));
    }
}

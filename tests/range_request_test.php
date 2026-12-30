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

use mod_privatevideo\local\range_request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(range_request::class)]
/**
 * Tests for HTTP Range parsing.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_privatevideo\local\range_request
 */
final class range_request_test extends \basic_testcase {
    /**
     * Cases: header, size, expected.
     *
     * @return array
     */
    public static function range_provider(): array {
        return [
            'no header' => [null, 1000, null],
            'empty header' => ['', 1000, null],
            'open ended (what browsers send first)' => ['bytes=0-', 1000, [0, 999]],
            'explicit range' => ['bytes=100-199', 1000, [100, 199]],
            'end past size is clamped' => ['bytes=900-5000', 1000, [900, 999]],
            'suffix range' => ['bytes=-100', 1000, [900, 999]],
            'suffix larger than file' => ['bytes=-5000', 1000, [0, 999]],
            'start beyond size' => ['bytes=1000-', 1000, false],
            'end before start' => ['bytes=500-100', 1000, false],
            'zero suffix' => ['bytes=-0', 1000, false],
            'multi range served whole' => ['bytes=0-1,5-9', 1000, null],
            'other unit ignored' => ['items=0-5', 1000, null],
            'whitespace tolerated' => [' bytes = 10 - 20 ', 1000, [10, 20]],
            'empty file' => ['bytes=0-', 0, false],
        ];
    }

    /**
     * Parse each case.
     *
     * @param string|null $header
     * @param int $size
     * @param array|null|false $expected
     * @dataProvider range_provider
     */
    #[DataProvider('range_provider')]
    public function test_parse(?string $header, int $size, $expected): void {
        $this->assertSame($expected, range_request::parse($header, $size));
    }
}

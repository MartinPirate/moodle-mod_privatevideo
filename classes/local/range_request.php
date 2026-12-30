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

/**
 * Parser for single-range HTTP Range headers (RFC 9110 section 14).
 *
 * Browsers only ever ask for one range when seeking in a video element, so
 * multi-range requests are answered with the full body rather than multipart.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class range_request {
    /**
     * Parse a Range header against a resource size.
     *
     * @param string|null $header Raw header value, e.g. "bytes=0-1023".
     * @param int $size Total size of the resource in bytes.
     * @return array|null|false [start, end] (inclusive) for a satisfiable range,
     *         null when the whole body should be sent (no/unsupported header),
     *         false when the range is not satisfiable (respond 416).
     */
    public static function parse(?string $header, int $size) {
        if ($header === null || trim($header) === '') {
            return null;
        }
        if (!preg_match('/^\s*bytes\s*=\s*(\d*)\s*-\s*(\d*)\s*$/i', $header, $m)) {
            // Multi-range or other units: ignore and serve the full body.
            return null;
        }
        [, $first, $last] = $m;
        if ($first === '' && $last === '') {
            return null;
        }
        if ($size <= 0) {
            return false;
        }
        if ($first === '') {
            // Suffix range: the last N bytes.
            $length = (int) $last;
            if ($length === 0) {
                return false;
            }
            $start = max(0, $size - $length);
            return [$start, $size - 1];
        }
        $start = (int) $first;
        if ($start >= $size) {
            return false;
        }
        $end = ($last === '') ? $size - 1 : min((int) $last, $size - 1);
        if ($end < $start) {
            return false;
        }
        return [$start, $end];
    }
}

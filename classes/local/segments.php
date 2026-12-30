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
 * Pure interval arithmetic for watched ranges.
 *
 * A "segment" is [start, end] in seconds with start < end. Watched time is the
 * length of the union of segments, so re-watching or seeking back never counts twice.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class segments {
    /** @var int Max segments accepted in one beacon. */
    const MAX_PER_REQUEST = 50;

    /** @var float Gap (seconds) under which neighbouring segments are joined. */
    const JOIN_GAP = 0.5;

    /**
     * Clean untrusted input: numeric pairs, clamped to [0, duration], non-empty.
     *
     * @param array $raw List of [start, end] or ['start' => .., 'end' => ..].
     * @param float $duration Video duration in seconds.
     * @return array
     */
    public static function sanitise(array $raw, float $duration): array {
        $clean = [];
        foreach (array_slice($raw, 0, self::MAX_PER_REQUEST) as $item) {
            $item = (array) $item;
            $start = $item['start'] ?? ($item[0] ?? null);
            $end = $item['end'] ?? ($item[1] ?? null);
            if (!is_numeric($start) || !is_numeric($end)) {
                continue;
            }
            $start = max(0.0, min((float) $start, $duration));
            $end = max(0.0, min((float) $end, $duration));
            if ($end - $start > 0.01) {
                $clean[] = [round($start, 2), round($end, 2)];
            }
        }
        return $clean;
    }

    /**
     * Merge overlapping or touching segments.
     *
     * @param array $segments
     * @return array Sorted, non-overlapping segments.
     */
    public static function merge(array $segments): array {
        if (!$segments) {
            return [];
        }
        usort($segments, fn($a, $b) => $a[0] <=> $b[0]);
        $merged = [array_shift($segments)];
        foreach ($segments as [$start, $end]) {
            $last = &$merged[count($merged) - 1];
            if ($start <= $last[1] + self::JOIN_GAP) {
                $last[1] = max($last[1], $end);
            } else {
                $merged[] = [$start, $end];
            }
            unset($last);
        }
        return $merged;
    }

    /**
     * Total covered length of (already merged) segments.
     *
     * @param array $segments
     * @return float
     */
    public static function total(array $segments): float {
        $sum = 0.0;
        foreach ($segments as [$start, $end]) {
            $sum += $end - $start;
        }
        return $sum;
    }

    /**
     * Trim a list of segments so its summed length does not exceed $allowance.
     *
     * @param array $segments
     * @param float $allowance Seconds.
     * @return array
     */
    public static function cap(array $segments, float $allowance): array {
        $out = [];
        foreach ($segments as [$start, $end]) {
            if ($allowance <= 0) {
                break;
            }
            $len = min($end - $start, $allowance);
            $out[] = [$start, $start + $len];
            $allowance -= $len;
        }
        return $out;
    }

    /**
     * Percentage of the duration covered, 0-100.
     *
     * @param float $watched Seconds watched.
     * @param float $duration Seconds.
     * @return int
     */
    public static function percent(float $watched, float $duration): int {
        if ($duration <= 0) {
            return 0;
        }
        // Treat the last second as watched once everything else is: players often stop short of the end.
        if ($watched >= $duration - 1.0) {
            return 100;
        }
        return (int) max(0, min(100, floor($watched / $duration * 100)));
    }
}

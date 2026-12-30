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

namespace mod_privatevideo\output;

use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * Teacher report: who watched how much.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class watch_report implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param stdClass $privatevideo Instance record.
     * @param \cm_info $cm Course module.
     * @param array $rows Rows from progress_manager::report_rows().
     * @param \moodle_url $downloadurl CSV download link.
     */
    public function __construct(
        /** @var stdClass Instance record. */
        protected stdClass $privatevideo,
        /** @var \cm_info Course module. */
        protected \cm_info $cm,
        /** @var array Report rows. */
        protected array $rows,
        /** @var \moodle_url Download link. */
        protected \moodle_url $downloadurl
    ) {
    }

    /**
     * Template context.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $threshold = (int) $this->privatevideo->completionminpercent;
        $learners = [];
        $started = 0;
        $reached = 0;
        $sum = 0;
        foreach ($this->rows as $row) {
            $percent = (int) ($row->percent ?? 0);
            $sum += $percent;
            $started += $percent > 0 ? 1 : 0;
            $met = $threshold > 0 ? $percent >= $threshold : $percent >= 100;
            $reached += $met ? 1 : 0;
            $learners[] = [
                'picture' => $output->user_picture($row, ['size' => 35, 'courseid' => $this->cm->course]),
                'fullname' => fullname($row),
                'percent' => $percent,
                'watched' => $row->watchedseconds ? format_time((int) round($row->watchedseconds)) : '-',
                'lastwatched' => $row->lastwatched ? userdate($row->lastwatched, get_string('strftimedatetimeshort')) : '-',
                'notstarted' => $percent === 0,
                'inprogress' => $percent > 0 && !$met,
                'met' => $met,
                'barclass' => $met ? 'bg-success' : ($percent > 0 ? 'bg-primary' : 'bg-secondary'),
            ];
        }
        $count = count($this->rows);
        return [
            'learners' => $learners,
            'haslearners' => $count > 0,
            'total' => $count,
            'started' => $started,
            'reached' => $reached,
            'average' => $count ? (int) round($sum / $count) : 0,
            'threshold' => $threshold,
            'hasthreshold' => $threshold > 0,
            'downloadurl' => $this->downloadurl->out(false),
        ];
    }
}

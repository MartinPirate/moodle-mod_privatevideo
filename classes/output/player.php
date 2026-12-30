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

use mod_privatevideo\local\access;
use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * The learner-facing player card.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class player implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param stdClass $privatevideo Instance record.
     * @param \cm_info $cm Course module.
     * @param int $userid Viewer.
     * @param stdClass|null $progress Viewer's progress row.
     * @param string|null $mimetype Mime type of the uploaded file, if any.
     * @param bool $hasvideo Whether a source is configured.
     */
    public function __construct(
        /** @var stdClass Instance record. */
        protected stdClass $privatevideo,
        /** @var \cm_info Course module. */
        protected \cm_info $cm,
        /** @var int Viewer id. */
        protected int $userid,
        /** @var stdClass|null Progress row. */
        protected ?stdClass $progress,
        /** @var string|null Mime type. */
        protected ?string $mimetype,
        /** @var bool Has a source. */
        protected bool $hasvideo
    ) {
    }

    /**
     * Template context.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $percent = $this->progress ? (int) $this->progress->percent : 0;
        $threshold = (int) $this->privatevideo->completionminpercent;
        $context = $this->cm->context;
        $canreport = has_capability('mod/privatevideo:viewreport', $context, $this->userid);
        return [
            'cmid' => $this->cm->id,
            'hasvideo' => $this->hasvideo,
            'streamurl' => $this->hasvideo ? access::stream_url($this->cm, $this->userid)->out(false) : '',
            'mimetype' => $this->mimetype ?: 'video/mp4',
            'percent' => $percent,
            'watched' => $this->progress ? format_time((int) round($this->progress->watchedseconds)) : '',
            'started' => $percent > 0,
            'hasthreshold' => $threshold > 0,
            'threshold' => $threshold,
            'thresholdmet' => $threshold > 0 && $percent >= $threshold,
            'canviewreport' => $canreport,
            'reporturl' => (new \moodle_url('/mod/privatevideo/report.php', ['id' => $this->cm->id]))->out(false),
        ];
    }
}

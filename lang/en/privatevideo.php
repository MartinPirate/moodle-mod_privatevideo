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

/**
 * English strings for mod_privatevideo.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['averagewatched'] = 'Average watched';
$string['beaconinterval'] = 'Progress beacon interval (seconds)';
$string['beaconinterval_desc'] = 'How often the player reports watched segments while a video plays (5-60 seconds).';
$string['completeat'] = 'Complete at {$a}%';
$string['completiondetail:minpercent'] = 'Watch at least {$a}% of the video';
$string['completionminpercent'] = 'Learner must watch at least';
$string['completionminpercent_help'] = 'The activity is marked complete once the learner has watched this share of the video. Only continuous playback counts: skipping ahead does not, and watching the same part twice counts once.';
$string['downloadcsv'] = 'Download CSV';
$string['errorexternalurl'] = 'Enter a valid http(s) URL for the video in private storage.';
$string['errornovideo'] = 'Upload a video file.';
$string['errorpercent'] = 'Enter a percentage between 1 and 100.';
$string['eventreportviewed'] = 'Watch report viewed';
$string['externalurl'] = 'Private storage URL';
$string['externalurl_help'] = 'URL of the video in private storage (for example a signed bucket or an internal media server). The server fetches it and streams it to learners; the URL is never shown in the browser.';
$string['lastwatched'] = 'Last watched';
$string['learner'] = 'Learner';
$string['learners'] = 'Learners';
$string['modulename'] = 'Private video';
$string['modulename_help'] = 'Private video plays a video to enrolled learners through a protected stream: no download link, a short-lived signed URL, and per-learner watch tracking. Completion can require a learner to watch a given share of the video.';
$string['modulenameplural'] = 'Private videos';
$string['nolearners'] = 'No learners can view this activity yet.';
$string['notstarted'] = 'Not started yet';
$string['novideosupport'] = 'Your browser cannot play this video.';
$string['novideoyet'] = 'No video has been added to this activity yet.';
$string['pluginadministration'] = 'Private video administration';
$string['pluginname'] = 'Private video';
$string['privacy:metadata:privatevideo_progress'] = 'Watch progress for each learner and video.';
$string['privacy:metadata:privatevideo_progress:lastposition'] = 'Playback position to resume from.';
$string['privacy:metadata:privatevideo_progress:percent'] = 'Share of the video watched.';
$string['privacy:metadata:privatevideo_progress:segments'] = 'The parts of the video the learner watched.';
$string['privacy:metadata:privatevideo_progress:timemodified'] = 'When progress was last recorded.';
$string['privacy:metadata:privatevideo_progress:userid'] = 'The learner.';
$string['privacy:metadata:privatevideo_progress:watchedseconds'] = 'Unique seconds watched.';
$string['privatevideo:addinstance'] = 'Add a private video';
$string['privatevideo:view'] = 'Watch a private video';
$string['privatevideo:viewreport'] = 'View the watch report';
$string['protectedstream'] = 'Protected stream';
$string['protectedstream_help'] = 'This video is streamed only to enrolled learners through a short-lived signed link.';
$string['reachedthreshold'] = 'Reached {$a}%';
$string['resetprogress'] = 'Delete all watch progress';
$string['sourcetype'] = 'Video source';
$string['sourcetype_external'] = 'Private external storage URL';
$string['sourcetype_help'] = 'Upload a file (stored in Moodle\'s protected file storage) or point to a video in private external storage. Either way, learners only ever receive the video through the protected stream.';
$string['sourcetype_upload'] = 'Upload a video file';
$string['startedwatching'] = 'Started watching';
$string['status'] = 'Status';
$string['statuscomplete'] = 'Complete';
$string['statusinprogress'] = 'In progress';
$string['statusnotstarted'] = 'Not started';
$string['tokenttl'] = 'Stream token lifetime';
$string['tokenttl_desc'] = 'How long a signed stream link stays valid. The player fetches a fresh link automatically when one expires mid-session.';
$string['uniquetime'] = 'Unique time watched';
$string['videofile'] = 'Video file';
$string['videoplayer'] = 'Video player';
$string['videosource'] = 'Video';
$string['watched'] = 'Watched';
$string['watchedall'] = 'Watched it all';
$string['watchedtime'] = '{$a} watched';
$string['watchreport'] = 'Watch report';
$string['yourprogress'] = 'Your progress';

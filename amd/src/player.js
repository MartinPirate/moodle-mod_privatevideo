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
 * Protected player: tracks genuinely watched segments and beacons them to the server.
 *
 * Only continuous playback counts. Seeking closes the current segment, so skipping
 * ahead never credits the skipped part. The server merges segments and caps credit
 * by wall-clock time, so this script is a reporter, not the source of truth.
 *
 * Written as an AMD module so it runs without a Grunt build step.
 *
 * @module     mod_privatevideo/player
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define(['core/ajax', 'core/str', 'core/log'], function(Ajax, Str, Log) {

    /** Max jump (seconds) between timeupdate events still treated as continuous playback. */
    var MAX_STEP = 2.5;
    /** Max automatic stream-token refreshes per page load. */
    var MAX_REFRESH = 5;

    /**
     * Wire up one player.
     *
     * @param {Number} cmid Course module id.
     * @param {Number} interval Beacon interval in seconds.
     * @param {Number} resume Position to resume from, seconds.
     */
    var init = function(cmid, interval, resume) {
        var root = document.querySelector('[data-region="privatevideo"][data-cmid="' + cmid + '"]');
        if (!root) {
            return;
        }
        var video = root.querySelector('[data-region="privatevideo-player"]');
        var stage = root.querySelector('[data-region="privatevideo-stage"]');
        if (!video) {
            return;
        }

        // Deterrents: no download button, picture-in-picture or casting (set here: these attributes
        // are not in the HTML spec the template linter checks against).
        video.setAttribute('controlsList', 'nodownload noplaybackrate noremoteplayback');
        video.disablePictureInPicture = true;
        video.disableRemotePlayback = true;

        // Deterrents: no context menu ("Save video as"), no drag-out, no download button.
        [video, stage].forEach(function(el) {
            if (el) {
                el.addEventListener('contextmenu', function(e) {
                    e.preventDefault();
                });
                el.addEventListener('dragstart', function(e) {
                    e.preventDefault();
                });
            }
        });

        var segStart = null;
        var lastTime = 0;
        var pending = [];
        var inflight = false;
        var refreshes = 0;

        var closeSegment = function(end) {
            if (segStart !== null && end - segStart > 0.05) {
                pending.push({start: round(segStart), end: round(end)});
            }
            segStart = null;
        };

        var openSegment = function() {
            if (!video.paused && !video.seeking) {
                segStart = video.currentTime;
                lastTime = video.currentTime;
            }
        };

        var payload = function() {
            return {
                cmid: cmid,
                segments: pending.splice(0, pending.length),
                duration: isFinite(video.duration) ? video.duration : 0,
                position: video.currentTime || 0
            };
        };

        var send = function() {
            if (inflight || !pending.length || !isFinite(video.duration)) {
                return;
            }
            inflight = true;
            var args = payload();
            Ajax.call([{methodname: 'mod_privatevideo_record_progress', args: args}])[0]
                .then(function(result) {
                    inflight = false;
                    updateUi(root, result);
                    return result;
                })
                .catch(function(error) {
                    inflight = false;
                    // Put the segments back so the next beacon retries them.
                    pending = args.segments.concat(pending);
                    Log.debug('mod_privatevideo: progress beacon failed', error);
                });
        };

        // Last-chance beacon when the tab is hidden or closed: fetch keepalive survives unload.
        var sendOnLeave = function() {
            if (segStart !== null) {
                closeSegment(video.currentTime);
                openSegment();
            }
            if (!pending.length || !isFinite(video.duration) || typeof M === 'undefined') {
                return;
            }
            var url = M.cfg.wwwroot + '/lib/ajax/service.php?sesskey=' + M.cfg.sesskey +
                '&info=mod_privatevideo_record_progress';
            var body = JSON.stringify([{index: 0, methodname: 'mod_privatevideo_record_progress', args: payload()}]);
            try {
                fetch(url, {method: 'POST', body: body, keepalive: true, credentials: 'same-origin',
                    headers: {'Content-Type': 'application/json'}});
            } catch (e) {
                Log.debug('mod_privatevideo: keepalive beacon failed', e);
            }
        };

        video.addEventListener('playing', openSegment);
        video.addEventListener('timeupdate', function() {
            var t = video.currentTime;
            if (segStart === null || video.paused || video.seeking) {
                return;
            }
            if (t < lastTime || t - lastTime > MAX_STEP) {
                // A jump we did not see as a seek: close at the last continuous point.
                closeSegment(lastTime);
                segStart = t;
            }
            lastTime = t;
        });
        video.addEventListener('seeking', function() {
            closeSegment(lastTime);
        });
        video.addEventListener('seeked', openSegment);
        video.addEventListener('pause', function() {
            closeSegment(video.currentTime);
            send();
        });
        video.addEventListener('ended', function() {
            closeSegment(video.duration);
            send();
        });

        window.setInterval(function() {
            if (segStart !== null && !video.paused) {
                closeSegment(video.currentTime);
                openSegment();
            }
            send();
        }, interval * 1000);

        document.addEventListener('visibilitychange', function() {
            if (document.visibilityState === 'hidden') {
                sendOnLeave();
            }
        });
        window.addEventListener('pagehide', sendOnLeave);

        // Resume where the learner left off (but not in the last few seconds).
        video.addEventListener('loadedmetadata', function() {
            if (resume > 5 && isFinite(video.duration) && resume < video.duration - 5 && video.currentTime < 1) {
                video.currentTime = resume;
            }
        }, {once: true});

        // Tokens are short-lived: on a network/source error, fetch a fresh signed URL and carry on.
        video.addEventListener('error', function() {
            refreshStream();
        }, true); // Capture phase also catches errors fired on the <source> child.
        var source = video.querySelector('source');

        var refreshStream = function() {
            if (refreshes >= MAX_REFRESH) {
                return;
            }
            refreshes++;
            var position = video.currentTime;
            var wasPlaying = !video.paused;
            var resume = function() {
                video.currentTime = position;
                if (wasPlaying) {
                    video.play().catch(function() {
                        return null;
                    });
                }
            };
            Ajax.call([{methodname: 'mod_privatevideo_get_stream_url', args: {cmid: cmid}}])[0]
                .then(function(result) {
                    if (source) {
                        source.src = result.url;
                    } else {
                        video.src = result.url;
                    }
                    video.load();
                    video.addEventListener('loadedmetadata', resume, {once: true});
                    return result;
                })
                .catch(function(error) {
                    Log.debug('mod_privatevideo: could not refresh stream URL', error);
                });
        };
    };

    /**
     * Round to two decimals.
     *
     * @param {Number} n
     * @returns {Number}
     */
    var round = function(n) {
        return Math.round(n * 100) / 100;
    };

    /**
     * Reflect server-side progress in the card.
     *
     * @param {HTMLElement} root
     * @param {Object} result Response of mod_privatevideo_record_progress.
     */
    var updateUi = function(root, result) {
        var percent = root.querySelector('[data-region="privatevideo-percent"]');
        var bar = root.querySelector('[data-region="privatevideo-bar"]');
        var barwrap = root.querySelector('[data-region="privatevideo-progressbar"]');
        var watched = root.querySelector('[data-region="privatevideo-watched"]');
        var chip = root.querySelector('[data-region="privatevideo-threshold"]');
        if (percent) {
            percent.textContent = result.percent;
        }
        if (bar) {
            bar.style.width = result.percent + '%';
            bar.classList.toggle('bg-success', !!result.completed);
        }
        if (barwrap) {
            barwrap.setAttribute('aria-valuenow', result.percent);
        }
        if (chip && result.completed) {
            chip.classList.add('pv-chip-done');
        }
        if (watched) {
            var secs = Math.round(result.watchedseconds);
            var label = secs >= 60 ? Math.floor(secs / 60) + ' min ' + (secs % 60) + ' s' : secs + ' s';
            Str.get_string('watchedtime', 'mod_privatevideo', label).then(function(s) {
                watched.textContent = s;
                return s;
            }).catch(function() {
                return null;
            });
        }
    };

    return {init: init};
});

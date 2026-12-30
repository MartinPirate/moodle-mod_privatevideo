# Private video (mod_privatevideo)

A Moodle activity module that plays a video only to the learners enrolled in the course, without
handing them a file they can download, and records how much of it each learner actually watched.

Rebuilt from a private video plugin I wrote for a national Moodle e-learning platform (200k+ students).

![Learner view](screenshots/activity-player.png)

## What it does

**Protected delivery**
- The teacher uploads a video through the Moodle file API (stored in moodledata, never in a
  public path) or sets a URL in private external storage. The external URL is never sent to the
  browser: the server fetches it and passes the bytes through.
- Every byte goes through `stream.php`. It checks login, course module visibility,
  `mod/privatevideo:view`, an active enrolment, and a short-lived signed token.
- Tokens are HMAC-SHA256 over `{user id, course module id, expiry, nonce}` with a per-site key
  made at install time. A token issued to one learner does not work for another learner or for a
  different activity. The lifetime is an admin setting (default 15 minutes, clamped to 30 s–4 h).
  When a token expires mid-session, the player fetches a fresh one through an external function
  and resumes from the same second.
- HTTP Range requests (206 Partial Content, 416 for unsatisfiable ranges) make seeking work
  without downloading the whole file. The session lock is released before streaming, so parallel
  range requests don't queue up behind each other.
- `pluginfile.php` refuses the video file area. The player sets `controlsList="nodownload"`,
  turns off picture-in-picture and remote playback, and blocks the context menu and drag-out.
  Responses are sent `Cache-Control: no-store`, `Content-Disposition: inline`, `nosniff`.

**Watch tracking**
- An AMD module records the segments that were actually played. Seeking ends the current
  segment, so skipping ahead earns nothing. Every 10 s (configurable) it sends them to the
  `mod_privatevideo_record_progress` external function, and once more on pause, on end and when
  the tab is hidden (a `fetch` keepalive request also covers page unload).
- The server merges segments as interval unions, so re-watching a part counts once. It also caps
  the credit for each beacon by the wall-clock time since the previous one (at most 2× playback
  speed plus slack), so a forged request cannot mark an hour-long video watched in one call.
  Recorded progress never goes down. The player resumes where the learner stopped.

**Completion and reporting**
- Custom completion rule: "Learner must watch at least N %", built on
  `core_completion\activity_custom_completion`. Completion updates the moment the threshold is
  crossed.
- Teacher watch report (`mod/privatevideo:viewreport`): summary cards (learners, started, reached
  the threshold, average watched), then a row per learner with a progress bar, unique time
  watched, when they last watched and their status. Respects groups. Downloads as CSV.

**Platform integration**
- Privacy API provider (metadata, export, delete for a context, a user or a list of users).
- Backup and restore, including the video file and, when user data is included, progress.
- Course reset option, events (`course_module_viewed`, `course_module_instance_list_viewed`,
  `report_viewed`), capabilities, English language strings, Boost-friendly templates and CSS.

| Watch report | Completion rule | Video source |
|---|---|---|
| ![Report](screenshots/teacher-watch-report.png) | ![Completion](screenshots/completion-settings.png) | ![Source](screenshots/video-source-settings.png) |

## Requirements

Moodle 4.5 LTS or 5.0 (developed and tested on 5.0.12), PHP 8.2+.

## Install

1. Copy this folder to `mod/privatevideo` in your Moodle root (Moodle 5.1+: `public/mod/privatevideo`).
2. Visit *Site administration > Notifications*, or run `php admin/cli/upgrade.php`.
3. Optional settings: *Site administration > Plugins > Activity modules > Private video*
   (token lifetime, beacon interval).
4. In a course, add a *Private video* activity, upload an MP4/WebM file (or give a private
   storage URL) and, under *Completion conditions*, tick "Learner must watch at least … %".

For large files, check that the web server allows long-running responses. Teachers' upload size
is limited by the course and site maximum upload size.

## Tests

PHPUnit (from the Moodle root, after `php admin/tool/phpunit/cli/init.php`):

```
vendor/bin/phpunit --testsuite mod_privatevideo_testsuite
```

56 tests across 8 files:

| File | Covers |
|---|---|
| `tests/token_test.php` | signing, expiry, binding to user and course module, tampering, key rotation, TTL clamp |
| `tests/range_request_test.php` | Range header parsing: open, explicit, suffix, clamped, unsatisfiable, multi-range |
| `tests/segments_test.php` | interval merge, re-watch counted once, input sanitising, credit cap, percentage |
| `tests/progress_test.php` | progress across beacons, wall-clock cap, progress never goes down, completion at the threshold, report rows, delete |
| `tests/access_test.php` | enrolled vs outsider vs suspended, another learner's token, another activity's token, expired token, hidden activity, capability prohibited, pluginfile refuses the video |
| `tests/external_test.php` | progress beacon and stream URL functions, outsider refused |
| `tests/privacy/provider_test.php` | metadata, contexts/users, export, the three delete paths |
| `tests/backup_restore_test.php` | duplicating the activity (backup and restore) keeps settings and the video file |

Code style: `phpcs --standard=moodle` (moodlehq/moodle-cs) reports no errors or warnings.

The JavaScript is written as a plain AMD module (`amd/src/player.js`, copied to
`amd/build/player.min.js`), so it needs no Grunt build. Run `grunt amd` if you prefer a minified
build.

## License

GNU GPL v3 or later. See [LICENSE](LICENSE).

Copyright 2026 Martin Kiragu

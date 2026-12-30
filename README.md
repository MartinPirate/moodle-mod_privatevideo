# Private video (mod_privatevideo)

**Requirements:** Moodle 4.5 LTS to 5.0 · PHP 8.2+ · **Maturity:** Stable (1.0.0) · [![Moodle plugin CI](https://github.com/MartinPirate/moodle-mod_privatevideo/actions/workflows/moodle-ci.yml/badge.svg)](https://github.com/MartinPirate/moodle-mod_privatevideo/actions/workflows/moodle-ci.yml)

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

## Install

**From the Moodle plugins directory** (after approval): download the ZIP from
<https://moodle.org/plugins/mod_privatevideo>, or install it from *Site administration > Plugins > Install plugins*.

**From a ZIP**: download the latest release ZIP from
<https://github.com/MartinPirate/moodle-mod_privatevideo/releases> and upload it under
*Site administration > Plugins > Install plugins*. The ZIP holds a single `privatevideo/` folder.

**From Git**:

```bash
cd /path/to/moodle
git clone https://github.com/MartinPirate/moodle-mod_privatevideo.git mod/privatevideo
php admin/cli/upgrade.php --non-interactive
```

Either way, finish the install at *Site administration > Notifications* (or with the CLI upgrade above).

For large files, check that the web server allows long-running responses. Teachers' upload size
is limited by the course and site maximum upload size.

## Configuration

1. Optional site settings: *Site administration > Plugins > Activity modules > Private video*
   (token lifetime, default 15 minutes; progress beacon interval, default 10 s).
2. In a course, add a *Private video* activity, upload an MP4/WebM file (or give a private
   storage URL) and, under *Completion conditions*, tick "Learner must watch at least … %".
3. Teachers open the watch report from the activity page (*Watch report*).

No third-party service, API key or subscription is needed.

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

Code style: `phpcs --standard=moodle` (moodlehq/moodle-cs 3.10) reports no errors or warnings.

The AMD module (`amd/src/player.js`) is built with Moodle's Grunt (`amd/build/player.min.js`
plus source map). Every push runs [moodle-plugin-ci](https://github.com/moodlehq/moodle-plugin-ci)
(phplint, phpcs, phpdoc, validate, savepoints, mustache, grunt, PHPUnit) on Moodle 4.5 and 5.0,
PostgreSQL and MySQL: see `.github/workflows/moodle-ci.yml`.

## Privacy

The plugin stores, per learner and activity, the watched segments, the percentage watched,
the last position and timestamps (`privatevideo_progress`). Nothing is sent outside the Moodle
site: external-storage URLs are fetched by the server and never shown to the browser. The Privacy
API provider exports this data and deletes it per context, per user and per list of users.

## Issues and support

Report bugs and feature requests at <https://github.com/MartinPirate/moodle-mod_privatevideo/issues>.

## Licence

GNU GPL v3 or later. See [LICENSE](LICENSE).

Copyright 2026 Martin Kiragu

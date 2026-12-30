# Private video (mod_privatevideo)

![CI](https://github.com/MartinPirate/moodle-mod_privatevideo/actions/workflows/moodle-ci.yml/badge.svg)

**Requirements:** Moodle 4.5 LTS to 5.0 · PHP 8.2+ · **Maturity:** Stable (1.0.1)

![Learner view: the protected player with the learner's own progress bar](screenshots/activity-player.png)

A Moodle activity module that plays a video only to the learners enrolled in the course, without
handing them a file they can download, and records how much of it each learner actually watched.
Teachers can make completion depend on watching a share of the video, and see a per-learner watch
report.

Rebuilt from a private video plugin I wrote for a national Moodle e-learning platform (200k+ students).

No third-party service, API key or subscription is needed.

## Contents

- [Features](#features)
- [How it works](#how-it-works)
- [Requirements](#requirements)
- [Installation](#installation)
- [Configuration](#configuration)
- [Usage by role](#usage-by-role)
- [Privacy and data](#privacy-and-data)
- [Security notes](#security-notes)
- [Testing](#testing)
- [Status and roadmap](#status-and-roadmap)
- [Contributing and issues](#contributing-and-issues)
- [Licence](#licence)
- [Author](#author)

## Features

### Protected player and stream

![Learner view with the "Protected stream" badge and the progress panel](screenshots/activity-player.png)

*The learner's view: the video plays through the protected stream, and the panel below shows how
much they have watched against the completion threshold.*

- Every byte goes through `stream.php`. It checks login, course module visibility,
  `mod/privatevideo:view`, an active enrolment, and a short-lived signed token.
- Tokens are HMAC-SHA256 over `{user id, course module id, expiry, nonce}` with a per-site key
  made at install time. A token issued to one learner does not work for another learner or for a
  different activity. When a token expires mid-session, the player fetches a fresh one through an
  external function and resumes from the same second.
- HTTP Range requests (206 Partial Content, 416 for unsatisfiable ranges) make seeking work
  without downloading the whole file. The session lock is released before streaming, so parallel
  range requests don't queue up behind each other.
- `pluginfile.php` refuses the video file area, so the file cannot be fetched by a normal Moodle
  file URL.
- The player sets `controlsList="nodownload noplaybackrate noremoteplayback"`, turns off
  picture-in-picture and remote playback, and blocks the context menu and drag-out.
- Responses are sent with `Cache-Control: private, no-store`, `Content-Disposition: inline`,
  `X-Content-Type-Options: nosniff`, `Cross-Origin-Resource-Policy: same-origin` and
  `X-Robots-Tag: noindex, nofollow`.
- The player resumes where the learner stopped (unless that was in the first or last 5 seconds).

### Two video sources: upload or private storage

![Activity form: the Video section with the source picker and file manager](screenshots/video-source-settings.png)

*The "Video" section of the activity form. Upload a file, or switch the source to a private
storage URL.*

- **Upload a video file**: one file, `.mp4`, `.m4v`, `.webm` or `.ogv`, stored through the Moodle
  file API in moodledata (never in a public path). The size limit is the course and site maximum
  upload size.
- **Private external storage URL**: an `http(s)` URL, for example a signed bucket URL or an
  internal media server. The URL is never sent to the browser: the server fetches it and passes the
  bytes (and the Range header) through. Redirects are not followed, and the URL must pass Moodle's
  HTTP security checks (the blocked hosts and ports set under *Site administration > General >
  Security > HTTP security*).

### Watch tracking that counts real viewing

- An AMD module (`amd/src/player.js`) records the segments that were actually played. Seeking ends
  the current segment, so skipping ahead earns nothing. A jump the player did not report as a seek
  (more than 2.5 s between time updates, or going backwards) also closes the segment.
- Every 10 s (configurable) it sends the segments to the `mod_privatevideo_record_progress`
  external function, and once more on pause, on end and when the tab is hidden. A `fetch`
  keepalive request also covers page unload.
- The server merges segments as interval unions, so re-watching a part counts once. It caps the
  credit for each beacon by the wall-clock time since the previous one (at most 2x playback speed
  plus 15 s of slack; 60 s for the very first beacon), so a forged request cannot mark an hour-long
  video watched in one call. At most 50 segments are accepted per beacon, each clamped to the video
  length.
- Recorded progress never goes down. Once everything but the last second is watched, the video
  counts as 100 % (players often stop just short of the end).

### Completion rule: "Learner must watch at least N %"

![Completion conditions with "Learner must watch at least 80 %" ticked](screenshots/completion-settings.png)

*The custom completion rule in the activity form, next to Moodle's standard "View the activity"
condition.*

- Built on `core_completion\activity_custom_completion`. The threshold is 1 to 100 %; the form
  suggests 80 % when the rule is first switched on.
- Completion updates the moment the threshold is crossed, from the same request that records the
  progress. No cron run is needed.
- The standard "View the activity" completion condition is also supported.

### Teacher watch report

![Watch report: summary cards and one row per learner with a progress bar and status](screenshots/teacher-watch-report.png)

*The watch report: summary cards, then one row per learner. The CSV button downloads the same data.*

- Opened from the activity's *Watch report* tab. Needs `mod/privatevideo:viewreport`.
- Summary cards: learners, started watching, reached the threshold, average watched.
- One row per learner: progress bar and percentage, unique time watched, when they last watched,
  and a status (*Not started*, *In progress*, *Complete*). Without a completion threshold,
  *Complete* means the learner watched it all.
- Lists everyone enrolled who can view the activity, except people who can see the report
  themselves (teachers).
- Respects group mode: pick a group from the menu to filter the list.
- *Download CSV*: full name, email, percent watched, unique seconds watched, last watched.

### Site settings

![Site administration page for Private video with the two settings](screenshots/admin-settings.png)

*The two site-wide settings under Site administration > Plugins > Activity modules > Private video.*

See [Configuration](#configuration) for what each one does.

### Platform integration

- Privacy API provider (metadata, export, delete for a context, a user or a list of users).
- Backup and restore, including the video file and, when user data is included, progress.
- Course reset option: "Delete all watch progress".
- Groups and groupings.
- Events: `course_module_viewed`, `course_module_instance_list_viewed`, `report_viewed`.
- Capabilities, English language strings, Boost-friendly Mustache templates and CSS.
- Not graded: the activity has no grade item.

## How it works

```mermaid
sequenceDiagram
    participant B as Browser (player.js)
    participant V as view.php
    participant S as stream.php
    participant W as External functions
    participant D as Database

    B->>V: Open activity
    V->>V: require_login, mod/privatevideo:view, enrolment check
    V-->>B: Page with stream.php?id=..&token=.. (signed, short-lived)
    B->>S: GET with Range header
    S->>S: Login, visibility, capability, enrolment, token check
    S-->>B: 206 Partial Content (file or proxied external URL)
    loop Every 10 s, and on pause / end / tab hidden
        B->>W: mod_privatevideo_record_progress(segments, duration, position)
        W->>D: Merge segments, cap credit, store progress
        W->>W: Mark complete if threshold reached
        W-->>B: percent, watched seconds, completed
    end
    Note over B,S: Token expired mid-session
    B->>W: mod_privatevideo_get_stream_url
    W-->>B: Fresh signed URL, player resumes at the same second
```

Main pieces of the code:

| Path | Role |
|---|---|
| `view.php`, `classes/output/player.php`, `templates/player.mustache` | Activity page and player markup |
| `amd/src/player.js` | Deterrents, segment tracking, progress beacons, token refresh |
| `stream.php`, `classes/local/streamer.php` | The only way video bytes leave the server; stored file or proxied external URL |
| `classes/local/token.php` | Signs and verifies stream tokens |
| `classes/local/access.php` | Visibility, capability and enrolment rules for streaming |
| `classes/local/range_request.php` | Single-range `Range` header parser |
| `classes/local/segments.php`, `classes/local/progress_manager.php` | Interval maths, credit cap, progress storage, completion update |
| `classes/external/` | `record_progress` and `get_stream_url` external functions |
| `report.php`, `classes/output/watch_report.php`, `templates/report.mustache` | Watch report and CSV |
| `classes/completion/custom_completion.php` | The "watch at least N %" rule |

## Requirements

- Moodle 4.5 LTS to 5.0 (`$plugin->requires = 2024100700`, supported 405 to 500).
- PHP 8.2 or later.
- PHP cURL extension, only if you use the private external storage source.
- A web server that allows long-running responses for large files.

## Installation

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
The install step creates the per-site token signing key.

For large files, check that the web server allows long-running responses. Teachers' upload size
is limited by the course and site maximum upload size.

## Configuration

### Site settings

*Site administration > Plugins > Activity modules > Private video*

| Setting | Name | Default | What it does |
|---|---|---|---|
| Stream token lifetime | `mod_privatevideo/tokenttl` | 15 minutes | How long a signed stream link stays valid. Whatever is entered is clamped to 30 seconds to 4 hours. The player fetches a fresh link automatically when one expires mid-session. |
| Progress beacon interval (seconds) | `mod_privatevideo/beaconinterval` | 10 | How often the player reports watched segments while a video plays. Clamped to 5 to 60 seconds. |

The signing key (`mod_privatevideo/signingkey`) is not shown in the settings page. It is created
at install time (or on first use if missing).

### Activity settings

When adding or editing a *Private video* activity:

| Field | What it does |
|---|---|
| Name | Required, up to 255 characters. |
| Description | Standard intro, optionally shown on the course page. |
| Video source | *Upload a video file* or *Private external storage URL*. Only the matching field below is shown. |
| Video file | One `.mp4`, `.m4v`, `.webm` or `.ogv` file. Required when the source is an upload. |
| Private storage URL | An `http(s)` URL. Required and validated when the source is external. Never shown to learners. Switching to this source deletes any uploaded file. |
| Completion conditions | Standard Moodle options, plus *Learner must watch at least N %* (1 to 100). The threshold is only stored when automatic completion is selected and the box is ticked. *View the activity* is also available. |
| Common module settings | Standard visibility, group mode, groupings, restrictions and so on. Group mode affects the watch report. |

### Course reset

*Course > Reset* has a *Private videos* section with "Delete all watch progress" (ticked by
default). It removes the progress rows for every private video in the course.

## Usage by role

**Administrator**

1. Install the plugin and finish the upgrade.
2. Optionally adjust the token lifetime and beacon interval.
3. If you use external storage, check that its host is not in Moodle's blocked hosts list.
4. Review the default capability assignments if your roles differ from the standard archetypes.

**Teacher (editing teacher)**

1. Turn editing on and add a *Private video* activity.
2. Upload the video or give the private storage URL.
3. Under *Completion conditions*, choose *Add requirements* and tick "Learner must watch at least
   ... %" if completion should depend on watching.
4. Open the *Watch report* tab to follow progress, filter by group, or download the CSV.

Non-editing teachers can watch the video and open the watch report, but cannot add the activity.

**Student**

1. Open the activity and press play. The video only plays while logged in and enrolled.
2. The *Your progress* panel shows the percentage watched, the time watched and the completion
   threshold.
3. Leaving and coming back resumes from the last position. Skipping ahead does not count as
   watched; re-watching a part counts once.

## Privacy and data

The plugin stores, per learner and activity, the watched segments, the unique seconds watched,
the percentage watched, the video duration as reported by the player, the last position and
timestamps (`privatevideo_progress`). Nothing is sent outside the Moodle site: external-storage
URLs are fetched by the server and never shown to the browser.

The Privacy API provider (`classes/privacy/provider.php`):

- declares the `privatevideo_progress` table and its personal fields;
- finds the contexts for a user and the users in a context;
- exports a learner's progress (percent, watched seconds, duration, segments, last position,
  created and modified times);
- deletes data for a whole context, for one user, and for a list of users.

Progress is also removed when the activity is deleted and on course reset, and is only included in
backups when user data is included.

## Security notes

**Capabilities** (`db/access.php`)

| Capability | Context | Default roles | Notes |
|---|---|---|---|
| `mod/privatevideo:addinstance` | Course | Editing teacher, manager | `RISK_XSS`; cloned from `moodle/course:manageactivities` |
| `mod/privatevideo:view` | Module | Student, teacher, editing teacher, manager | Needed to open the page, stream and send progress |
| `mod/privatevideo:viewreport` | Module | Teacher, editing teacher, manager | `RISK_PERSONAL`; watch report and CSV |

**Access to the stream.** `stream.php` calls `require_login` for the course and module, then
checks that the module is visible to the user, that the user holds `mod/privatevideo:view`, that
the user has an active enrolment (or `moodle/course:view`, for managers and admins), and that the
token is valid for this user and this module. Failures return a bare status code (400, 403, 404,
or 410 for an expired token) instead of an HTML page.

**Tokens.** HMAC-SHA256 with a 256-bit random per-site key, compared with `hash_equals`. The
payload holds the user id, course module id, expiry and a random nonce. The token format is checked
before any work is done (base64url, at most 512 characters).

**Requests that change data.** Progress is written only through the
`mod_privatevideo_record_progress` external function, called through Moodle's AJAX service with
the session key (`sesskey`), including the keepalive request sent on page unload. It re-checks the
capability, visibility and enrolment, rejects non-finite numbers, and caps the credit as described
under [watch tracking](#watch-tracking-that-counts-real-viewing). Writes run in a database
transaction. The activity form is a standard `moodleform` and validates the URL and percentage.

**External storage.** Only `http` and `https` are allowed (also enforced in cURL), redirects are
not followed, and URLs blocked by Moodle's `curl_security_helper` are refused with 403.

**What this does not do.** The player deterrents (no download button, no context menu, no
picture-in-picture, no casting, no direct file URL) stop casual downloading. The video is not
encrypted and there is no DRM, so a determined user can still capture it, for example with a
screen recorder or by saving the stream while their token is valid.

## Testing

PHPUnit, from the Moodle root, after `php admin/tool/phpunit/cli/init.php`:

```bash
vendor/bin/phpunit --testsuite mod_privatevideo_testsuite
```

56 tests (including data provider cases) across 8 files:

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
plus source map).

**CI.** Every push to `main`, every `v*` tag and every pull request runs
[moodle-plugin-ci](https://github.com/moodlehq/moodle-plugin-ci) through
`.github/workflows/moodle-ci.yml`: phplint, phpcs (no warnings allowed), phpdoc, validate,
savepoints, mustache, grunt and PHPUnit. The matrix is Moodle 4.5 on PHP 8.2 with PostgreSQL, and
Moodle 5.0 on PHP 8.3 with PostgreSQL and with MySQL.

## Status and roadmap

**Status:** stable, version 1.0.1, for Moodle 4.5 LTS and 5.0. Not yet listed in the Moodle
plugins directory (the directory link above works once it is approved).

**Known limitations**

- No encryption or DRM (see [Security notes](#security-notes)).
- One video per activity.
- Multi-range requests are answered with the full file; browsers only send single ranges when
  seeking, so playback is not affected.
- External-storage responses are labelled `video/mp4` unless the storage server sends its own
  `Content-Type`.
- The external functions are registered with the Moodle mobile service, but the plugin ships no
  Moodle App player, so the mobile app is not supported.
- Playback speed controls are hidden in Chromium-based browsers (`noplaybackrate`).
- Only English language strings are included.

Ideas and requests are welcome in the issue tracker.

## Contributing and issues

Report bugs and feature requests at <https://github.com/MartinPirate/moodle-mod_privatevideo/issues>.
Pull requests are welcome: please keep `phpcs --standard=moodle` clean, add PHPUnit tests for new
behaviour, and rebuild the AMD module with Grunt if you change `amd/src/player.js`.

## Licence

GNU GPL v3 or later. See [LICENSE](LICENSE).

Copyright 2026 Martin Kiragu

## Author

Martin Kiragu, <https://github.com/MartinPirate>

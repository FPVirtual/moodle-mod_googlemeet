# Google Meet™ for Moodle

The Google Meet™ for Moodle plugin allows teachers to create Google Meet rooms directly from Moodle and share meeting recordings stored in Google Drive with students.

> **Note:** This is a fork of [ronefel/moodle-mod_googlemeet](https://github.com/ronefel/moodle-mod_googlemeet) with modernizations and improvements for Moodle 4.x.

## Features

### Core Features
- **Create Google Meet rooms** directly from Moodle without leaving the platform
- **Schedule sessions** with support for recurring events (daily, weekly)
- **Exclusion periods** to skip sessions during holidays (Christmas, Easter, etc.)
- **Cancelled sessions** marking for individual dates with optional reason
- **Upcoming events cards** showing session status (Live, Starting soon, Scheduled, Cancelled)
- **Configurable event limit** to control how many upcoming events are displayed
- **Recording management** with a switchable **card or list view** for easy access to meeting recordings
- **Google Drive integration** to sync and display recordings automatically
- **Visibility controls** for teachers to show/hide recordings from students
- **Student notifications** before scheduled sessions
- **Calendar integration** with Moodle calendar events
- **Mobile app support** for Moodle mobile app (Ionic 5+)

### Recording Management
- **Custom recording filter** to specify the exact name pattern to search in Google Drive
- **Sync feedback** showing how many recordings were added, updated, or removed
- **Automatic recording sync** a configurable number of hours after a session ends, with bounded retries and back-off (`process_autosync` scheduled task)
- **Recording-ready notifications** - learners can opt in to be notified when new recordings are added to the activity
- **Pagination** with configurable recordings per page
- **Sorting options** (newest/oldest first)
- **Cards / List view toggle** - each user picks how recordings are displayed (compact list rows or cards); the choice is saved as a per-user preference and persists across sessions and devices
- **Search & topic filter** - find recordings by title, topic or summary, or filter by an AI topic tag
- **Expandable AI panel** - the teacher AI panel opens as a full-width row beneath the recording (in both card and list views), so it never leaves a gap in the grid

### AI-Powered Features (Gemini)
- **Automatic subtitle extraction** from Google Drive recordings (no video download needed)
- **AI Video Analysis** using Google Gemini to automatically analyze meeting recordings
- **Manual transcript analysis** - paste Google Meet transcripts and analyze with Gemini
- **Automatic summaries** generated from video content (educational content only, ignores small talk)
- **Key points extraction** highlighting the most important learning points
- **Topic tags** for quick content identification
- **Auto language detection** - summaries generated in the same language as the content
- **Preview cards** showing AI summary and topics directly in recording list
- **Teacher-only generation** - professors generate analysis once, students view without API calls
- **Background processing** with scheduled task for queued analyses
- **Resilient retries** - transient Gemini errors (rate limits / overload) are retried automatically with exponential back-off instead of failing permanently
- **CLI bulk processing** for batch transcript extraction and analysis
- **Default model: Gemini 3 Flash Preview** with automatic fallback to Gemini 2.5 Flash
- **Meeting Notes (Notes by Gemini)** - if Google Meet generated a "Notes by Gemini" document for the session, it is synced from Drive, sanitised, trimmed to just the notes (Summary / Next steps / Details — the embedded transcript and Gemini's own chrome are removed) and shown to **students** in a dedicated **Notes** tab. Notes that Gemini publishes after the recording first synced are back-filled on a later sync. Localised trimming for ES/EN/PT with a language-agnostic safety fallback.

### Per-recording hub, AI practice questions & materials
- **Recording hub** - each recording opens its own view (video + tabs: AI summary · Questions · Transcript · Notes · Materials)
- **AI-generated practice questions** from a recording's transcript, inserted into the Moodle **question bank** (reusable, tagged `googlemeet-rec-<id>`)
- **Draft → teacher review → publish** workflow (questions are created as drafts; students only see published ones)
- **One-at-a-time student practice** with immediate feedback, the correct answer and an explanation/citation (formative, no grade) — also available in the Moodle mobile app
- **Materials per recording** - teachers attach files to a specific recording; learners download them from the Materials tab

### Abandoned-recurrence alerts

When a course's live classes end, its Google Meet activity can keep its recurrence active,
generating future "phantom" sessions that still show up in students' Moodle calendar. Because the
calendar sync is one-way (Moodle → Google Calendar, no reverse webhook), Moodle is the source of
truth for the schedule — closing the event in Google Calendar does **not** propagate back.

A weekly scheduled task (`\mod_googlemeet\task\check_stale_recurrence`, Mondays 04:00) flags any
activity that still schedules future sessions, has recorded before, but has had no recording for N
weeks, and notifies the activity creator (resolved from the activity's creator email, if that account
is active and can still edit the activity); failing that, the teachers actively enrolled in the course
who can edit it. If nobody in the course can fix it, no alert is sent — site admins are never notified
as a fallback. The alert links to the activity settings (set *Repeat until* to a past date).

Settings (Site administration → Plugins → Activity modules → Google Meet):

- **Enable abandoned-recurrence alerts** (`stalerecurrence_enabled`, default **off** since 3.0.3 — sites opt in)
- **Weeks without recording** (`stalerecurrence_weeks`, default 3)
- **Re-notify after (days)** (`stalerecurrence_renotifydays`, default 28)

## Requirements

- Moodle 4.0 or higher
- PHP 7.4 or higher

> **Production version floor:** the live site (www.fpvirtualaragon.es) runs 2.29.5 (`2026102700`, master 2.29.4 plus a `recordinglinkaccess` default hotfix, ported in 3.0.2) and has run intermediate builds up to version `2026101601`. Every release from 2.29.3 on ships a version strictly greater than that floor, and each release first integrates whatever hotfixes exist in production — a release must never silently revert production code (see the incident notes under 2.29.3 below).

## Release checklist

Every release, without exception:

1. **Diff production `mod/googlemeet` against this repo** and port any production hotfixes *first*. Deploying repo code that predates production hotfixes makes Moodle treat the deploy as an upgrade and silently revert the hotfixes (this happened on 2026-10-16 and broke recording sync for every teacher with same-named activities).
2. **Bump `$plugin->version` for ANY code change** — schema, strings, tasks, events or behaviour. Never deploy without a version bump; Moodle only applies plugin changes it sees as an upgrade.
3. **The release version must always be greater than the deployed version.** Check the version installed on the production site before choosing the new one.

## Installation

1. Copy this plugin to the `mod/googlemeet` folder on the server
2. Login as administrator
3. Go to Site Administrator > Notifications
4. Install the plugin
5. Configure OAuth 2 service for Google (see below)

## OAuth 2 Configuration

To create Google Meet rooms from Moodle, you need an active OAuth 2 service for Google.

[Learn how to create Client ID and Client Secret](https://github.com/ronefel/moodle-mod_googlemeet/wiki/How-to-create-Client-ID-and-Client-Secret)

## Usage

### Creating a Google Meet activity

1. Turn editing on in your course
2. Add an activity > Google Meet
3. Enter the meeting name and configure options
4. Save the activity

### Managing recordings

1. Open the Google Meet activity
2. Login with your Google account (if not already logged in)
3. Click "Sync with Google Drive" to fetch recordings
4. Use the visibility toggle to show/hide recordings from students

### Configuring AI Features

1. Get a free Gemini API key from [Google AI Studio](https://aistudio.google.com/app/apikey)
2. Go to Site Administration > Plugins > Activity modules > Google Meet
3. Enable AI features and enter your API key
4. Select your preferred model (Flash for speed, Pro for quality)
5. Optionally enable auto-generation for new recordings

### Using AI Analysis

1. Open a Google Meet activity with synced recordings
2. Click the expand button (▼) on any recording to view AI analysis
3. Teachers can click "Generate AI Analysis" to create analysis from video
4. Alternatively, teachers can click the edit icon and paste a Google Meet transcript to analyze
5. Students will see the summary preview directly in the recording card
6. Click on the preview or expand button to see the full analysis
7. Use "Copy" to copy the transcript to clipboard

### Practice questions & materials (recording hub)

Open a recording (click its name or play button in the recordings list) to enter its **hub**.

- **AI practice questions** (teachers): in the *Questions* tab, click *Generate AI questions*. Questions
  are created in the course's question bank as **drafts** (tagged `googlemeet-rec-<id>`). Review each
  one, edit if needed, then **Publish**. Students only ever see published questions. Requires the
  `mod/googlemeet:managequestions` capability.
- **Practice** (students): in the *Questions* tab, answer the published questions one at a time and get
  immediate feedback with the correct answer and an explanation. Available on the web and in the Moodle
  mobile app. It is formative — nothing is graded or stored.
- **Materials** (teachers): in the *Materials* tab, click *Manage materials* to attach files (slides,
  PDFs, etc.) to that recording. Anyone who can view the activity can download them. Requires the
  `mod/googlemeet:editrecording` capability.

### CLI Bulk Processing

Extract subtitles and run AI analysis for all recordings in one command:

```bash
# Requires yt-dlp: curl -sL https://github.com/yt-dlp/yt-dlp/releases/latest/download/yt-dlp -o /tmp/yt-dlp && chmod +x /tmp/yt-dlp

# Process all recordings for a Google Meet activity
php admin/cli/process_transcripts.php --googlemeetid=1

# Dry run (preview without changes)
php admin/cli/process_transcripts.php --googlemeetid=1 --dry-run

# Process a single recording
php admin/cli/process_transcripts.php --googlemeetid=1 --recordingid=4

# Extract subtitles only (skip Gemini analysis)
php admin/cli/process_transcripts.php --googlemeetid=1 --skip-gemini

# Force a specific subtitle language (overrides the site setting; default 'es')
php admin/cli/process_transcripts.php --googlemeetid=1 --language=en
```

Subtitle language priority: `--language`/`-l` flag > `googlemeet/subtitlelanguage` site setting > `es`.

The CLI script extracts Google Drive's auto-generated subtitles (~200KB) instead of downloading the full video (~1GB), making it much faster and lighter.

## Changes in this fork

### Version 3.0.3 (2026-12-18) — version 2026121800
- **Stops the "autosyncfailed" avalanche.** From 2026-12-14 11:44 to 2026-12-16 11:00 production sent 1,793 "No recording found" alerts to ~60 teachers in 116 rooms; 546 of the 659 alerted sessions already had their recording imported, sessions weeks old were alerted, and 326 teacher+session pairs got the same alert up to 4 times, concentrated after the 250 manual syncs of that period. Two causes, both fixed:
  - **Manual sync reopened the whole history.** `googlemeet_reset_exhausted_autosync_events()` now reopens only sessions whose first due time (`eventdate + duration + autosynchours`) is inside the retry window (`autosync_policy::RETRY_WINDOW_SECONDS`, now a public constant shared with the task) and whose alert was not handled yet. Older sessions are never reopened.
  - **"No recording" when the recording was already imported.** Before classifying a session as retry/give-up, the task checks `googlemeet_recordings` (`deleted = 0`) for a recording of that activity whose `createdtime` falls between 1 h before the session start and 12 h after its end (capped at the next session start). Drive stamps `createdtime` when Meet finishes processing, which is after the end and can take hours for long recordings or overrunning sessions; 12 h covers that while staying inside the gap of a daily recurrence. If found, the session closes as `success` without an alert, on both the retry and the give-up paths.
- **Retry window reduced from 72 h to 48 h** (`autosync_policy::RETRY_WINDOW_SECONDS`): 'no recordings yet' retries stop, and the teachers are alerted, 48 h after the first due time; a manual sync only reopens sessions of the last 48 h. A recording Drive publishes later than that is no longer imported automatically — the teacher's manual sync still imports it. `maxsyncattempts_desc` updated in EN/ES.
- **"No recording found" notice reworked (`autosyncfailed`).** It only concerns activities with auto-sync enabled (`autosynchours` > 0; with 0 the teacher syncs manually and there is no auto-sync and no notice). It is now decided **6 hours after the session's auto-sync time** (session end + `autosynchours`; `autosync_policy::NOTICE_DELAY_SECONDS`) instead of when the retry window ends, and only sent if there is still no recording for the session **and nobody ran a manual sync of the activity since the session ended**, whatever that sync found (manual syncs are read from `googlemeet_sync_log`, kind `manual`; `lastsync` is not usable because auto-sync updates it too). Auto-sync keeps retrying until the 48 h window ends, and the retry before the notice point is brought forward to it so a long retry interval does not delay the notice; giving up at 48 h sends nothing. The decision is taken once per session (`noreconotified` is set before sending, also when the notice is skipped). Message text updated in EN/ES/PT_BR (it no longer says the sync "gave up" and states the 6 h / 48 h figures).
- **New setting "Notify teachers when auto-sync finds no recording"** (`googlemeet/autosyncfailed_enabled`, default on; an unset value counts as on): unchecking it stops this notice for every channel. Sessions are still decided and marked while it is off, so re-enabling it does not alert past sessions.
- **Abandoned-recurrence alerts are now off by default (opt-in).** `stalerecurrence_enabled` defaults to `0`, and a never-stored value also counts as disabled (it used to count as enabled), so the weekly `check_stale_recurrence` task does nothing until an admin enables it. A value already stored on a site is kept: a site where it is stored as `1` keeps sending alerts until an admin unchecks it. Setting description updated in EN/ES/PT_BR; tests cover unset → disabled and the stored default `0`.
- **At most one alert per session**: new column `googlemeet_events.noreconotified` (timestamp, 0 = not yet), set *before* sending, never reset, carried in backup/restore. A per-event column was chosen over config entries (thousands of `config_plugins` rows loaded into the config cache) or an auxiliary table (extra join, backup and cleanup for a single flag): it lives and dies with the session row, which `googlemeet_merge_events()` preserves on activity edits.
- A session whose first evaluation already happens outside its window (cron down for days, a session reopened by the old reset, a backdated or restored session) is closed and marked without alerting: nothing was tried in time.
- **Data migration** (`db/upgrade.php` step `2026121600`, helper in `db/upgradelib.php`): marks as handled every closed session whose first due time is before the upgrade, plus open sessions already outside the window (the ones reopened by manual syncs in production). Nothing is deleted.
- Recipients unchanged: active enrolled users with `mod/googlemeet:syncgoogledrive`, never site admins (3.0.2 rule).
- Deployment note: do **not** use "locked" message defaults to disable the email channel — on Moodle 4.5.12, locking a channel takes `$forced` from `message_provider_*_enabled` without checking the processor, so it can force the channel on. The production mitigation (email channel of `autosyncfailed` disabled, popup kept) can be reverted once 3.0.3 is deployed.
- Tests: new `tests/autosync_avalanche_test.php` (manual reset on old exhausted sessions → not reopened, no alert; window boundary; recording already imported → `success`, 0 messages; deleted or other-session recordings do not count; span capped at next session; give-up without recording → exactly one message per teacher, then reset + tick and forced reopen + tick → 0; first evaluation outside window → no alert; late recording inside the window still imported; upgrade migration). The task gained a `create_client()` seam for these tests.
- Release version `2026121800` is strictly greater than production (`2026121500`, 3.0.2). (`2026121600` was the first 3.0.3 build; it was bumped for the test environment after the notice and setting changes. The schema step keeps `2026121600`.)

### Version 3.0.2 (2026-12-15) — version 2026121500
- **Plugin alerts never go to site admins for being admins.** In production the weekly `check_stale_recurrence` task sent "Google Meet recurrence looks abandoned" to *every* site admin (100+ alerts per admin between 2026-11-16 and 2026-12-14, including institutional accounts outside the team). 3.0.1 already targeted the creator but still fell back to `get_admins()` whenever the creator's account was unknown, deleted or suspended (9 of 55 abandoned recurrences in production, mostly teachers from previous years). Recipients are now resolved by `googlemeet_get_stale_alert_recipients()`: (a) the creator — an active user whose email matches `creatoremail` (case-insensitive; with duplicate emails, the first that qualifies) **and** who holds `moodle/course:manageactivities` in the module context through a real role (the site-admin bypass does not count); else (b) the users actively enrolled in the course who can edit the activity (`get_enrolled_users(..., onlyactive)`, suspended/deleted accounts excluded); else (c) nobody — nothing is sent and the task logs `stale <id>: no recipients`. `googlemeet_send_stale_alert()` now returns the number of messages sent.
- The stale task still records `stalealert_<id>` when nobody was notified, so the re-notify window (`stalerecurrence_renotifydays`) remains the cadence for re-evaluating an orphan activity: a teacher enrolled later is told at the next window, the hysteresis state stays uniform and the trace is not repeated weekly. A failure while sending leaves the state unmarked (retried next week) and no longer aborts the rest of the run.
- **Auto-sync "no recording" alert** (`process_autosync::notify_no_recording`): the `get_admins()` fallback is removed; without an active teacher who can sync, nothing is sent (logged, returns 0).
- **Ported production 2.29.5** (`2026102700`): `googlemeet/recordinglinkaccess` defaults to `domain`; sites that never saved the setting get it, and the legacy `makerecordingspublic` switch is only honoured where the setting was explicitly stored. `client::recording_link_access()` now enforces this at runtime too: a setting that was never stored (`get_config()` returns `false`, e.g. a web upgrade whose *New settings* page was never saved) resolves to `domain` instead of falling back to the legacy switch; an explicitly stored `''` ("Automatic (previous setting)") still honours it. Covered by `tests/recording_link_access_test.php` (unsaved → `domain`, stored values respected, upgrade defaults write `domain` without overwriting stored values).
- Strings `stalerecurrence_heading_desc` / `stalerecurrence_enabled_desc` updated in EN/ES/PT_BR. Tests: `tests/stale_recurrence_test.php` (valid creator, case-insensitive and duplicate emails, suspended/deleted creator → teachers, creator without edit rights → teachers, inactive teachers skipped, nobody → no message, admin never alerted, task marks state without recipients) and new `tests/autosync_alert_test.php`. Also fixes the flicker test, which asserted on a message sink that was never cleared.
- No schema change. Release version `2026121500` is strictly greater than production (`2026102700`, 2.29.5) and the previous repo build `2026112300`.

### Version 3.0.1 (2026-11-23) — version 2026112300
- **Abandoned-recurrence alerts now go to the activity creator.** The weekly `check_stale_recurrence` task used to email *every site admin* about each abandoned recurrence; on sites where admins do not teach, the person who could actually close the recurrence never heard about it. The alert now resolves `googlemeet.creatoremail` (the Google account that created the room) to an active Moodle user and notifies **that user**, falling back to the site admins only when the email matches no account, or the account is deleted/suspended. Message construction was extracted to `googlemeet_send_stale_alert_to_user()` so the owner and fallback paths share it. `googlemeet_get_stale_recurrences()` now selects `g.creatoremail`. No schema change (the column already existed); setting descriptions updated in EN/ES and the full `stalerecurrence` string block added to PT_BR. Tests in `tests/stale_recurrence_test.php` cover owner delivery, unknown-email fallback and deleted/suspended fallback.
- Release version `2026112300` is strictly greater than the production floor `2026101601`, the deployed `2026101800` and the previous repo build `2026110300`.

### Version 3.0.0 (2026-11-04) — version 2026110300
Major release that works off three production pain points from the support backlog (see `docs/fpvirtualaragon/es/tareas-backlog.md`), borrowing the relevant upstream (parent fork) developments where they fit.

- **Auto-sync no longer gives up while Google is still processing the recording (backlog #1).** The "no recordings yet" retries used to die after `maxsyncattempts` (default 3) spaced `syncretryinterval` (default 3h) apart — a total window of only 4–10 hours after the session with the default `autosynchours = 4`, so any recording Drive published later never arrived automatically (teachers had to sync manually). Retries now run every `syncretryinterval` until **72 hours after the first due time**; only then is the session given up on. `maxsyncattempts` is kept as the minimum attempt count stamped on give-up so `googlemeet_reset_exhausted_autosync_events()` keeps re-opening sessions after a manual sync.
- **Teacher alert when auto-sync gives up** (upstream **QA-03** ported): new `autosyncfailed` message (popup + email) goes to the enrolled users who can sync recordings in the course (site admins only as fallback — removed in 3.0.2), telling them the session date and pointing to the manual sync button. `db/messages.php` + strings in EN/ES/PT_BR.
- **Sync operations log + admin status page** (upstream **OPS-04** ported, slimmed): new `googlemeet_sync_log` table (no personal data, 60-day retention) records every manual and automatic sync run with status, counters and error text; every autosync tick writes one row per activity. New admin page *Site administration → Plugins → Activity modules → Google Meet → Google Meet sync status* (`admin_status.php`, capability `moodle/site:config`) lists auto-sync problems of the last 7 days and the last manual/auto sync of every activity, so nobody has to read cron logs. Schema: `db/install.xml` + `db/upgrade.php` step `2026110300`.
- **"Maximum upcoming events" now limits every session list on the activity page (backlog #2).** The full-schedule section used to render *all* future sessions regardless of the setting, so the page showed far more events than configured and the setting looked broken. The schedule is now capped at the same limit as the hero block, and the help strings say so. Regression test in `tests/locallib_test.php`.
- **Repeated "abandoned recurrence" alerts fixed (backlog #3).** The weekly check cleared the alert state as soon as an instance stopped being stale for a single run, so a one-week flicker (e.g. a recording that appears and disappears) re-armed the alert and the next stale run re-notified immediately. The state is now only cleared after **two consecutive non-stale runs** (hysteresis via a `stalerecovered_<id>` marker); going stale again drops the marker without re-alerting inside the re-notify window. Tests in `tests/stale_recurrence_test.php`.
- New unit tests in `tests/sync_log_test.php` (log write/purge + the admin status queries).
- Release version `2026110300` is strictly greater than the production floor `2026101601` and than the previous release `2026101800`.

### Version 2.29.5 (2026-10-27) — version 2026102700
- **"Recording link access" default is now `domain`** (`settings.php`): new/unsaved sites grant Drive read access to the owner's Google Workspace domain by default instead of keeping the legacy `makerecordingspublic` switch behaviour. Sites where the setting was explicitly stored keep their stored value.

### Version 2.29.4 (2026-10-20) — version 2026101800
Teacher-renamed recording titles now survive sync. Every sync used to revert custom names (e.g. "Tema 3: evaluación y criterios") back to the auto-generated Drive filename, because the rename-propagation block in `sync_recordings()` could not tell a teacher-customised title apart from a stale auto-imported one.

- **New `googlemeet_recordings.drivename` column** (`db/install.xml` + `db/upgrade.php` step `2026101800`): stores the last Drive-side file name seen for the recording. Sync always updates it; the display `name` is overwritten from Drive **only while it still equals `drivename`** (i.e. nobody customised it). When `name != drivename` the teacher personalised the title, and **the Moodle custom name always wins** — even if the file is later renamed in Google Drive, the custom title is kept and only `drivename` follows Drive. The rule is per recording row.
- **Rename path hardening** (`classes/external.php`): `recording_edit_name()` now updates only the display name, leaving `drivename` untouched.
- **Metadata still propagates unconditionally**: `webviewlink`, `createdtime` and `duration` keep updating in place on every sync (no delete+reinsert, so viewing progress, visibility, materials and AI analysis are preserved and no duplicate "new recording" notifications fire). Notes and `drivefolderid` backfill are unchanged, and the "updated" sync stat only counts real changes.
- **Legacy rows** (`drivename = null`, created before this column): initialised lazily by the first post-upgrade sync, which sets `drivename` from the current Drive file name and keeps the stored name — a legacy custom title cannot be distinguished from an unsynced Drive rename, so the potentially personalised title is protected.
- Teacher-facing help text in the recording hub explains that a custom name is never overwritten by future syncs. Regression tests in `tests/recording_name_sync_test.php`.
- **Corrected `recordingfilter` help text** (`lang/en`, `lang/es`): the old wording claimed sync would *only* include recordings whose filename contains the custom filter, but the sync has always treated it as an additional (widening) match alongside the activity name / meeting code and assigned-folder matching. The strings now describe the additive behaviour so teachers are not misled into expecting an exclusive filter.
- Release version `2026101800` is strictly greater than the production floor `2026101601`; the three 2.29.3 sync hotfixes remain included.

### Version 2.29.3 (2026-10-16) — version 2026101700
Post-incident release. On 2026-10-16 a deploy of 2.29.2 (version `2026101600`) silently reverted three sync hotfixes that were live in production under version `2026101501` (Moodle treated the lower build as superseded), breaking recording sync for all 26 teachers with same-named activities; while sync was broken, a teacher used the new "delete all recordings" button and permanently lost the recording rows (visibility, progress, materials links) of three activities. This release ports the hotfixes into the repo and hardens the deletion paths.

- **Ported the three production sync hotfixes verbatim** (`classes/client.php`):
  - `load_event_slots()` now selects the event `id` as the first column — `get_records_sql()` keys its result set by the first column, so the old query collapsed all events of an activity into one row and the event-slot bootstrap lost almost every session.
  - New `extract_start_from_recording_name()`: the event-slot bootstrap now prefers the session start parsed from the recording filename (`<title> - YYYY/MM/DD HH:MM <tz>`). Drive `createdTime` is the processing/upload time, typically 2–3 hours after the session started, so overlap against scheduled slots rarely matched even with the ±15 min margin. Old-style names like `abc-def-ghi (2026-06-09 16:44 GMT+2)` keep falling back to `createdTime` (dash dates inside parens do not match the slash-date pattern).
  - `best_event_overlap_match()` breaks equal-overlap ties by slot-start distance: a recording fully contained in two back-to-back sessions (e.g. 18:50–19:40 and 19:20–19:40 swallowing a 19:19 recording) is assigned to the session that starts closest to the recording start; only a genuine start-time ambiguity stays unassigned.
- **"Delete all recordings" is now a bulk trash, not a hard delete** (`classes/external.php`): `delete_all_recordings()` soft-deletes every active row (`deleted = 1`), consistent with the plugin's trash semantics. AI analyses, viewing progress, visibility and materials links survive and each recording can be restored individually from the trash. The only irreversible removal remains `purge_recording()` on an already-trashed row. Both actions are now logged as events (`recordings_bulk_trashed`, `recording_purged`).
- **Release checklist** added to the README (port production hotfixes first; bump `$plugin->version` for any code change; release version must exceed the deployed version). Production version floor: `2026101601`.
- Regression tests in `tests/client_test.php` (event-slot loading, filename timestamp extraction, tie-breaking, full same-named-activities scenario) and `tests/soft_delete_test.php` (bulk-trash semantics, event logging).

### Version 2.29.2 (2026-10-16)
- **Version bump only** (no functional change): overtakes the intermediate `2026101501` build that some sites already have installed, which blocked the 2.29.0 upgrade as a perceived downgrade. The last schema savepoint remains `2026100600`, already applied on those sites.

### Version 2.29.0 (2026-10-10)
- **Folder fingerprint is now the primary recording-matching rule** (fixes production bug: renaming the Moodle activity or the meeting soft-deleted all previously synced recordings). Matching semantics are now: Drive is the source of truth for *existence*, the assigned Drive folder for *ownership*, and the file name decides nothing on its own.
  - **Drive query extension**: `syncrecordings()` now also fetches every video inside Drive folders already assigned to the activity (`googlemeet_recordings.drivefolderid`), chunked like folder discovery, so recordings whose filename no longer matches the activity name/meeting code are still returned.
  - **Import rules in `filter_recordings_for_activity()`**: a file in a folder assigned to this activity is imported/kept even if its name matches nothing; a file in a folder assigned to another activity is never imported here; unassigned folders keep the name-based logic (custom filter, meeting code, name, then same-name conflict resolution).
  - **Trash only on real deletion**: a stored recording is soft-deleted only when its Drive file id is absent from the sync result set. Renaming the activity, the meeting or the file can no longer orphan recordings.
  - **Rename propagation**: stored rows get name/webviewlink/createdtime/duration updated in place when the Drive file changes (no delete+reinsert, so viewing progress, visibility, materials and AI analysis are preserved and no duplicate "new recording" notifications fire).
  - Sync logs (mtrace/debugging) report how many recordings matched via folder fingerprint vs name. No schema change (reuses `drivefolderid`); version bump + purge caches after deploy.

### Version 2.28.0 (2026-10-09)
- **Organisation-only recording links**: the recording visibility setting is now a three-way choice ("Recording link access" site setting): private (owner only), anyone with the link, or **members of the owner's Google Workspace domain**. The new `domain` mode grants Drive read access with `type: domain` restricted to the domain of the activity owner's account (e.g. everyone with an `@fpvirtualaragon.es` account can open the link, nobody outside the organisation can), with `allowFileDiscovery` disabled so files never appear in organisational Drive search. Safety guard: if the owner's email is a consumer provider (gmail.com, outlook.com, …) the grant is refused and the recording stays private, because a `domain` grant for such a domain would expose it to every user of that provider. Upgraded sites default to "Automatic", which preserves the legacy `makerecordingspublic` switch behaviour until an admin picks a mode. Applies both during sync and during background enrichment; the permission grant is also wrapped in error handling so a Drive failure no longer aborts the sync.

### Version 2.27.0 (2026-10-06)
- **Fixed same-name room collisions in recording sync**: when two activities share the same name, the first one to sync claimed *all* of their recordings, because the meeting code never appears in Drive filenames and the name-based fallback cannot tell the rooms apart. Name-matched recordings are now disambiguated when a same-named sibling exists (same creator email): (1) **Drive folder fingerprint** — since the July 2026 Drive layout, one subfolder per meeting *series* holds all sessions of a room, so recordings follow the activity that already owns their folder (new `drivefolderid` column on `googlemeet_recordings`); (2) **event-slot bootstrap** — an unknown folder is assigned to the activity whose scheduled slot (`googlemeet_events`) overlaps the recording interval the most, with a ±15-minute margin and no assignment on ties; (3) **manual reassignment** — teachers get a "Move to…" control per recording to move it to another Meet activity in the same course, which also redirects future recordings of that folder. Activities with unique names are unaffected (previous behaviour preserved). Unit tests in `tests/client_test.php`.

### Version 2.26.0 (2026-09-15)
- **Adapted recording sync to Google's new "Google Meet" Drive folder** ([Google Workspace update, July 2026](https://workspaceupdates.googleblog.com/2026/07/google-meet-now-organizes-your-meeting-notes-transcripts-and-recordings-in-your-Google-Drive.html)): recordings now live in a "Google Meet" root folder with one subfolder per meeting, and the old "Meet Recordings" folder is renamed "Legacy Meet Recordings" and moved inside it. Folder discovery now finds both layouts (root search by name, breadth-first subfolder enumeration up to depth 2) and scopes the Drive video/transcript queries to the discovered folders in chunked `parents` clauses (50 ids per chunk, 500 folders cap). The all-Drive name-based fallback is unchanged for accounts without Meet folders. Unit tests for the discovery and chunking in `tests/client_test.php`.

### Version 2.25.3 (2026-07-06)
- **Live hide/show toggle** - the "Hide from students" / "Show to students" control now flips its label via AJAX with no page reload.
- **"View full schedule"** link is always visible in the classroom hero.
- **Moodle calendar integration** - a `core_calendar` `provide_event_action` callback adds a "Go to classroom" action (actionable from 30 minutes before a class until it ends); the Moodle-side calendar mirror is reconciled on cancel/reschedule, events are named "Live class: {activity}", and a campus-calendar link is exposed.

### Version 2.25.2 (2026-07-06)
- **Progress indicator redesign** - the per-recording progress bar renders only while watching is in progress (1–99%) and shows the numeric percentage.
- **Hero refinements** - an "Upcoming classes" block plus a collapsible "Class schedule" section; the "Continue watching" card falls back honestly to the "Latest class" when there is no in-progress recording.
- **Recording hub navigation** - Previous/Next links between recordings; a player empty-state for Drive links that cannot be embedded; the default tab is always Summary for students.
- **Consistent recording cards** with a 2-line summary clamp, plus mobile string fixes.

### Version 2.25.1 (2026-07-05) — Virtual classroom (F1–F3)
- **"Enter room" CTA** with live/soon states and a countdown; the room becomes clickable 30 minutes before a class starts.
- **Per-student viewing progress** - new `googlemeet_recording_progress` table, an anti-IDOR web service, a 30s visibility-aware heartbeat, Viewed/Partial badges, a "Mark as viewed" action, and a completion threshold (60%, capped at 8 min). Declared in the privacy provider and backup/restore.
- **Classroom hero** showing the next class and a "Continue watching" entry point.
- **Per-recording AI chapters** - new `chapters` column plus a `cli/backfill_chapters.php` backfill script; the lesson list is grouped by month.
- **AI questions backfill CLI** (`cli/backfill_questions.php`).
- **Hygiene** - removed the dead `get_api_key`, and suspended users are now filtered out of the sync tasks.

### Version 2.20.x – 2.24.x
- **Soft-delete recordings + teacher trash** - recordings are soft-deleted with a per-recording trash button and restore, backed by a per-instance sync lock and auto-sync reset.
- **Sync robustness** - Drive listing pagination, retry/back-off, regex-based name matching, and deferred enrichment.
- **Search across transcripts and Gemini notes** with accent folding and match snippets.
- **AMD migration** - inline template JavaScript moved to proper AMD modules, with a shared `ai_result` partial and CSS custom properties; documented the server-side `format_text` sanitisation boundary in the practice player.
- **UX pass** - cleaner recording titles, more readable chips, Material icons in the hub, core Moodle modals for confirmations, and a per-recording trash button.
- **Complete Spanish translation** (105 keys) with unified *tuteo* in the `_help` strings, dropped dead `.dark` CSS, a sync overlay, and accessibility quick wins.
- **Mobile-safe recording emails** - the "new recording" notification HTML renders reliably on mobile clients, and recording subjects no longer use emoji (style guide).

### Version 2.18.x – 2.19.x (Meeting Notes)
- **Meeting Notes (Notes by Gemini)** - new `notestext`/`notesdocid` columns on recordings; the Gemini meeting-notes Google Doc is matched in Drive (by the meeting-name prefix, since the recording ends `- Recording` and the notes Doc ends `- Notas de Gemini` / `- Notes by Gemini`), exported to HTML, sanitised and trimmed, then shown to students in a **Notes** tab. Declared in the privacy provider and backup/restore (`$userinfo`-gated).
- **Robust note trimming** - removes the Doc header, the embedded transcript appendix (localised ES/EN/PT markers + a language-agnostic fallback that cuts from the first `HH:MM:SS` heading) and Gemini's promo/disclaimer text; flattens transcript timestamp links to plain text; runs `clean_text()` before trimming so HTML-entity-encoded markers match.
- **REST fix** - declared the Drive `get` (alt=media) and `export` endpoints; `helper::request()` now allows raw string responses (this also fixes transcript-file downloads, which previously failed silently).
- **Recording materials UX** - the per-recording materials render as file rows (type icon · name · size · download cue) in both card and list views, teacher and student variants, with dark-mode styling and accessible download labels.
- **Sync efficiency** - the Drive document listing used for note matching is fetched once per sync instead of once per recording.

### Version 2.14.1
- UX polish: Summary tab shows a clear "AI not enabled" state when AI is off (instead of "no analysis yet"); cleaner teacher question-review card layout (separate checkbox / stem / status badge); accessible labels.
- Code cleanup: simplified the Drive large-file download confirm-token handling in the video-analysis task (removed a redundant request).

### Version 2.14.0
- **Materials per recording** - teachers attach files to a recording (own `pluginfile` file area, capability- and instance-scoped; backed up/restored). New "Materials" hub tab.
- **Mobile practice** - the student practice player is now available in the Moodle app (one question at a time; server-side answer checking). *Needs real-device testing.*

### Version 2.13.x
- **Per-recording hub** at `view.php?id=&recording=` (video + tabs: AI summary · Questions · Transcript · Materials); the recordings list now opens the hub, with "Open in Drive" as a secondary action.
- **AI practice questions** generated from a recording's transcript into the Moodle **question bank** as drafts, tagged `googlemeet-rec-<id>`; teacher **review → publish** flow (new capability `mod/googlemeet:managequestions`).
- **Student practice player** - one question at a time with immediate feedback, correct answer and explanation (formative). Web services never expose the correct answer to the client.

### Version 2.12.0
- **Per-user "notify me" subscriptions** - learners opt in to be notified when new recordings are available (new table, capability, message provider, privacy + backup coverage).
- **Auto-generate AI analysis on sync** - wires the `ai_autogenerate` setting so newly synced recordings are queued for analysis automatically.
- **AI summaries in the mobile app**.

### Version 2.11.1
- **Schema reconciliation** - added the composite `UNIQUE (eventid, userid)` index on `googlemeet_notify_done` (deduping any existing rows first) and aligned the `syncattempts` column length, clearing all `check_database_schema.php` discrepancies.

### Version 2.11.0
- **Security & robustness pass** from an independent code audit (codex + gemini, adjudicated and verified):
  - **Transient Gemini errors** (rate limits / overload) now retry with bounded exponential back-off instead of being marked permanently failed
  - Fixed **HTML injection** in notification emails (values escaped with `s()`, literal `str_replace`)
  - Uploaded **Gemini files are always cleaned up**, even when analysis fails mid-pipeline
  - **Backup/restore** now honours the "include user data" setting for transcripts and AI analysis
  - **Privacy provider** declares recording transcript/Drive metadata
  - AI **transcript in the web service** is restricted to users who can edit recordings (matching the UI)
  - Fixed activity creation **without a Google login** (`originalname` default)
  - Corrected web-service capability names, CLI subtitle language handling, transcript Drive-search fallback, and added a cron lock to the notification task

### Version 2.10.x
- **Automatic recording auto-sync** N hours after a session ends, with bounded retries/back-off (`process_autosync` task and `autosynchours` setting)
- **Security & quality hardening** - capability and ownership (IDOR) checks on all web services, sesskey on the OAuth callback, SSRF-safe subtitle extraction, generic client-facing AI error messages
- **Visible Gemini model fallback** (primary → `gemini-2.5-flash`) and a configurable subtitle language setting
- **PHPUnit test suite** (`tests/`)

### Version 2.8.0
- **Automatic subtitle extraction** from Google Drive recordings using yt-dlp
  - Extracts auto-generated captions without downloading the full video
  - 3-tier analysis: existing transcript → subtitle extraction → video upload (fallback)
  - New `subtitle_extractor` class for reusable subtitle fetching
- **CLI bulk processing** (`cli/process_transcripts.php`) for batch operations
  - Process all recordings in a Google Meet activity with one command
  - Supports dry-run, single recording, and skip-gemini modes
- **Requires**: [yt-dlp](https://github.com/yt-dlp/yt-dlp) for subtitle extraction

### Version 2.7.4
- **Manual transcript analysis** - paste Google Meet transcripts and analyze with Gemini
- **Updated default model** to Gemini 3 Flash Preview (December 2025)
- **Educational content focus** - AI ignores small talk and focuses on curriculum
- **Auto language detection** - analysis in the same language as the transcript
- **Improved UX** - chevron expand icon instead of star, solid blue theme colors

### Version 2.7.3
- **Custom recording filter** - specify text pattern to match recordings in Google Drive
- **Sync feedback** - shows count of added, updated, and removed recordings
- **Manual AI editing** - teachers can manually enter/edit summaries, key points, and topics
- **Transcript section** hidden from students (teachers only)

### Version 2.7.0
- **Recordings pagination** with configurable items per page
- **Sorting options** (newest/oldest first)
- **Improved disk space management** for video processing

### Version 2.5.0 (AI Features)
- **Added AI-powered video analysis** using Google Gemini API
- Generate summaries, key points, topics, and transcripts from recordings
- Beautiful preview cards with AI content directly in recording list
- Background task processing for asynchronous analysis
- Teacher-only generation with student viewing (no API calls for students)

### Version 2.4.0
- **Added cancelled sessions feature** for individual date cancellations with optional reason
- **Added configurable maximum upcoming events** setting
- Cancelled sessions display with visual indicator and reason

### Version 2.3.0
- **Added exclusion periods** for recurring events (skip holidays like Christmas, Easter)

### Previous versions
- Modernized codebase for Moodle 4.0+ compatibility
- Removed deprecated Ionic 3 mobile support
- Removed deprecated `core-course-module-description` component
- Replaced deprecated `notice()` and `insert_records()` functions
- Removed insecure `unserialize()` usage
- Removed legacy logging system (now uses events)
- Updated minimum requirements to Moodle 4.0
- Fixed play button styling in recordings

## Security

If you discover any security related issues, please use the [GitHub issue tracker](https://github.com/hyukudan/moodle-mod_googlemeet/issues).

## Credits

**Original author:**
- Rone Santos <ronefel@hotmail.com> - [ronefel/moodle-mod_googlemeet](https://github.com/ronefel/moodle-mod_googlemeet)

**Fork maintainer:**
- [hyukudan](https://github.com/hyukudan)

**Development assistance:**
- Code modernization and improvements completed with the assistance of [Claude](https://claude.ai) (Anthropic)

## License

The GNU GENERAL PUBLIC LICENSE. Please see [License File](LICENSE.md) for more information.

---

> ©2018 Google LLC All rights reserved.
> Google Meet and the Google Meet logo are registered trademarks of Google LLC.

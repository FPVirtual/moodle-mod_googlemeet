<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_googlemeet\local;

/**
 * Shared auto-sync policy: retry window and "does this session already have a recording?".
 *
 * Used by the process_autosync task and by googlemeet_reset_exhausted_autosync_events() (manual
 * sync), so both agree on which sessions are still worth syncing (3.0.3).
 *
 * @package     mod_googlemeet
 * @copyright   2026 PreparaOposiciones
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class autosync_policy {

    /**
     * @var int How long 'no recordings yet' retries keep going after the first due time.
     *          48h (3.0.3; 72h before) covers Google's processing of long recordings without
     *          retrying for days, and keeps manual-sync reopening limited to the last two days.
     *          A session whose first due time is older than this is never reopened.
     */
    public const RETRY_WINDOW_SECONDS = 48 * 3600;

    /**
     * @var int When the teacher notice (autosyncfailed) is decided: this long after the first due
     *          time. Before that, teachers often sync manually themselves; the notice is only sent
     *          if there is still no recording and no manual sync since the session ended.
     *          Retries continue afterwards until RETRY_WINDOW_SECONDS.
     */
    public const NOTICE_DELAY_SECONDS = 6 * 3600;

    /**
     * @var int A recording may start up to this long before the scheduled session start
     *          (teachers often open the room early).
     */
    public const RECORDING_LEAD_SECONDS = 3600;

    /**
     * @var int How long after the scheduled session end a recording's Drive createdTime may fall.
     *          Drive stamps createdTime when Meet finishes processing and writes the file, which
     *          is after the session ends: usually minutes, but several hours for long recordings,
     *          and later still when the session overruns its scheduled duration. 12h covers that
     *          while staying well inside the 24h gap of a daily recurrence; the bound is also
     *          capped at the next session start so a recording is not credited to the previous one.
     */
    public const RECORDING_GRACE_SECONDS = 12 * 3600;

    /**
     * First auto-sync due time of a session: its scheduled end plus the activity's autosynchours.
     *
     * @param int $eventdate Session start.
     * @param int $duration Session duration in seconds.
     * @param int $autosynchours Activity autosynchours.
     * @return int
     */
    public static function first_due(int $eventdate, int $duration, int $autosynchours): int {
        return $eventdate + $duration + max(0, $autosynchours) * 3600;
    }

    /**
     * Whether a session is still inside its retry window at $now.
     *
     * @param int $firstdue Result of first_due().
     * @param int $now Reference time.
     * @return bool
     */
    public static function within_retry_window(int $firstdue, int $now): bool {
        return $now < $firstdue + self::RETRY_WINDOW_SECONDS;
    }

    /**
     * Time span in which a recording's createdtime is credited to a session.
     *
     * From RECORDING_LEAD_SECONDS before the start to RECORDING_GRACE_SECONDS after the end,
     * capped at the start of the activity's next session (never below the session end).
     *
     * @param int $googlemeetid Activity id.
     * @param int $eventdate Session start.
     * @param int $duration Session duration in seconds.
     * @return int[] [from, to] inclusive bounds.
     */
    public static function recording_span(int $googlemeetid, int $eventdate, int $duration): array {
        global $DB;

        $end = $eventdate + max(0, $duration);
        $to = $end + self::RECORDING_GRACE_SECONDS;
        $next = $DB->get_field_sql(
            "SELECT MIN(eventdate)
               FROM {googlemeet_events}
              WHERE googlemeetid = :googlemeetid AND eventdate > :eventdate",
            ['googlemeetid' => $googlemeetid, 'eventdate' => $eventdate]
        );
        if ($next) {
            $to = max($end, min($to, (int)$next - 1));
        }
        return [$eventdate - self::RECORDING_LEAD_SECONDS, $to];
    }

    /**
     * Whether a teacher ran a manual sync of the activity between $from and $to, whatever its
     * result (a manual sync that found nothing still means the teacher is on it).
     *
     * Manual syncs are logged in googlemeet_sync_log (kind 'manual'); googlemeet.lastsync cannot
     * be used because auto-sync updates it too.
     *
     * @param int $googlemeetid Activity id.
     * @param int $from Lower bound (inclusive), usually the session end.
     * @param int $to Upper bound (inclusive), usually now.
     * @return bool
     */
    public static function manual_sync_between(int $googlemeetid, int $from, int $to): bool {
        global $DB;
        return $DB->record_exists_select(
            sync_log::TABLE,
            'googlemeetid = :googlemeetid AND kind = :kind AND timequeued >= :fromtime AND timequeued <= :totime',
            ['googlemeetid' => $googlemeetid, 'kind' => sync_log::KIND_MANUAL, 'fromtime' => $from, 'totime' => $to]
        );
    }

    /**
     * Whether the activity already has a (non-deleted) recording for this session, e.g. one a
     * teacher imported with a manual sync, so the auto-sync must not report it as missing.
     *
     * @param int $googlemeetid Activity id.
     * @param int $eventdate Session start.
     * @param int $duration Session duration in seconds.
     * @return bool
     */
    public static function session_has_recording(int $googlemeetid, int $eventdate, int $duration): bool {
        global $DB;

        [$from, $to] = self::recording_span($googlemeetid, $eventdate, $duration);
        return $DB->record_exists_select(
            'googlemeet_recordings',
            'googlemeetid = :googlemeetid AND deleted = 0 AND createdtime >= :fromtime AND createdtime <= :totime',
            ['googlemeetid' => $googlemeetid, 'fromtime' => $from, 'totime' => $to]
        );
    }
}

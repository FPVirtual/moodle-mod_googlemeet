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

/**
 * Google Meet task - warn the activity creator about abandoned recurrences.
 *
 * @package     mod_googlemeet
 * @copyright   2026 PreparaOposiciones
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_googlemeet\task;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/googlemeet/locallib.php');

/**
 * Weekly check that warns about abandoned googlemeet recurrences.
 *
 * The alert goes to the activity creator (resolved from creatoremail), else to
 * the course teachers who can edit the activity; when nobody qualifies no alert
 * is sent. Site admins are never notified for being admins.
 */
class check_stale_recurrence extends \core\task\scheduled_task {

    /**
     * @return string
     */
    public function get_name() {
        return get_string('stalerecurrence_task', 'mod_googlemeet');
    }

    /**
     * Detect abandoned recurrences, notify the creator or the course teachers
     * (respecting the re-notify window), and clear state for instances that
     * recovered.
     */
    public function execute() {
        global $DB;

        // Default ON: settings.php defaults are not persisted until the settings page is saved,
        // so an unset value (false) must be treated as enabled; only an explicit '0' disables.
        $enabled = get_config('googlemeet', 'stalerecurrence_enabled');
        if ($enabled === false) {
            $enabled = 1;
        }
        if (!$enabled) {
            return;
        }

        $weeks = (int) get_config('googlemeet', 'stalerecurrence_weeks');
        if ($weeks <= 0) {
            $weeks = 3;
        }
        $renotifydays = (int) get_config('googlemeet', 'stalerecurrence_renotifydays');
        if ($renotifydays <= 0) {
            $renotifydays = 28;
        }

        $stale = googlemeet_get_stale_recurrences($weeks);

        $stillstale = [];
        $sent = 0;
        $norecipients = 0;
        foreach ($stale as $info) {
            $stillstale[(int) $info->id] = true;
            $last = get_config('googlemeet', 'stalealert_' . $info->id);
            if ($last !== false && (time() - (int) $last) <= $renotifydays * DAYSECS) {
                continue; // Inside the re-notify window.
            }
            try {
                $count = googlemeet_send_stale_alert($info);
            } catch (\Throwable $e) {
                // Leave the state unmarked so next week's run retries this instance.
                mtrace("  stale {$info->id}: alert failed: " . $e->getMessage());
                continue;
            }
            if ($count > 0) {
                $sent++;
                mtrace("  stale {$info->id}: alert sent to {$count} user(s).");
            } else {
                $norecipients++;
                mtrace("  stale {$info->id}: no recipients (no valid creator and no teacher who can edit it).");
            }
            // Mark the alert state even when nobody was notified. The re-notify window is the
            // configured cadence for re-evaluating an abandoned recurrence: marking keeps that
            // cadence (a teacher enrolled later is told at the next window, at most
            // renotifydays away), keeps the hysteresis state machine below uniform, and avoids
            // repeating the "no recipients" trace for the same orphan activity every week.
            set_config('stalealert_' . $info->id, time(), 'googlemeet');
        }

        // Re-arm with hysteresis: the alert state is only cleared once the instance has
        // been NON-stale for two consecutive weekly runs. Without this, a one-week flicker
        // (e.g. a recording that appears and is removed again) cleared the state and the
        // next stale run re-alerted immediately, producing repeated "abandoned recurrence"
        // messages (see 3.0.0 changelog).
        $likealert = $DB->sql_like('name', ':patternalert');
        $alerted = $DB->get_records_select('config_plugins',
            "plugin = :plugin AND $likealert",
            ['plugin' => 'googlemeet', 'patternalert' => 'stalealert_%'], '', 'id, name');
        $likerecovered = $DB->sql_like('name', ':patternrec');
        $recovered = $DB->get_records_select('config_plugins',
            "plugin = :plugin AND $likerecovered",
            ['plugin' => 'googlemeet', 'patternrec' => 'stalerecovered_%'], '', 'id, name');

        $alertids = [];
        foreach ($alerted as $rec) {
            $alertids[(int) substr($rec->name, strlen('stalealert_'))] = true;
        }
        $recoveredids = [];
        foreach ($recovered as $rec) {
            $recoveredids[(int) substr($rec->name, strlen('stalerecovered_'))] = true;
        }

        foreach (array_keys($alertids) as $gmid) {
            if (!empty($stillstale[$gmid])) {
                continue; // Still stale: keep the alert state and any recovery marker.
            }
            if (!empty($recoveredids[$gmid])) {
                // Non-stale for a second consecutive run: re-arm.
                unset_config('stalealert_' . $gmid, 'googlemeet');
                unset_config('stalerecovered_' . $gmid, 'googlemeet');
            } else {
                // First non-stale run: arm the recovery marker.
                set_config('stalerecovered_' . $gmid, time(), 'googlemeet');
            }
        }
        // A recovery marker must never survive on an instance that is stale again.
        foreach (array_keys($recoveredids) as $gmid) {
            if (!empty($stillstale[$gmid])) {
                unset_config('stalerecovered_' . $gmid, 'googlemeet');
            }
        }

        mtrace('mod_googlemeet stale recurrence check: ' . count($stale) . ' stale, ' . $sent . ' notified, '
            . $norecipients . ' without recipients.');
    }
}

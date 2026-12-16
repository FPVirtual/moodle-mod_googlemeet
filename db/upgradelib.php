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
 * Upgrade helpers for mod_googlemeet.
 *
 * Functions here are frozen with the upgrade step that uses them: they must not depend on
 * plugin code that may change later (no locallib, no classes), only on the schema of their step.
 *
 * @package     mod_googlemeet
 * @category    upgrade
 * @copyright   2026 PreparaOposiciones
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * 3.0.3 data migration: mark past auto-sync sessions as "no-recording alert handled".
 *
 * After the 2026-12-14/16 incident (manual syncs reopening every past session, each then
 * re-alerting teachers), no session that existed before this upgrade may ever trigger the
 * no-recording alert again. Marked (googlemeet_events.noreconotified = $now), nothing deleted:
 *   - closed sessions (autosynced <> 0) whose first due time (eventdate + duration +
 *     autosynchours * 3600) is before $now;
 *   - open sessions already outside the 48h retry window: in production these are the sessions
 *     a manual sync reopened, which the next tick would otherwise give up on and alert about.
 * Open sessions still inside their window are left alone and keep their normal life cycle.
 *
 * @param int $now Upgrade time.
 * @return int Number of sessions marked.
 */
function googlemeet_upgrade_mark_past_autosync_sessions(int $now): int {
    global $DB;

    $retrywindow = 48 * 3600; // Frozen copy of autosync_policy::RETRY_WINDOW_SECONDS at 3.0.3.

    $ids = $DB->get_fieldset_sql(
        "SELECT ge.id
           FROM {googlemeet_events} ge
           JOIN {googlemeet} gm ON gm.id = ge.googlemeetid
          WHERE ge.noreconotified = 0
            AND ((ge.autosynced <> 0
                    AND (ge.eventdate + ge.duration + (gm.autosynchours * 3600)) < :now)
                 OR (ge.autosynced = 0
                    AND (ge.eventdate + ge.duration + (gm.autosynchours * 3600)) <= :cutoff))",
        ['now' => $now, 'cutoff' => $now - $retrywindow]
    );

    foreach (array_chunk($ids, 1000) as $chunk) {
        [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
        $params['marked'] = $now;
        $DB->execute("UPDATE {googlemeet_events} SET noreconotified = :marked WHERE id $insql", $params);
    }

    return count($ids);
}

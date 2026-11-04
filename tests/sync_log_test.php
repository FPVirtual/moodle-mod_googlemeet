<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software; you can redistribute it and/or modify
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

namespace mod_googlemeet;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/googlemeet/lib.php');
require_once($CFG->dirroot . '/mod/googlemeet/locallib.php');

use mod_googlemeet\local\ops_status;
use mod_googlemeet\local\sync_log;

/**
 * Tests for the operational sync log (OPS-04, ported from upstream) and the admin status queries.
 *
 * @package     mod_googlemeet
 * @category    test
 * @copyright   2026 PreparaOposiciones
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_log_test extends \advanced_testcase {

    /** Create a googlemeet module and return its instance record (has ->id and ->cmid). */
    private function make_module(): \stdClass {
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        return $this->getDataGenerator()->create_module('googlemeet', ['course' => $course->id]);
    }

    public function test_start_and_finish_writes_row(): void {
        $this->resetAfterTest();
        $gm = $this->make_module();
        $now = time();

        $id = sync_log::start((int)$gm->id, sync_log::KIND_AUTO, sync_log::STATUS_RUNNING, $now);
        $row = sync_log::latest((int)$gm->id, sync_log::KIND_AUTO);
        $this->assertNotEmpty($row);
        $this->assertEquals(sync_log::STATUS_RUNNING, $row->status);
        $this->assertEquals($now, (int)$row->timequeued);
        $this->assertEquals($now, (int)$row->timestarted);

        sync_log::finish($id, sync_log::STATUS_EXHAUSTED, ['found' => 0, 'events' => ['exhausted' => 1]], 'no recordings');
        $row = sync_log::latest((int)$gm->id, sync_log::KIND_AUTO);
        $this->assertEquals(sync_log::STATUS_EXHAUSTED, $row->status);
        $this->assertGreaterThan(0, (int)$row->timefinished);
        $stats = json_decode($row->stats, true);
        $this->assertSame(0, $stats['found']);
        $this->assertSame(1, $stats['events']['exhausted']);
        $this->assertSame('no recordings', $row->message);
    }

    public function test_latest_is_per_kind(): void {
        $this->resetAfterTest();
        $gm = $this->make_module();

        sync_log::start((int)$gm->id, sync_log::KIND_MANUAL);
        $autoid = sync_log::start((int)$gm->id, sync_log::KIND_AUTO);
        sync_log::finish($autoid, sync_log::STATUS_SUCCESS, ['found' => 2]);

        $manual = sync_log::latest((int)$gm->id, sync_log::KIND_MANUAL);
        $this->assertEquals(0, (int)$manual->timefinished);
        $auto = sync_log::latest((int)$gm->id, sync_log::KIND_AUTO);
        $this->assertGreaterThan(0, (int)$auto->timefinished);
    }

    public function test_purge_drops_old_rows(): void {
        global $DB;
        $this->resetAfterTest();
        $gm = $this->make_module();
        $now = time();

        $old = sync_log::start((int)$gm->id, sync_log::KIND_AUTO, sync_log::STATUS_RUNNING, $now);
        $recent = sync_log::start((int)$gm->id, sync_log::KIND_AUTO, sync_log::STATUS_RUNNING, $now);

        // Age the first row beyond the retention window.
        $DB->set_field(sync_log::TABLE, 'timequeued', $now - (sync_log::RETENTION_DAYS + 1) * DAYSECS, ['id' => $old]);
        // Purge is triggered by any start(); use an explicit call with a fixed clock.
        sync_log::purge($now);

        $this->assertFalse($DB->record_exists(sync_log::TABLE, ['id' => $old]));
        $this->assertTrue($DB->record_exists(sync_log::TABLE, ['id' => $recent]));
    }

    public function test_ops_status_autosync_problems_finds_exhausted_and_retrying(): void {
        global $DB;
        $this->resetAfterTest();
        $gm = $this->make_module();

        // One exhausted auto run in the window.
        $logid = sync_log::start((int)$gm->id, sync_log::KIND_AUTO);
        sync_log::finish($logid, sync_log::STATUS_EXHAUSTED, null, 'no recordings found in Drive yet');

        // One event still waiting for a retry.
        $DB->insert_record('googlemeet_events', (object)[
            'googlemeetid' => $gm->id,
            'eventdate' => time() - DAYSECS,
            'duration' => 7200,
            'timemodified' => time(),
            'autosynced' => 0,
            'syncattempts' => 2,
            'nextsyncattempt' => time() + HOURSECS,
        ]);

        $problems = ops_status::autosync_problems();
        $this->assertArrayHasKey((int)$gm->id, $problems);
        $row = $problems[$gm->id];
        $this->assertEquals(1, (int)$row->failedruns);
        $this->assertEquals(1, (int)$row->exhausted);
        $this->assertEquals(1, (int)$row->retrying);
        $this->assertEquals($gm->cmid, (int)$row->cmid);
    }

    public function test_ops_status_autosync_problems_empty_when_healthy(): void {
        $this->resetAfterTest();
        $gm = $this->make_module();

        // Only a successful run: nothing to report.
        $logid = sync_log::start((int)$gm->id, sync_log::KIND_AUTO);
        sync_log::finish($logid, sync_log::STATUS_SUCCESS, ['found' => 1]);

        $this->assertCount(0, ops_status::autosync_problems());
    }

    public function test_ops_status_last_syncs_reports_manual_and_auto(): void {
        $this->resetAfterTest();
        $gm = $this->make_module();

        $manualid = sync_log::start((int)$gm->id, sync_log::KIND_MANUAL);
        sync_log::finish($manualid, sync_log::STATUS_SUCCESS, ['found' => 3]);
        $autoid = sync_log::start((int)$gm->id, sync_log::KIND_AUTO);
        sync_log::finish($autoid, sync_log::STATUS_RETRY);

        $syncs = ops_status::last_syncs();
        $this->assertArrayHasKey((int)$gm->id, $syncs);
        $row = $syncs[$gm->id];
        $this->assertEquals(sync_log::STATUS_SUCCESS, $row->manualstatus);
        $this->assertEquals(sync_log::STATUS_RETRY, $row->autostatus);
        $this->assertGreaterThan(0, (int)$row->manualtime);
        $this->assertGreaterThan(0, (int)$row->autotime);
    }
}

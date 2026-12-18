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

namespace mod_googlemeet;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/googlemeet/lib.php');
require_once($CFG->dirroot . '/mod/googlemeet/locallib.php');
require_once($CFG->dirroot . '/mod/googlemeet/db/upgradelib.php');

use mod_googlemeet\local\autosync_policy;
use mod_googlemeet\local\sync_log;
use mod_googlemeet\task\process_autosync;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;

/**
 * Fake Google client: always logged in; each sync "imports" the queued Drive recordings once.
 */
class autosync_avalanche_fake_client extends client {

    /** @var int[] createdtime of the recordings Drive will return on the next sync. */
    public array $pending = [];

    /** @var int Number of syncrecordings() calls. */
    public int $syncs = 0;

    /**
     * Always logged in.
     *
     * @return bool
     */
    public function check_login() {
        return true;
    }

    /**
     * Insert the pending recordings and report them as inserted.
     *
     * @param \stdClass $googlemeet
     * @param bool $noredirect
     * @param bool $deferenrichment
     * @return array
     */
    public function syncrecordings($googlemeet, $noredirect = false, bool $deferenrichment = false) {
        global $DB;
        $this->syncs++;
        $inserted = 0;
        foreach ($this->pending as $createdtime) {
            $DB->insert_record('googlemeet_recordings', autosync_avalanche_test::recording_row(
                (int)$googlemeet->id, $createdtime));
            $inserted++;
        }
        $this->pending = [];
        return ['inserted' => $inserted, 'updated' => 0, 'deleted' => 0, 'trashed' => 0, 'restored' => 0,
            'found' => $inserted];
    }
}

/**
 * Autosync task using the fake client.
 */
class autosync_avalanche_task extends process_autosync {

    /** @var autosync_avalanche_fake_client */
    public autosync_avalanche_fake_client $fake;

    /**
     * Return the shared fake client.
     *
     * @return client
     */
    protected function create_client(): client {
        return $this->fake;
    }
}

/**
 * Regression tests for the 2026-12-14/16 "autosyncfailed" avalanche (3.0.3).
 *
 * Manual syncs reopened every past session; the next auto-sync tick gave up on each one and
 * alerted the teachers again, also for sessions whose recording was already imported.
 *
 * @package     mod_googlemeet
 * @category    test
 * @copyright   2026 PreparaOposiciones
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(process_autosync::class)]
#[CoversClass(autosync_policy::class)]
#[CoversFunction('googlemeet_reset_exhausted_autosync_events')]
#[CoversFunction('googlemeet_upgrade_mark_past_autosync_sessions')]
final class autosync_avalanche_test extends \advanced_testcase {

    /** @var int Session duration used by the fixtures. */
    private const DURATION = 2 * HOURSECS;

    /** @var \stdClass Activity record. */
    private \stdClass $gm;

    /** @var \stdClass[] Editing teachers enrolled in the course. */
    private array $teachers = [];

    /** @var autosync_avalanche_task */
    private autosync_avalanche_task $task;

    /**
     * A googlemeet_recordings row.
     *
     * @param int $gmid
     * @param int $createdtime
     * @return \stdClass
     */
    public static function recording_row(int $gmid, int $createdtime): \stdClass {
        static $seq = 0;
        $seq++;
        return (object) [
            'googlemeetid' => $gmid,
            'recordingid' => 'drive-' . $gmid . '-' . $createdtime . '-' . $seq,
            'name' => 'Recording ' . $seq,
            'createdtime' => $createdtime,
            'duration' => '1:00:00',
            'webviewlink' => 'https://drive.google.com/file/d/x/view',
            'transcripttext' => '',
            'transcriptfileid' => '',
            'notestext' => '',
            'notesdocid' => '',
            'visible' => 1,
            'deleted' => 0,
            'timedeleted' => 0,
            'timemodified' => $createdtime,
        ];
    }

    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();

        set_config('maxsyncattempts', 3, 'googlemeet');
        set_config('syncretryinterval', 3 * HOURSECS, 'googlemeet');

        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $this->gm = $this->getDataGenerator()->create_module('googlemeet', ['course' => $course->id]);
        $creator = $this->getDataGenerator()->create_user(['email' => 'creator@example.com']);
        $DB->set_field('googlemeet', 'creatoremail', $creator->email, ['id' => $this->gm->id]);
        $DB->set_field('googlemeet', 'autosynchours', 4, ['id' => $this->gm->id]);
        $DB->delete_records('googlemeet_events', ['googlemeetid' => $this->gm->id]);

        $this->teachers = [
            $this->getDataGenerator()->create_and_enrol($course, 'editingteacher'),
            $this->getDataGenerator()->create_and_enrol($course, 'editingteacher'),
        ];

        $this->task = new autosync_avalanche_task();
        $reflection = new \ReflectionClass(autosync_avalanche_fake_client::class);
        $this->task->fake = $reflection->newInstanceWithoutConstructor();
        $this->task->fake->enabled = true;
    }

    /**
     * Insert a session of the fixture activity.
     *
     * @param int $eventdate Start.
     * @param array $fields Overrides (autosynced, syncattempts, nextsyncattempt, noreconotified).
     * @return int Event id.
     */
    private function add_event(int $eventdate, array $fields = []): int {
        global $DB;
        return $DB->insert_record('googlemeet_events', (object) array_merge([
            'googlemeetid' => $this->gm->id,
            'eventdate' => $eventdate,
            'duration' => self::DURATION,
            'timemodified' => $eventdate,
            'autosynced' => 0,
            'syncattempts' => 0,
            'nextsyncattempt' => 0,
            'noreconotified' => 0,
        ], $fields));
    }

    /**
     * Run one auto-sync tick and return its mtrace output.
     *
     * @return string
     */
    private function tick(): string {
        ob_start();
        $this->task->execute();
        return (string) ob_get_clean();
    }

    /**
     * Load an event row.
     *
     * @param int $id
     * @return \stdClass
     */
    private function event(int $id): \stdClass {
        global $DB;
        return $DB->get_record('googlemeet_events', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * A session whose first due time is $hoursago hours ago (autosynchours = 4).
     *
     * @param int $hoursago
     * @return int Session start.
     */
    private function start_due_hours_ago(int $hoursago): int {
        return time() - $hoursago * HOURSECS - self::DURATION - 4 * HOURSECS;
    }

    public function test_manual_reset_does_not_reopen_old_sessions_and_sends_nothing(): void {
        $now = time();
        $old = [];
        foreach ([7, 14, 21, 28, 35] as $days) {
            $old[] = $this->add_event($now - $days * DAYSECS,
                ['autosynced' => $now - ($days - 3) * DAYSECS, 'syncattempts' => 3]);
        }
        // A session given up on but still inside its window (first due 10h ago) is still reopened.
        $recent = $this->add_event($this->start_due_hours_ago(10), ['autosynced' => $now - HOURSECS, 'syncattempts' => 3]);

        // What the manual sync button does: log the run, then reset.
        sync_log::start((int) $this->gm->id, sync_log::KIND_MANUAL);
        $this->assertSame(1, googlemeet_reset_exhausted_autosync_events((int) $this->gm->id));
        foreach ($old as $id) {
            $event = $this->event($id);
            $this->assertNotEquals(0, (int) $event->autosynced, 'old session must stay closed');
            $this->assertSame(3, (int) $event->syncattempts);
        }
        $this->assertSame(0, (int) $this->event($recent)->autosynced);

        $sink = $this->redirectMessages();
        $this->tick();
        // The reopened session is past its notice point, but the teacher just synced manually.
        $this->assertCount(0, $sink->get_messages());
        // The reopened in-window session is simply retried.
        $this->assertSame(0, (int) $this->event($recent)->autosynced);
        $this->assertSame(1, (int) $this->event($recent)->syncattempts);
        foreach ($old as $id) {
            $this->assertSame(0, (int) $this->event($id)->noreconotified);
        }
    }

    public function test_reset_window_boundary(): void {
        $now = time();
        $inside = $this->add_event($this->start_due_hours_ago(47), ['autosynced' => $now, 'syncattempts' => 3]);
        $outside = $this->add_event($this->start_due_hours_ago(49), ['autosynced' => $now, 'syncattempts' => 3]);
        $notified = $this->add_event($this->start_due_hours_ago(5),
            ['autosynced' => $now, 'syncattempts' => 3, 'noreconotified' => $now]);

        $this->assertSame(1, googlemeet_reset_exhausted_autosync_events((int) $this->gm->id, $now));
        $this->assertSame(0, (int) $this->event($inside)->autosynced);
        $this->assertSame($now, (int) $this->event($outside)->autosynced);
        $this->assertSame($now, (int) $this->event($notified)->autosynced);
    }

    public function test_session_with_recording_already_imported_closes_as_success_without_alert(): void {
        global $DB;
        // Inside the window, still retrying (retry path)...
        $inwindow = $this->add_event($this->start_due_hours_ago(10), ['syncattempts' => 2]);
        $DB->insert_record('googlemeet_recordings', self::recording_row((int) $this->gm->id,
            (int) $this->event($inwindow)->eventdate + self::DURATION + 30 * MINSECS));
        // ...and past the window (exhausted path): the teacher had imported it manually.
        $exhausted = $this->add_event($this->start_due_hours_ago(80), ['syncattempts' => 20]);
        $DB->insert_record('googlemeet_recordings', self::recording_row((int) $this->gm->id,
            (int) $this->event($exhausted)->eventdate + self::DURATION + 3 * HOURSECS));

        $sink = $this->redirectMessages();
        $output = $this->tick(); // The sync itself imports nothing new.

        $this->assertCount(0, $sink->get_messages());
        foreach ([$inwindow, $exhausted] as $id) {
            $event = $this->event($id);
            $this->assertNotEquals(0, (int) $event->autosynced);
            $this->assertSame(0, (int) $event->noreconotified);
        }
        $this->assertStringContainsString('recording already in Moodle for this session', $output);
        $this->assertStringContainsString('outcome=success', $output);
    }

    public function test_deleted_or_other_session_recording_does_not_count(): void {
        global $DB;
        $eventdate = $this->start_due_hours_ago(7);
        $id = $this->add_event($eventdate, ['syncattempts' => 2]);
        // Trashed recording of this session, and a live one from a week earlier: neither counts.
        $row = self::recording_row((int) $this->gm->id, $eventdate + self::DURATION + HOURSECS);
        $row->deleted = 1;
        $DB->insert_record('googlemeet_recordings', $row);
        $DB->insert_record('googlemeet_recordings', self::recording_row((int) $this->gm->id, $eventdate - 7 * DAYSECS));

        $this->assertFalse(autosync_policy::session_has_recording((int) $this->gm->id, $eventdate, self::DURATION));
        $sink = $this->redirectMessages();
        $this->tick();
        $this->assertCount(2, $sink->get_messages());
        $this->assertNotEquals(0, (int) $this->event($id)->noreconotified);
    }

    public function test_recording_span_is_capped_at_next_session(): void {
        $first = $this->start_due_hours_ago(100);
        $this->add_event($first);
        $this->add_event($first + 8 * HOURSECS); // Same-day second session.

        [$from, $to] = autosync_policy::recording_span((int) $this->gm->id, $first, self::DURATION);
        $this->assertSame($first - HOURSECS, $from);
        $this->assertSame($first + 8 * HOURSECS - 1, $to);

        // Last session: the full 12h grace after its end.
        [, $to] = autosync_policy::recording_span((int) $this->gm->id, $first + 8 * HOURSECS, self::DURATION);
        $this->assertSame($first + 8 * HOURSECS + self::DURATION + 12 * HOURSECS, $to);
    }

    /**
     * Assert the messages went exactly once to each fixture teacher (and never to the admin).
     *
     * @param array $messages
     */
    private function assert_one_per_teacher(array $messages): void {
        $recipients = array_map(fn($m) => (int) $m->useridto, $messages);
        sort($recipients);
        $expected = array_map(fn($u) => (int) $u->id, $this->teachers);
        sort($expected);
        $this->assertSame($expected, $recipients, 'exactly one message per teacher');
        $this->assertNotContains((int) get_admin()->id, $recipients);
        $this->assertEquals('autosyncfailed', $messages[0]->eventtype);
    }

    public function test_no_notice_before_the_notice_point_and_retry_capped_to_it(): void {
        // First due 4h ago: notice point in 2h, retry interval 3h.
        $eventdate = $this->start_due_hours_ago(4);
        $id = $this->add_event($eventdate, ['syncattempts' => 1]);

        $sink = $this->redirectMessages();
        $this->tick();

        $this->assertCount(0, $sink->get_messages());
        $event = $this->event($id);
        $this->assertSame(0, (int) $event->noreconotified);
        $this->assertSame(0, (int) $event->autosynced);
        $noticeat = autosync_policy::first_due($eventdate, self::DURATION, 4) + autosync_policy::NOTICE_DELAY_SECONDS;
        $this->assertSame($noticeat, (int) $event->nextsyncattempt, 'the next retry is brought forward to the notice point');
    }

    public function test_notice_at_six_hours_once_per_teacher_retries_continue_and_never_again(): void {
        global $DB;
        $eventdate = $this->start_due_hours_ago(7);
        $id = $this->add_event($eventdate, ['syncattempts' => 2]);

        $sink = $this->redirectMessages();
        $this->tick();
        $this->assert_one_per_teacher($sink->get_messages());
        $event = $this->event($id);
        $this->assertNotEquals(0, (int) $event->noreconotified);
        // Not given up: auto-sync keeps looking until the 48h window ends.
        $this->assertSame(0, (int) $event->autosynced);
        $this->assertSame(3, (int) $event->syncattempts);
        $sink->clear();

        // Next retries (and a manual-sync reset) inside the window: no second notice.
        $this->assertSame(0, googlemeet_reset_exhausted_autosync_events((int) $this->gm->id));
        $DB->set_field('googlemeet_events', 'nextsyncattempt', 0, ['id' => $id]);
        $this->tick();
        $this->assertCount(0, $sink->get_messages());

        // Window over: the session is given up on, still without a second notice.
        $DB->update_record('googlemeet_events', (object) [
            'id' => $id, 'eventdate' => $this->start_due_hours_ago(49), 'nextsyncattempt' => 0,
        ]);
        $this->tick();
        $this->assertCount(0, $sink->get_messages());
        $this->assertNotEquals(0, (int) $this->event($id)->autosynced);
    }

    public function test_manual_sync_since_session_end_suppresses_notice_whatever_its_result(): void {
        global $DB;
        $eventdate = $this->start_due_hours_ago(7);
        $id = $this->add_event($eventdate, ['syncattempts' => 2]);
        // Teacher synced right after the class (before the auto-sync time) and found nothing.
        $logid = sync_log::start((int) $this->gm->id, sync_log::KIND_MANUAL, sync_log::STATUS_RUNNING,
            $eventdate + self::DURATION + 10 * MINSECS);
        sync_log::finish($logid, sync_log::STATUS_SUCCESS, ['inserted' => 0, 'found' => 0]);

        $sink = $this->redirectMessages();
        $output = $this->tick();

        $this->assertCount(0, $sink->get_messages());
        $this->assertStringContainsString('manual sync since the session ended', $output);
        // Decided once: no notice later either, even after the window ends.
        $this->assertNotEquals(0, (int) $this->event($id)->noreconotified);
        $DB->update_record('googlemeet_events', (object) [
            'id' => $id, 'eventdate' => $this->start_due_hours_ago(49), 'nextsyncattempt' => 0,
        ]);
        $this->tick();
        $this->assertCount(0, $sink->get_messages());
    }

    public function test_manual_sync_before_session_end_or_auto_sync_log_does_not_count(): void {
        $eventdate = $this->start_due_hours_ago(7);
        $this->add_event($eventdate, ['syncattempts' => 2]);
        // A manual sync before the session ended, and auto-sync runs: neither suppresses the notice.
        sync_log::start((int) $this->gm->id, sync_log::KIND_MANUAL, sync_log::STATUS_RUNNING, $eventdate - HOURSECS);
        sync_log::start((int) $this->gm->id, sync_log::KIND_AUTO, sync_log::STATUS_RUNNING,
            $eventdate + self::DURATION + HOURSECS);

        $sink = $this->redirectMessages();
        $this->tick();
        $this->assert_one_per_teacher($sink->get_messages());
    }

    public function test_activity_with_autosync_hours_zero_never_notifies(): void {
        global $DB;
        $DB->set_field('googlemeet', 'autosynchours', 0, ['id' => $this->gm->id]);
        $id = $this->add_event(time() - 10 * HOURSECS, ['syncattempts' => 2]);

        $sink = $this->redirectMessages();
        $this->tick();

        $this->assertCount(0, $sink->get_messages());
        $this->assertSame(0, $this->task->fake->syncs, 'auto-sync does not run for autosynchours = 0');
        $this->assertSame(0, (int) $this->event($id)->noreconotified);
    }

    public function test_notice_disabled_by_setting_marks_session_so_reenabling_does_not_backfill(): void {
        global $DB;
        set_config('autosyncfailed_enabled', 0, 'googlemeet');
        $id = $this->add_event($this->start_due_hours_ago(7), ['syncattempts' => 2]);

        $sink = $this->redirectMessages();
        $output = $this->tick();
        $this->assertCount(0, $sink->get_messages());
        $this->assertStringContainsString('disabled in the site settings', $output);
        $this->assertNotEquals(0, (int) $this->event($id)->noreconotified);

        set_config('autosyncfailed_enabled', 1, 'googlemeet');
        $DB->set_field('googlemeet_events', 'nextsyncattempt', 0, ['id' => $id]);
        $this->tick();
        $this->assertCount(0, $sink->get_messages());
    }

    public function test_session_first_evaluated_outside_window_closes_without_alert(): void {
        // As left by the pre-3.0.3 reset: reopened with syncattempts = 0, long past its window.
        $id = $this->add_event(time() - 21 * DAYSECS);

        $sink = $this->redirectMessages();
        $output = $this->tick();

        $this->assertCount(0, $sink->get_messages());
        $this->assertNotEquals(0, (int) $this->event($id)->autosynced);
        $this->assertNotEquals(0, (int) $this->event($id)->noreconotified);
        $this->assertStringContainsString('closed without notice', $output);
    }

    public function test_late_recording_within_window_is_still_imported(): void {
        global $DB;
        $eventdate = $this->start_due_hours_ago(30);
        $id = $this->add_event($eventdate, ['syncattempts' => 9]);
        // Drive publishes the recording late (end + 20h), still inside the 48h window.
        $this->task->fake->pending = [$eventdate + self::DURATION + 20 * HOURSECS];

        $sink = $this->redirectMessages();
        $this->tick();

        $this->assertSame(1, $this->task->fake->syncs);
        $this->assertSame(1, $DB->count_records('googlemeet_recordings', ['googlemeetid' => $this->gm->id, 'deleted' => 0]));
        $this->assertNotEquals(0, (int) $this->event($id)->autosynced);
        $this->assertSame(0, (int) $this->event($id)->noreconotified);
        $this->assertCount(0, $sink->get_messages());
    }

    public function test_upgrade_migration_marks_only_past_sessions(): void {
        $now = time();
        $closedpast = $this->add_event($this->start_due_hours_ago(5), ['autosynced' => $now - HOURSECS, 'syncattempts' => 1]);
        $closedold = $this->add_event($now - 30 * DAYSECS, ['autosynced' => $now - 20 * DAYSECS, 'syncattempts' => 3]);
        $openold = $this->add_event($now - 30 * DAYSECS); // Reopened by the old reset.
        $openwindow = $this->add_event($this->start_due_hours_ago(10), ['syncattempts' => 2]);
        $future = $this->add_event($now + DAYSECS);
        $already = $this->add_event($now - 40 * DAYSECS, ['autosynced' => $now, 'noreconotified' => 12345]);

        $this->assertSame(3, googlemeet_upgrade_mark_past_autosync_sessions($now));

        foreach ([$closedpast, $closedold, $openold] as $id) {
            $this->assertSame($now, (int) $this->event($id)->noreconotified);
        }
        foreach ([$openwindow, $future] as $id) {
            $this->assertSame(0, (int) $this->event($id)->noreconotified);
        }
        $this->assertSame(12345, (int) $this->event($already)->noreconotified);
        // Nothing else touched.
        $this->assertSame(0, (int) $this->event($openold)->autosynced);
        $this->assertSame(2, (int) $this->event($openwindow)->syncattempts);
    }
}

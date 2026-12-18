<?php
namespace mod_googlemeet;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/googlemeet/lib.php');
require_once($CFG->dirroot . '/mod/googlemeet/locallib.php');

/**
 * Tests for the abandoned-recurrence detector + alert task.
 *
 * @package     mod_googlemeet
 * @category    test
 * @copyright   2026 PreparaOposiciones
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class stale_recurrence_test extends \advanced_testcase {

    /** Insert a googlemeet_events row. */
    private function add_event(int $gmid, int $eventdate): void {
        global $DB;
        $DB->insert_record('googlemeet_events', (object) [
            'googlemeetid' => $gmid,
            'eventdate' => $eventdate,
            'duration' => 7200,
            'timemodified' => $eventdate,
            'autosynced' => 0,
            'syncattempts' => 0,
        ]);
    }

    /** Insert a googlemeet_recordings row. */
    private function add_recording(int $gmid, int $createdtime, int $deleted = 0): void {
        global $DB;
        $DB->insert_record('googlemeet_recordings', (object) [
            'googlemeetid' => $gmid,
            'recordingid' => 'rec-' . $gmid . '-' . $createdtime,
            'name' => 'Recording',
            'createdtime' => $createdtime,
            'duration' => '1:00:00',
            'webviewlink' => 'https://drive.google.com/file/d/x/view',
            'transcripttext' => '',
            'transcriptfileid' => '',
            'notestext' => '',
            'notesdocid' => '',
            'visible' => 1,
            'deleted' => $deleted,
            'timedeleted' => 0,
            'timemodified' => $createdtime,
        ]);
    }

    /** Create a googlemeet module and return its instance record (has ->id and ->cmid). */
    private function make_module(): \stdClass {
        // add_instance() mirrors the session into the core calendar (calendar_event::create),
        // which requires a user with calendar-manage capability; run as admin in tests.
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        return $this->getDataGenerator()->create_module('googlemeet', ['course' => $course->id]);
    }

    public function test_detects_abandoned_recurrence(): void {
        $this->resetAfterTest();
        $now = 1800000000;
        $gm = $this->make_module();
        $this->add_event($gm->id, $now + DAYSECS);          // future session
        $this->add_recording($gm->id, $now - 30 * DAYSECS); // last recording 30d ago

        $stale = googlemeet_get_stale_recurrences(3, $now);

        $this->assertCount(1, $stale);
        $this->assertEquals($gm->id, $stale[0]->id);
        $this->assertEquals($gm->cmid, $stale[0]->cmid);
        $this->assertEquals(1, (int) $stale[0]->futurecount);
        // The alert recipient resolution needs the creator email in the result row.
        $this->assertObjectHasProperty('creatoremail', $stale[0]);
    }

    public function test_ignores_recent_recording(): void {
        $this->resetAfterTest();
        $now = 1800000000;
        $gm = $this->make_module();
        $this->add_event($gm->id, $now + DAYSECS);
        $this->add_recording($gm->id, $now - 5 * DAYSECS); // recent
        $this->assertCount(0, googlemeet_get_stale_recurrences(3, $now));
    }

    public function test_ignores_when_no_future_sessions(): void {
        $this->resetAfterTest();
        $now = 1800000000;
        $gm = $this->make_module();
        $this->add_event($gm->id, $now - 10 * DAYSECS); // only past
        $this->add_recording($gm->id, $now - 60 * DAYSECS);
        $this->assertCount(0, googlemeet_get_stale_recurrences(3, $now));
    }

    public function test_ignores_when_never_recorded(): void {
        $this->resetAfterTest();
        $now = 1800000000;
        $gm = $this->make_module();
        $this->add_event($gm->id, $now + DAYSECS);
        // no recordings at all
        $this->assertCount(0, googlemeet_get_stale_recurrences(3, $now));
    }

    public function test_ignores_when_only_deleted_recordings(): void {
        $this->resetAfterTest();
        $now = 1800000000;
        $gm = $this->make_module();
        $this->add_event($gm->id, $now + DAYSECS);
        $this->add_recording($gm->id, $now - 60 * DAYSECS, 1); // deleted
        $this->assertCount(0, googlemeet_get_stale_recurrences(3, $now));
    }

    /**
     * Build a stale-recurrence info row for googlemeet_send_stale_alert() pointing at a real
     * module, so recipient resolution can check capabilities in its context.
     */
    private function make_stale_info(\stdClass $gm, ?string $creatoremail = null): \stdClass {
        return (object) [
            'id' => $gm->id,
            'name' => 'Live classes',
            'course' => $gm->course,
            'coursename' => 'Test course',
            'cmid' => $gm->cmid,
            'creatoremail' => $creatoremail,
            'lastrecording' => 1795000000,
            'futurecount' => 3,
        ];
    }

    /** Enrol a new user in the module's course with the given role. */
    private function enrol(\stdClass $gm, string $role, array $userrecord = []): \stdClass {
        return $this->getDataGenerator()->create_and_enrol(get_course($gm->course), $role, $userrecord);
    }

    /** Assert that no message in the list went to any site admin. */
    private function assert_no_admin_recipient(array $messages): void {
        $adminids = array_keys(get_admins());
        foreach ($messages as $message) {
            $this->assertNotContains((int) $message->useridto, array_map('intval', $adminids));
        }
    }

    /** Ids of the recipients of a list of messages, sorted. */
    private function recipient_ids(array $messages): array {
        $ids = array_map(fn($m) => (int) $m->useridto, $messages);
        sort($ids);
        return $ids;
    }

    public function test_send_stale_alert_notifies_valid_creator_only(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gm = $this->make_module();
        $owner = $this->enrol($gm, 'editingteacher', ['email' => 'owner@example.com']);
        $this->enrol($gm, 'editingteacher'); // A colleague: not alerted when the creator is valid.

        $sink = $this->redirectMessages();
        $count = googlemeet_send_stale_alert($this->make_stale_info($gm, 'owner@example.com'));

        $messages = $sink->get_messages();
        $this->assertSame(1, $count);
        $this->assertCount(1, $messages);
        $this->assertEquals($owner->id, $messages[0]->useridto);
        $this->assertEquals('mod_googlemeet', $messages[0]->component);
        $this->assertEquals('stalerecurrence', $messages[0]->eventtype);
        $this->assertStringContainsString('Live classes', $messages[0]->subject);
        $this->assertStringContainsString('update=' . $gm->cmid, $messages[0]->fullmessagehtml);
    }

    public function test_send_stale_alert_creator_email_match_is_case_insensitive(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gm = $this->make_module();
        $owner = $this->enrol($gm, 'editingteacher', ['email' => 'owner@example.com']);

        $sink = $this->redirectMessages();
        $this->assertSame(1, googlemeet_send_stale_alert($this->make_stale_info($gm, 'Owner@Example.COM')));
        $this->assertEquals([(int) $owner->id], $this->recipient_ids($sink->get_messages()));
    }

    public function test_send_stale_alert_duplicate_emails_pick_the_one_who_can_edit(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gm = $this->make_module();
        // Same email twice: the older account is a student, the newer one the editing teacher.
        $this->enrol($gm, 'student', ['email' => 'dup@example.com']);
        $teacher = $this->enrol($gm, 'editingteacher', ['email' => 'dup@example.com']);

        $sink = $this->redirectMessages();
        $this->assertSame(1, googlemeet_send_stale_alert($this->make_stale_info($gm, 'dup@example.com')));
        $this->assertEquals([(int) $teacher->id], $this->recipient_ids($sink->get_messages()));
        // No "more than one record" debugging from a bare get_record().
        $this->assertDebuggingNotCalled();
    }

    public function test_send_stale_alert_suspended_or_deleted_creator_goes_to_course_teachers(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gm = $this->make_module();
        $suspended = $this->enrol($gm, 'editingteacher', ['email' => 'suspended@example.com']);
        $DB->set_field('user', 'suspended', 1, ['id' => $suspended->id]);
        $deleted = $this->enrol($gm, 'editingteacher', ['email' => 'deleted@example.com']);
        $DB->set_field('user', 'deleted', 1, ['id' => $deleted->id]);
        $t1 = $this->enrol($gm, 'editingteacher');
        $t2 = $this->enrol($gm, 'editingteacher');
        $this->enrol($gm, 'teacher'); // Non-editing teacher: cannot edit the activity.
        $this->enrol($gm, 'student');

        $expected = [(int) $t1->id, (int) $t2->id];
        sort($expected);

        foreach (['suspended@example.com', 'deleted@example.com'] as $email) {
            $sink = $this->redirectMessages();
            $this->assertSame(2, googlemeet_send_stale_alert($this->make_stale_info($gm, $email)));
            $messages = $sink->get_messages();
            $this->assertEquals($expected, $this->recipient_ids($messages), $email);
            $this->assert_no_admin_recipient($messages);
            $sink->close();
        }
    }

    public function test_send_stale_alert_creator_without_permission_goes_to_course_teachers(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gm = $this->make_module();
        // Active account, but only a student here (e.g. a former teacher now unenrolled/demoted).
        $this->enrol($gm, 'student', ['email' => 'former@example.com']);
        // Active account not enrolled in this course at all.
        $this->getDataGenerator()->create_user(['email' => 'outsider@example.com']);
        $teacher = $this->enrol($gm, 'editingteacher');

        foreach (['former@example.com', 'outsider@example.com', 'ghost@example.com', null] as $email) {
            $sink = $this->redirectMessages();
            $this->assertSame(1, googlemeet_send_stale_alert($this->make_stale_info($gm, $email)));
            $this->assertEquals([(int) $teacher->id], $this->recipient_ids($sink->get_messages()));
            $sink->close();
        }
    }

    public function test_send_stale_alert_skips_inactive_teachers(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gm = $this->make_module();
        // Suspended account and suspended enrolment: neither counts as someone who can fix it.
        $suspendeduser = $this->enrol($gm, 'editingteacher');
        $DB->set_field('user', 'suspended', 1, ['id' => $suspendeduser->id]);
        $suspendedenrol = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($suspendedenrol->id, $gm->course, 'editingteacher',
            'manual', 0, 0, ENROL_USER_SUSPENDED);

        $sink = $this->redirectMessages();
        $this->assertSame(0, googlemeet_send_stale_alert($this->make_stale_info($gm, 'ghost@example.com')));
        $this->assertCount(0, $sink->get_messages());
    }

    public function test_send_stale_alert_nobody_sends_nothing_and_never_admins(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gm = $this->make_module();
        $this->enrol($gm, 'student');
        $admin = get_admin();

        $sink = $this->redirectMessages();
        // Unknown creator, no teacher: nothing at all — admins are not a fallback.
        $this->assertSame(0, googlemeet_send_stale_alert($this->make_stale_info($gm, 'ghost@example.com')));
        $this->assertSame(0, googlemeet_send_stale_alert($this->make_stale_info($gm)));
        // Even when the creator email is the (non-enrolled) admin's, the admin bypass does not count.
        $this->assertSame(0, googlemeet_send_stale_alert($this->make_stale_info($gm, $admin->email)));
        $this->assertCount(0, $sink->get_messages());
    }

    public function test_send_stale_alert_missing_module_sends_nothing(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gm = $this->make_module();
        $info = $this->make_stale_info($gm);
        $info->cmid = 999999;

        $sink = $this->redirectMessages();
        $this->assertSame(0, googlemeet_send_stale_alert($info));
        $this->assertCount(0, $sink->get_messages());
    }

    /** Run the scheduled task and return its mtrace output. */
    private function run_task(): string {
        $task = new \mod_googlemeet\task\check_stale_recurrence();
        ob_start();
        $task->execute();
        return (string) ob_get_clean();
    }

    /** Create a stale module with one enrolled editing teacher; returns [module, teacher]. */
    private function make_stale_module_with_teacher(): array {
        $gm = $this->make_module();
        $teacher = $this->enrol($gm, 'editingteacher');
        $this->add_event($gm->id, time() + DAYSECS);
        $this->add_recording($gm->id, time() - 40 * DAYSECS);
        return [$gm, $teacher];
    }

    public function test_task_notifies_once_then_respects_renotify(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();

        set_config('stalerecurrence_enabled', 1, 'googlemeet');
        set_config('stalerecurrence_weeks', 3, 'googlemeet');
        set_config('stalerecurrence_renotifydays', 28, 'googlemeet');

        [$gm, $teacher] = $this->make_stale_module_with_teacher();

        // First run: notifies the course teacher once (never the admin) and records state.
        $sink = $this->redirectMessages();
        $this->run_task();
        $messages = $sink->get_messages();
        $this->assertEquals([(int) $teacher->id], $this->recipient_ids($messages));
        $this->assert_no_admin_recipient($messages);
        $this->assertNotEmpty(get_config('googlemeet', 'stalealert_' . $gm->id));
        $sink->close();

        // Second run (within renotify window): no new message.
        $sink = $this->redirectMessages();
        $this->run_task();
        $this->assertCount(0, $sink->get_messages());
        $sink->close();

        // Age the last-alert timestamp beyond the renotify window: notifies again.
        set_config('stalealert_' . $gm->id, time() - 40 * DAYSECS, 'googlemeet');
        $sink = $this->redirectMessages();
        $this->run_task();
        $this->assertEquals([(int) $teacher->id], $this->recipient_ids($sink->get_messages()));
        $sink->close();
    }

    public function test_task_without_recipients_sends_nothing_but_marks_state(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();

        set_config('stalerecurrence_enabled', 1, 'googlemeet');
        set_config('stalerecurrence_weeks', 3, 'googlemeet');
        set_config('stalerecurrence_renotifydays', 28, 'googlemeet');

        // Stale activity whose course has no teacher (admin created it but is not enrolled).
        $gm = $this->make_module();
        $this->add_event($gm->id, time() + DAYSECS);
        $this->add_recording($gm->id, time() - 40 * DAYSECS);

        $sink = $this->redirectMessages();
        $output = $this->run_task();
        $this->assertCount(0, $sink->get_messages());
        $this->assertStringContainsString("stale {$gm->id}: no recipients", $output);
        $this->assertStringContainsString('0 notified, 1 without recipients', $output);
        // State is marked anyway so the re-notify window applies (see the task's comment).
        $this->assertNotEmpty(get_config('googlemeet', 'stalealert_' . $gm->id));
        $sink->close();

        // A teacher enrolled inside the window is not alerted yet...
        $teacher = $this->enrol($gm, 'editingteacher');
        $sink = $this->redirectMessages();
        $this->run_task();
        $this->assertCount(0, $sink->get_messages());
        $sink->close();

        // ...but is at the next window.
        set_config('stalealert_' . $gm->id, time() - 40 * DAYSECS, 'googlemeet');
        $sink = $this->redirectMessages();
        $this->run_task();
        $this->assertEquals([(int) $teacher->id], $this->recipient_ids($sink->get_messages()));
        $sink->close();
    }

    public function test_task_clears_state_when_no_longer_stale(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();

        set_config('stalerecurrence_enabled', 1, 'googlemeet');
        set_config('stalerecurrence_weeks', 3, 'googlemeet');
        set_config('stalerecurrence_renotifydays', 28, 'googlemeet');

        $gm = $this->make_module();
        $eventid = $DB->insert_record('googlemeet_events', (object) [
            'googlemeetid' => $gm->id, 'eventdate' => time() + DAYSECS,
            'duration' => 7200, 'timemodified' => time(), 'autosynced' => 0, 'syncattempts' => 0,
        ]);
        $this->add_recording($gm->id, time() - 40 * DAYSECS);

        $this->run_task();
        $this->assertNotEmpty(get_config('googlemeet', 'stalealert_' . $gm->id));

        // Remove the future session → no longer stale. Hysteresis (3.0.0): the alert state
        // survives the first non-stale run (recovery marker armed) and is cleared only on
        // the second consecutive non-stale run.
        $DB->delete_records('googlemeet_events', ['id' => $eventid]);
        $this->run_task();
        $this->assertNotEmpty(get_config('googlemeet', 'stalealert_' . $gm->id));
        $this->assertNotEmpty(get_config('googlemeet', 'stalerecovered_' . $gm->id));

        $this->run_task();
        $this->assertFalse(get_config('googlemeet', 'stalealert_' . $gm->id));
        $this->assertFalse(get_config('googlemeet', 'stalerecovered_' . $gm->id));
    }

    public function test_task_flicker_back_to_stale_does_not_realert_immediately(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();

        set_config('stalerecurrence_enabled', 1, 'googlemeet');
        set_config('stalerecurrence_weeks', 3, 'googlemeet');
        set_config('stalerecurrence_renotifydays', 28, 'googlemeet');

        $gm = $this->make_module();
        $this->enrol($gm, 'editingteacher');
        $eventid = $DB->insert_record('googlemeet_events', (object) [
            'googlemeetid' => $gm->id, 'eventdate' => time() + DAYSECS,
            'duration' => 7200, 'timemodified' => time(), 'autosynced' => 0, 'syncattempts' => 0,
        ]);
        $this->add_recording($gm->id, time() - 40 * DAYSECS);

        $sink = $this->redirectMessages();
        $this->run_task(); // Stale: first alert.
        $this->assertCount(1, $sink->get_messages());
        $sink->clear();

        // One non-stale run arms the recovery marker (no re-arm yet).
        $DB->delete_records('googlemeet_events', ['id' => $eventid]);
        $this->run_task();
        $this->assertNotEmpty(get_config('googlemeet', 'stalerecovered_' . $gm->id));

        // Stale again a week later: the flicker drops the recovery marker but the existing
        // alert is still inside the re-notify window, so no new alert goes out.
        $this->add_event($gm->id, time() + DAYSECS);
        $this->run_task();
        $this->assertCount(0, $sink->get_messages());
        $this->assertFalse(get_config('googlemeet', 'stalerecovered_' . $gm->id));
    }

    public function test_task_noop_when_disabled(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        set_config('stalerecurrence_enabled', 0, 'googlemeet');

        $this->make_stale_module_with_teacher();

        $sink = $this->redirectMessages();
        $this->run_task();
        $this->assertCount(0, $sink->get_messages());
    }

    public function test_task_disabled_by_default_when_unset(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        // Never stored (get_config() returns false): off by default since 3.0.3.
        unset_config('stalerecurrence_enabled', 'googlemeet');
        set_config('stalerecurrence_weeks', 3, 'googlemeet');
        set_config('stalerecurrence_renotifydays', 28, 'googlemeet');

        [$gm] = $this->make_stale_module_with_teacher();

        $sink = $this->redirectMessages();
        $this->run_task();
        $this->assertCount(0, $sink->get_messages());
        $this->assertFalse(get_config('googlemeet', 'stalealert_' . $gm->id));
    }

    public function test_settings_default_is_disabled(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        unset_config('stalerecurrence_enabled', 'googlemeet');

        // What an install/upgrade writes for a setting that was never stored.
        admin_apply_default_settings(null, false);

        $this->assertSame('0', get_config('googlemeet', 'stalerecurrence_enabled'));
    }
}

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

use mod_googlemeet\task\process_autosync;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the "auto-sync gave up without a recording" teacher alert (QA-03).
 *
 * Since 3.0.2 the alert never falls back to the site admins: without an active teacher
 * who can sync the activity, nothing is sent.
 *
 * @package     mod_googlemeet
 * @category    test
 * @copyright   2026 PreparaOposiciones
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(process_autosync::class)]
final class autosync_alert_test extends \advanced_testcase {

    /** Create a googlemeet module (as admin, who is NOT enrolled) and return its instance record. */
    private function make_module(): \stdClass {
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        return $this->getDataGenerator()->create_module('googlemeet', ['course' => $course->id]);
    }

    /** Call notify_no_recording() and return [result, mtrace output]. */
    private function notify(\stdClass $gm): array {
        $event = (object) ['eventid' => 1, 'eventdate' => time() - 4 * DAYSECS];
        ob_start();
        $result = process_autosync::notify_no_recording($gm, $event, 5);
        return [$result, (string) ob_get_clean()];
    }

    public function test_no_teacher_sends_nothing_and_never_admins(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gm = $this->make_module();
        $this->getDataGenerator()->create_and_enrol(get_course($gm->course), 'student');
        $this->getDataGenerator()->create_and_enrol(get_course($gm->course), 'teacher'); // Non-editing.

        $sink = $this->redirectMessages();
        [$result, $output] = $this->notify($gm);

        $this->assertSame(0, $result);
        $this->assertCount(0, $sink->get_messages());
        $this->assertStringContainsString('no recipients', $output);
    }

    public function test_inactive_teachers_do_not_count(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gm = $this->make_module();
        $suspended = $this->getDataGenerator()->create_and_enrol(get_course($gm->course), 'editingteacher');
        $DB->set_field('user', 'suspended', 1, ['id' => $suspended->id]);
        $enrolsuspended = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($enrolsuspended->id, $gm->course, 'editingteacher',
            'manual', 0, 0, ENROL_USER_SUSPENDED);

        $sink = $this->redirectMessages();
        [$result] = $this->notify($gm);

        $this->assertSame(0, $result);
        $this->assertCount(0, $sink->get_messages());
    }

    public function test_disabled_setting_sends_nothing_unset_counts_as_enabled(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gm = $this->make_module();
        $this->getDataGenerator()->create_and_enrol(get_course($gm->course), 'editingteacher');
        $sink = $this->redirectMessages();

        set_config('autosyncfailed_enabled', 0, 'googlemeet');
        [$result, $output] = $this->notify($gm);
        $this->assertSame(0, $result);
        $this->assertCount(0, $sink->get_messages());
        $this->assertStringContainsString('disabled in the site settings', $output);

        unset_config('autosyncfailed_enabled', 'googlemeet');
        $this->assertTrue(process_autosync::no_recording_alert_enabled());
        [$result] = $this->notify($gm);
        $this->assertSame(1, $result);
        $this->assertCount(1, $sink->get_messages());
    }

    public function test_message_says_when_and_how_long_autosync_keeps_checking(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gm = $this->make_module();
        $this->getDataGenerator()->create_and_enrol(get_course($gm->course), 'editingteacher');

        $sink = $this->redirectMessages();
        $this->notify($gm);
        $body = $sink->get_messages()[0]->fullmessage;
        $this->assertStringContainsString('6 hours', $body);
        $this->assertStringContainsString('48 hours', $body);
    }

    public function test_active_teacher_is_alerted_admin_is_not(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gm = $this->make_module();
        $teacher = $this->getDataGenerator()->create_and_enrol(get_course($gm->course), 'editingteacher');

        $sink = $this->redirectMessages();
        [$result] = $this->notify($gm);

        $messages = $sink->get_messages();
        $this->assertSame(1, $result);
        $this->assertCount(1, $messages);
        $this->assertEquals($teacher->id, $messages[0]->useridto);
        $this->assertEquals('autosyncfailed', $messages[0]->eventtype);
        $this->assertNotEquals(get_admin()->id, $messages[0]->useridto);
    }
}

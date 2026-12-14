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
require_once($CFG->libdir . '/adminlib.php');

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Effective recording link access mode (production 2.29.5 default, ported in 3.0.2).
 *
 * 'domain' is the site default: a site that never stored 'recordinglinkaccess' must get
 * 'domain', never the legacy 'makerecordingspublic' behaviour; a stored value always wins.
 *
 * @package     mod_googlemeet
 * @category    test
 * @copyright   2026 PreparaOposiciones
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(client::class)]
final class recording_link_access_test extends \advanced_testcase {

    public function test_unsaved_setting_resolves_to_domain(): void {
        $this->resetAfterTest();
        unset_config('recordinglinkaccess', 'googlemeet');
        $this->assertFalse(get_config('googlemeet', 'recordinglinkaccess'));

        // Whatever the legacy switch says, it is not honoured when nothing was stored.
        foreach ([0, 1] as $legacy) {
            set_config('makerecordingspublic', $legacy, 'googlemeet');
            $this->assertSame('domain', client::recording_link_access());
        }
        unset_config('makerecordingspublic', 'googlemeet');
        $this->assertSame('domain', client::recording_link_access());
    }

    public function test_explicitly_stored_values_are_respected(): void {
        $this->resetAfterTest();
        set_config('makerecordingspublic', 1, 'googlemeet');

        foreach (['private', 'anyone', 'domain'] as $mode) {
            set_config('recordinglinkaccess', $mode, 'googlemeet');
            $this->assertSame($mode, client::recording_link_access());
        }

        // Explicitly stored "Automatic (previous setting)": the legacy switch is honoured.
        set_config('recordinglinkaccess', '', 'googlemeet');
        $this->assertSame('anyone', client::recording_link_access());
        set_config('makerecordingspublic', 0, 'googlemeet');
        $this->assertSame('private', client::recording_link_access());
    }

    public function test_settings_default_is_domain_and_applied_on_upgrade(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        unset_config('recordinglinkaccess', 'googlemeet');

        // What the upgrade does for settings that were never stored (CLI upgrade / install).
        admin_apply_default_settings(null, false);

        $this->assertSame('domain', get_config('googlemeet', 'recordinglinkaccess'));
        $this->assertSame('domain', client::recording_link_access());

        // ...and it never overwrites a value an admin stored explicitly.
        set_config('recordinglinkaccess', '', 'googlemeet');
        admin_apply_default_settings(null, false);
        $this->assertSame('', get_config('googlemeet', 'recordinglinkaccess'));
    }
}

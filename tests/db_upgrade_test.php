<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace mod_codereview;

use advanced_testcase;
use mod_codereview\local\github_token;
use mod_codereview\local\secret;

/**
 * Tests for the upgrade steps that carry stored data forward.
 *
 * The test database is built from install.xml, so nothing else runs upgrade.php. These tests put the data
 * back in its pre-upgrade shape and run the real upgrade function.
 *
 * @package    mod_codereview
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::xmldb_codereview_upgrade
 * @covers     ::mod_codereview_upgrade_mark_personal_tokens
 * @covers     ::mod_codereview_upgrade_seal_site_token
 */
final class db_upgrade_test extends advanced_testcase {
    /** @var int The version before the tokens were sealed. */
    private const BEFORE = 2026113000;

    /**
     * Pulls in the upgrade function and the savepoint helper it calls.
     *
     * @return void
     */
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/codereview/db/upgrade.php');
    }

    /**
     * Runs the real upgrade function from the version before the tokens were sealed.
     *
     * @return void
     */
    private function upgrade(): void {
        set_config('version', self::BEFORE, 'mod_codereview');
        $this->assertTrue(xmldb_codereview_upgrade(self::BEFORE));
    }

    /**
     * Reads a preference straight from the database, past every cache.
     *
     * @param int $userid The user.
     * @return string The stored value, '' when absent.
     */
    private function stored_token(int $userid): string {
        global $DB;

        $params = ['userid' => $userid, 'name' => github_token::PREFERENCE];
        return (string) $DB->get_field('user_preferences', 'value', $params);
    }

    /**
     * Personal tokens written by the core's own encryption get the marker and still read back; the
     * plain site token is sealed; a second run changes nothing; other preferences are left alone.
     *
     * @return void
     */
    public function test_upgrade_marks_personal_tokens_and_seals_the_site_token(): void {
        if (!\core\encryption::key_exists()) {
            \core\encryption::create_key();
        }
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        // The shape set_personal_token() wrote before this version: the core's output, no marker.
        set_user_preference(github_token::PREFERENCE, \core\encryption::encrypt('ghp_usertoken'), $user->id);
        set_user_preference('block_other_token', \core\encryption::encrypt('not-ours'), $other->id);
        set_config('sitetoken', 'ghp_sitetoken', 'mod_codereview');

        $this->upgrade();

        $personal = $this->stored_token((int) $user->id);
        $site = (string) get_config('mod_codereview', 'sitetoken');
        $this->assertStringStartsWith(secret::MARKER, $personal);
        $this->assertSame('ghp_usertoken', github_token::get_personal_token((int) $user->id));
        $this->assertStringStartsWith(secret::MARKER, $site);
        $this->assertSame('ghp_sitetoken', github_token::get_site_token());
        $this->assertStringStartsNotWith(secret::MARKER, (string) get_user_preferences('block_other_token', '', $other->id));

        $this->upgrade();
        $this->assertSame($personal, $this->stored_token((int) $user->id));
        $this->assertSame($site, (string) get_config('mod_codereview', 'sitetoken'));
    }

    /**
     * Run from the command line on a site with no encryption key, the personal tokens still get their
     * marker (no key is needed for that), the site token stays plain, and no key file is created.
     *
     * @return void
     */
    public function test_upgrade_without_an_encryption_key(): void {
        global $CFG;

        if (!\core\encryption::key_exists()) {
            \core\encryption::create_key();
        }
        $user = $this->getDataGenerator()->create_user();
        $old = \core\encryption::encrypt('ghp_usertoken');
        set_user_preference(github_token::PREFERENCE, $old, $user->id);
        set_config('sitetoken', 'ghp_sitetoken', 'mod_codereview');
        $CFG->secretdataroot = make_request_directory();

        $this->upgrade();

        $this->assertSame(secret::MARKER . $old, $this->stored_token((int) $user->id));
        $this->assertSame('ghp_sitetoken', get_config('mod_codereview', 'sitetoken'));
        $this->assertSame([], array_diff(scandir($CFG->secretdataroot), ['.', '..']));
    }
}

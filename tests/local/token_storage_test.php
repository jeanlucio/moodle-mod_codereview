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

namespace mod_codereview\local;

use advanced_testcase;
use mod_codereview\admin\setting_secret;

/**
 * Tests for how the GitHub tokens are stored: sealed, validated, and reported when unreadable.
 *
 * PHPUnit runs as a command line, which is the case the key creation rule is about: with no site
 * encryption key, nothing may be encrypted. setUp() creates a key in the test data directory; the tests
 * that need none point $CFG->secretdataroot at an empty request directory, and resetAfterTest() puts it
 * back. The real key file of a site is never touched.
 *
 * @package    mod_codereview
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_codereview\local\github_token
 * @covers     \mod_codereview\local\secret
 * @covers     \mod_codereview\admin\setting_secret
 * @covers     \mod_codereview_mytoken_form
 */
final class token_storage_test extends advanced_testcase {
    /**
     * Makes sure the test site has an encryption key: the PHPUnit data directory is emptied between tests.
     *
     * @return void
     */
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->libdir . '/adminlib.php');
        if (!\core\encryption::key_exists()) {
            \core\encryption::create_key();
        }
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
     * Builds the site token setting as settings.php does.
     *
     * @return setting_secret
     */
    private function site_setting(): setting_secret {
        return new setting_secret('mod_codereview/sitetoken', 'Site GitHub token', '');
    }

    /**
     * A personal token is stored behind the marker, never in clear, and reads back.
     *
     * @return void
     */
    public function test_personal_token_is_stored_sealed(): void {
        $user = $this->getDataGenerator()->create_user();

        github_token::set_personal_token((int) $user->id, 'github_pat_abc123');

        $stored = $this->stored_token((int) $user->id);
        $this->assertStringStartsWith(secret::MARKER, $stored);
        $this->assertStringNotContainsString('github_pat_abc123', $stored);
        $this->assertSame('github_pat_abc123', github_token::get_personal_token((int) $user->id));
        $this->assertSame(secret::STATE_SEALED, github_token::personal_token_state((int) $user->id));
        $this->assertTrue(github_token::has_personal_token((int) $user->id));
    }

    /**
     * The site token saved on the settings page is sealed, and the config log never shows it.
     *
     * @return void
     */
    public function test_site_token_is_stored_sealed_and_masked_in_the_log(): void {
        global $DB;

        $this->setAdminUser();
        $this->assertSame('', $this->site_setting()->write_setting('ghp_sitetoken123'));

        $stored = (string) get_config('mod_codereview', 'sitetoken');
        $this->assertStringStartsWith(secret::MARKER, $stored);
        $this->assertStringNotContainsString('ghp_sitetoken123', $stored);
        $this->assertSame('ghp_sitetoken123', github_token::get_site_token());

        $log = $DB->get_records('config_log', ['plugin' => 'mod_codereview', 'name' => 'sitetoken']);
        $this->assertNotEmpty($log);
        foreach ($log as $entry) {
            $this->assertStringNotContainsString('ghp_sitetoken123', (string) $entry->value);
            $this->assertStringNotContainsString('ghp_sitetoken123', (string) $entry->oldvalue);
        }
    }

    /**
     * A site token still in plain text (set before this version, or from the command line) keeps
     * working and is sealed the first time it is read.
     *
     * @return void
     */
    public function test_plain_site_token_is_sealed_on_first_read(): void {
        set_config('sitetoken', 'ghp_legacytoken', 'mod_codereview');

        $this->assertSame('ghp_legacytoken', github_token::get_site_token());
        $stored = (string) get_config('mod_codereview', 'sitetoken');
        $this->assertStringStartsWith(secret::MARKER, $stored);
        $this->assertSame('ghp_legacytoken', github_token::get_site_token());
    }

    /**
     * A token with spaces, a line break, or longer than the limit is refused, and nothing is stored.
     *
     * @return void
     */
    public function test_invalid_tokens_are_refused(): void {
        $long = str_repeat('a', github_token::MAX_TOKEN_LENGTH + 1);
        foreach (['', 'ghp_ abc', "ghp_abc\nxyz", "ghp_abc\t", 'ghp_ação', $long] as $token) {
            $this->assertFalse(github_token::is_valid_token($token), json_encode($token));
        }
        $this->assertTrue(github_token::is_valid_token('ghp_' . str_repeat('A', 36)));
        $this->assertTrue(github_token::is_valid_token(str_repeat('a', github_token::MAX_TOKEN_LENGTH)));

        $this->setAdminUser();
        $this->assertNotSame('', $this->site_setting()->write_setting('ghp_ abc'));
        $this->assertSame('', (string) get_config('mod_codereview', 'sitetoken'));
    }

    /**
     * The longest token accepted still fits the preference column once sealed.
     *
     * @return void
     */
    public function test_longest_token_fits_the_preference_once_sealed(): void {
        $user = $this->getDataGenerator()->create_user();
        $token = str_repeat('a', github_token::MAX_TOKEN_LENGTH);

        github_token::set_personal_token((int) $user->id, $token);

        $this->assertLessThanOrEqual(1333, strlen($this->stored_token((int) $user->id)));
        $this->assertSame($token, github_token::get_personal_token((int) $user->id));
    }

    /**
     * A personal token that no longer decrypts is reported as unreadable, is not counted as a usable
     * token, and the activity falls back to the site token.
     *
     * @return void
     */
    public function test_unreadable_personal_token_falls_back_to_the_site_token(): void {
        set_config('enablepersonaltokens', 1, 'mod_codereview');
        set_config('sitetoken', 'ghp_sitetoken', 'mod_codereview');
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        set_user_preference(github_token::PREFERENCE, secret::MARKER . 'sodium:broken', $teacher->id);

        $this->assertSame(secret::STATE_UNREADABLE, github_token::personal_token_state((int) $teacher->id));
        $this->assertFalse(github_token::has_personal_token((int) $teacher->id));
        $this->assertSame('', github_token::get_personal_token((int) $teacher->id));

        $instance = (object) ['course' => $course->id, 'tokenuserid' => $teacher->id];
        $this->assertSame('ghp_sitetoken', github_token::resolve($instance));
    }

    /**
     * Without a key file (a cron run on a site whose key was lost), a sealed token reads as empty and no
     * key file is created.
     *
     * @return void
     */
    public function test_reading_without_a_key_creates_nothing(): void {
        global $CFG;

        $user = $this->getDataGenerator()->create_user();
        github_token::set_personal_token((int) $user->id, 'ghp_secret');
        $CFG->secretdataroot = make_request_directory();

        $this->assertSame('', github_token::get_personal_token((int) $user->id));
        $this->assertSame([], array_diff(scandir($CFG->secretdataroot), ['.', '..']));
    }

    /**
     * The token page refuses a token pasted with a space, and lets the removal through whatever the field holds.
     *
     * @return void
     */
    public function test_token_form_refuses_an_invalid_token(): void {
        global $CFG;

        require_once($CFG->dirroot . '/mod/codereview/mytoken_form.php');
        $this->setAdminUser();
        $form = new \mod_codereview_mytoken_form(new \moodle_url('/mod/codereview/mytoken.php'), ['hastoken' => true]);

        $this->assertArrayHasKey('token', $form->validation(['token' => 'ghp_abc def', 'removetoken' => 0], []));
        $this->assertSame([], $form->validation(['token' => 'ghp_abcdef', 'removetoken' => 0], []));
        $this->assertSame([], $form->validation(['token' => 'ghp_abc def', 'removetoken' => 1], []));
        $this->assertSame([], $form->validation(['token' => '', 'removetoken' => 0], []));
    }

    /**
     * Removing the token deletes the preference.
     *
     * @return void
     */
    public function test_empty_token_removes_the_preference(): void {
        $user = $this->getDataGenerator()->create_user();
        github_token::set_personal_token((int) $user->id, 'ghp_secret');

        github_token::set_personal_token((int) $user->id, '');

        $this->assertSame('', $this->stored_token((int) $user->id));
        $this->assertSame(secret::STATE_EMPTY, github_token::personal_token_state((int) $user->id));
    }
}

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

namespace mod_codereview\check;

use advanced_testcase;
use core\check\result;
use mod_codereview\local\github_token;
use mod_codereview\local\secret;

/**
 * Tests for the security check on the stored GitHub tokens.
 *
 * @package    mod_codereview
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_codereview\check\token_encrypted
 * @covers     \mod_codereview\local\github_token
 */
final class token_encrypted_test extends advanced_testcase {
    /**
     * Makes sure the test site has an encryption key and starts with no stored token.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        if (!\core\encryption::key_exists()) {
            \core\encryption::create_key();
        }
        set_config('sitetoken', '', 'mod_codereview');
    }

    /**
     * Nothing stored: OK, saying so.
     *
     * @return void
     */
    public function test_nothing_stored(): void {
        $result = (new token_encrypted())->get_result();

        $this->assertSame(result::OK, $result->get_status());
        $this->assertSame(get_string('check_tokens_none', 'mod_codereview'), $result->get_summary());
    }

    /**
     * Everything sealed: OK.
     *
     * @return void
     */
    public function test_everything_sealed(): void {
        set_config('sitetoken', secret::seal('ghp_site'), 'mod_codereview');
        github_token::set_personal_token((int) $this->getDataGenerator()->create_user()->id, 'ghp_personal');

        $result = (new token_encrypted())->get_result();

        $this->assertSame(result::OK, $result->get_status());
        $this->assertSame(get_string('check_tokens_ok', 'mod_codereview'), $result->get_summary());
    }

    /**
     * A site token in plain text and a personal token that cannot be decrypted: a warning with both counts.
     *
     * @return void
     */
    public function test_plain_and_unreadable_tokens_warn(): void {
        set_config('sitetoken', 'ghp_plain', 'mod_codereview');
        $user = $this->getDataGenerator()->create_user();
        set_user_preference(github_token::PREFERENCE, secret::MARKER . 'sodium:broken', $user->id);
        set_user_preference('another_plugin_token', 'plain-but-not-ours', $user->id);

        $result = (new token_encrypted())->get_result();

        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertSame(
            get_string('check_tokens_warning', 'mod_codereview', (object) ['plain' => 1, 'unreadable' => 1]),
            $result->get_summary()
        );
    }

    /**
     * The security report finds the check through the plugin's callback.
     *
     * @return void
     */
    public function test_the_security_report_lists_the_check(): void {
        $found = array_filter(
            \core\check\manager::get_security_checks(),
            fn($check) => $check instanceof token_encrypted
        );

        $this->assertCount(1, $found);
    }
}

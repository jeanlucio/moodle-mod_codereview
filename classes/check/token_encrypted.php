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

use core\check\result;
use mod_codereview\local\github_token;
use mod_codereview\local\secret;

/**
 * Security check: reports GitHub tokens still stored in plain text, and tokens that can no longer be decrypted.
 *
 * Neither stops the activity working (a plain token is still used, an unreadable one is treated as no token
 * and the next level of the chain answers), so the result is a warning, never an error. Without this check
 * the only symptom is a lower GitHub request quota.
 *
 * @package    mod_codereview
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class token_encrypted extends \core\check\check {
    /**
     * Returns the short name of the check.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('checktoken_encrypted', 'mod_codereview');
    }

    /**
     * Links to the plugin settings, where the site token is saved again.
     *
     * @return \action_link|null
     */
    public function get_action_link(): ?\action_link {
        return new \action_link(
            new \moodle_url('/admin/settings.php', ['section' => 'modsettingcodereview']),
            get_string('settings', 'moodle')
        );
    }

    /**
     * Counts the stored tokens by how they are stored.
     *
     * @return result
     */
    public function get_result(): result {
        $report = github_token::storage_report();
        $plain = $report[secret::STATE_PLAIN];
        $unreadable = $report[secret::STATE_UNREADABLE];

        if ($plain > 0 || $unreadable > 0) {
            return new result(
                result::WARNING,
                get_string('check_tokens_warning', 'mod_codereview', (object) ['plain' => $plain, 'unreadable' => $unreadable]),
                get_string('check_tokens_warning_details', 'mod_codereview')
            );
        }
        if ($report[secret::STATE_SEALED] === 0) {
            return new result(result::OK, get_string('check_tokens_none', 'mod_codereview'));
        }

        return new result(result::OK, get_string('check_tokens_ok', 'mod_codereview'));
    }
}

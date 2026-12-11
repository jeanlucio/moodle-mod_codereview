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

use context;
use context_course;
use context_system;
use stdClass;

/**
 * Resolves which GitHub token to use, and stores personal tokens safely.
 *
 * The chain is personal token of the instance owner, then site token, then no
 * token at all. An activity row only ever holds a tokenuserid pointer; the secret
 * itself lives in that user's own preferences, so it never reaches a course-scoped
 * form where co-teachers could reveal it.
 *
 * @package    mod_codereview
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class github_token {
    /** @var string Name of the user preference holding the encrypted personal token. */
    public const PREFERENCE = 'mod_codereview_githubtoken';

    /**
     * Longest token accepted.
     *
     * GitHub tokens are well under 100 characters today and GitHub documents 255 as the ceiling. Sealed, a
     * token of this length stays far below the 1333 characters of user_preferences.value.
     *
     * @var int
     */
    public const MAX_TOKEN_LENGTH = 255;

    /**
     * Returns true when personal tokens are available to the given user.
     *
     * Teachers normally get their role from a course enrolment, whose capabilities never
     * reach the system context, so checking there alone would hide the option from the very
     * people it is meant for. The capability therefore counts when it is held at the system
     * level, in the given context, or, when no context is known, in any course.
     *
     * @param int|null $userid Defaults to the current user.
     * @param context|null $context Where the token is going to be used, when that is known.
     * @return bool
     */
    public static function personal_tokens_allowed(?int $userid = null, ?context $context = null): bool {
        global $USER;

        if (!get_config('mod_codereview', 'enablepersonaltokens')) {
            return false;
        }
        $userid = $userid ?? (int) $USER->id;
        $capability = 'mod/codereview:usepersonaltoken';

        if (has_capability($capability, context_system::instance(), $userid)) {
            return true;
        }

        if ($context !== null) {
            return has_capability($capability, $context, $userid);
        }

        return !empty(get_user_capability_course($capability, $userid, false, '', '', 1));
    }

    /**
     * Returns the personal token of a user, or an empty string when there is none or it cannot be read.
     *
     * A token still in plain text is sealed on the way, so a value stored before encryption, or while it
     * could not be applied, does not stay in clear.
     *
     * @param int $userid The token owner.
     * @return string
     */
    public static function get_personal_token(int $userid): string {
        $stored = (string) get_user_preferences(self::PREFERENCE, '', $userid);
        if (secret::is_plain($stored)) {
            $sealed = secret::seal($stored);
            if ($sealed !== $stored) {
                set_user_preference(self::PREFERENCE, $sealed, $userid);
            }
        }

        // A value that is not a valid token never reaches a request.
        $token = secret::open($stored);
        return $token === '' || self::is_valid_token($token) ? $token : '';
    }

    /**
     * Stores a personal token for a user, encrypted at rest.
     *
     * @param int $userid The token owner.
     * @param string $token The raw token. An empty value removes the stored one.
     * @return void
     * @throws \invalid_parameter_exception When the token is not a valid token.
     */
    public static function set_personal_token(int $userid, string $token): void {
        $token = trim($token);

        if ($token === '') {
            unset_user_preference(self::PREFERENCE, $userid);
            return;
        }
        if (!self::is_valid_token($token)) {
            throw new \invalid_parameter_exception('Not a valid GitHub token');
        }

        set_user_preference(self::PREFERENCE, secret::seal($token), $userid);
    }

    /**
     * Returns true when the user has a personal token stored that can be used.
     *
     * @param int $userid The token owner.
     * @return bool
     */
    public static function has_personal_token(int $userid): bool {
        $state = self::personal_token_state($userid);
        return $state === secret::STATE_SEALED || $state === secret::STATE_PLAIN;
    }

    /**
     * Says what is stored as the personal token of a user, without changing it.
     *
     * Lets the token page tell "nothing saved" from "saved, but it cannot be used": a token sealed with
     * another site key (a database restored elsewhere) or damaged is quietly skipped by resolve(), and the
     * owner would otherwise never learn why their token is not used.
     *
     * @param int $userid The token owner.
     * @return string One of the secret::STATE_* constants.
     */
    public static function personal_token_state(int $userid): string {
        return secret::state((string) get_user_preferences(self::PREFERENCE, '', $userid));
    }

    /**
     * Tells whether a value can be a GitHub token: printable ASCII with no spaces, up to MAX_TOKEN_LENGTH.
     *
     * GitHub tokens are letters, digits and underscores; this accepts any printable character so that a
     * future format is not refused, and still keeps out spaces and line breaks pasted by accident.
     *
     * @param string $token The value.
     * @return bool
     */
    public static function is_valid_token(string $token): bool {
        return (bool) preg_match('/^[\x21-\x7E]{1,' . self::MAX_TOKEN_LENGTH . '}$/', $token);
    }

    /**
     * Returns the site-wide token configured by the administrator.
     *
     * A token still in plain text is sealed on the way, as for the personal token.
     *
     * @return string
     */
    public static function get_site_token(): string {
        $stored = (string) get_config('mod_codereview', 'sitetoken');
        if (secret::is_plain($stored)) {
            $sealed = secret::seal($stored);
            if ($sealed !== $stored) {
                set_config('sitetoken', $sealed, 'mod_codereview');
            }
        }

        // A value that is not a valid token (one set with admin/cli/cfg.php, say) never reaches a request.
        $token = secret::open($stored);
        return $token === '' || self::is_valid_token($token) ? $token : '';
    }

    /**
     * Counts the stored tokens, the site token and every personal one, by how they are stored.
     *
     * Reads the values as they are, without sealing or decrypting anything but what state() needs.
     *
     * @return int[] Counts keyed by secret::STATE_PLAIN, STATE_SEALED and STATE_UNREADABLE. Empty values are not counted.
     */
    public static function storage_report(): array {
        global $DB;

        $values = $DB->get_fieldset_select('user_preferences', 'value', 'name = ?', [self::PREFERENCE]);
        $values[] = (string) get_config('mod_codereview', 'sitetoken');

        $report = [secret::STATE_PLAIN => 0, secret::STATE_SEALED => 0, secret::STATE_UNREADABLE => 0];
        foreach ($values as $value) {
            $state = secret::state((string) $value);
            if (isset($report[$state])) {
                $report[$state]++;
            }
        }

        return $report;
    }

    /**
     * Resolves the token an activity instance should authenticate with.
     *
     * @param stdClass $instance The codereview instance row.
     * @return string The token, or an empty string for unauthenticated requests.
     */
    public static function resolve(stdClass $instance): string {
        $ownerid = (int) ($instance->tokenuserid ?? 0);

        $course = (int) ($instance->course ?? 0);
        $context = $course > 0 ? context_course::instance($course, IGNORE_MISSING) : false;

        if ($ownerid > 0 && self::personal_tokens_allowed($ownerid, $context ?: null)) {
            $personal = self::get_personal_token($ownerid);
            if ($personal !== '') {
                return $personal;
            }
        }

        return self::get_site_token();
    }
}

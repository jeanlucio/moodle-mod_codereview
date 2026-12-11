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

/**
 * The format tokens are stored in: encrypted with the site encryption key, behind a marker.
 *
 * A stored value is either empty, plain text (written before encryption existed, or when it could not
 * be applied), or the marker followed by the output of \core\encryption::encrypt(). The marker, not the
 * core's own method prefix, tells the two apart: the core's format has changed before, and a value whose
 * method is unknown must never be taken for plain text and sent to GitHub as a token.
 *
 * Nothing here throws, and nothing logs a value or the exception that came with it. The format is the
 * one local_aihub uses for its keys, kept as a copy so that this plugin does not depend on it.
 *
 * @package    mod_codereview
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class secret {
    /** @var string Prefix of every sealed value. */
    public const MARKER = 'enc:v1:';

    /** @var string Nothing stored. */
    public const STATE_EMPTY = 'empty';

    /** @var string Stored in plain text: usable, not encrypted yet. */
    public const STATE_PLAIN = 'plain';

    /** @var string Stored encrypted and readable with the current site key. */
    public const STATE_SEALED = 'sealed';

    /** @var string Stored encrypted but not readable: another site key, or a damaged value. */
    public const STATE_UNREADABLE = 'unreadable';

    /**
     * Tells whether a value can be encrypted in this process without harm.
     *
     * The core creates the site encryption key on first use, readable only by the owner of the process
     * that created it (chmod 0400). A command line run as root, as an upgrade often is, would create a
     * file the web server cannot read, and every encrypted value of the site, the core's own included,
     * would stop opening. So a command line process only encrypts when the key already exists. With
     * $CFG->nokeygeneration the key is never created, so it must exist too.
     *
     * @return bool
     */
    public static function can_encrypt(): bool {
        global $CFG;

        if (\core\encryption::key_exists()) {
            return true;
        }
        if (!empty($CFG->nokeygeneration)) {
            return false;
        }

        return !(defined('CLI_SCRIPT') && CLI_SCRIPT);
    }

    /**
     * Seals a value for storage.
     *
     * Returns the value unchanged when it is empty, already sealed, or cannot be encrypted here. A sealed
     * result is only returned after it decrypts back to the original, so storing it never loses the token.
     *
     * @param string $value The plain value.
     * @return string The value to store.
     */
    public static function seal(string $value): string {
        if ($value === '' || str_starts_with($value, self::MARKER) || !self::can_encrypt()) {
            return $value;
        }
        try {
            $encrypted = \core\encryption::encrypt($value);
            if (\core\encryption::decrypt($encrypted) !== $value) {
                return $value;
            }
            return self::MARKER . $encrypted;
        } catch (\Throwable $e) {
            return $value;
        }
    }

    /**
     * Opens a stored value.
     *
     * Plain text comes back as it is. A sealed value that cannot be decrypted comes back empty, so it is
     * treated as no token at all. Decrypting is not even tried without a key file: the core would create
     * one, which the cron or a command line must never do, and a new key could not open the value anyway.
     *
     * @param string $stored The stored value.
     * @return string The plain value, or '' when there is none or it cannot be read.
     */
    public static function open(string $stored): string {
        if (!str_starts_with($stored, self::MARKER)) {
            return $stored;
        }
        if (!\core\encryption::key_exists()) {
            return '';
        }
        try {
            return \core\encryption::decrypt(substr($stored, strlen(self::MARKER)));
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Tells whether a stored value is plain text, without decrypting anything.
     *
     * @param string $stored The stored value.
     * @return bool True for a non-empty value without the marker.
     */
    public static function is_plain(string $stored): bool {
        return $stored !== '' && !str_starts_with($stored, self::MARKER);
    }

    /**
     * Says what a stored value is, without changing anything.
     *
     * @param string $stored The stored value.
     * @return string One of the STATE_* constants.
     */
    public static function state(string $stored): string {
        if ($stored === '') {
            return self::STATE_EMPTY;
        }
        if (!str_starts_with($stored, self::MARKER)) {
            return self::STATE_PLAIN;
        }

        return self::open($stored) !== '' ? self::STATE_SEALED : self::STATE_UNREADABLE;
    }
}

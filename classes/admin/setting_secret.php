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

namespace mod_codereview\admin;

use mod_codereview\local\github_token;
use mod_codereview\local\secret;

/**
 * Admin setting for the site GitHub token, stored encrypted.
 *
 * Extends the core's encrypted password setting for its field (the value is never shown, only
 * "set and encrypted" and an edit button) but stores the value through secret::seal(), so that it
 * carries the marker the rest of the plugin reads, and keeps it out of the config log: the core class
 * logs both values as they are, which during the move from plain text would write the old token to
 * the log in clear.
 *
 * @package    mod_codereview
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_secret extends \admin_setting_encryptedpassword {
    /**
     * Stores the token sealed; an empty value deletes it.
     *
     * @param mixed $data The submitted value.
     * @return string Empty on success, an error message otherwise.
     */
    public function write_setting($data) {
        $data = trim((string) $data);
        if ($data !== '' && !github_token::is_valid_token($data)) {
            return get_string('tokeninvalid', 'mod_codereview', github_token::MAX_TOKEN_LENGTH);
        }
        $savedata = $data === '' ? '' : secret::seal($data);

        return $this->config_write($this->name, $savedata) ? '' : get_string('errorsetting', 'admin');
    }

    /**
     * Logs the change with both values masked, as the core's password setting does.
     *
     * @param string $name The setting name.
     * @param string|null $oldvalue The previous value.
     * @param string $value The new value.
     * @return void
     */
    protected function add_to_config_log($name, $oldvalue, $value) {
        if ($value !== '') {
            $value = '********';
        }
        if ($oldvalue !== '' && $oldvalue !== null) {
            $oldvalue = '********';
        }
        parent::add_to_config_log($name, $oldvalue, $value);
    }
}

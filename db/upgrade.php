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

/**
 * Database upgrade steps.
 *
 * @package    mod_codereview
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Applies the schema changes for a version upgrade.
 *
 * @param int $oldversion The version the site is upgrading from.
 * @return bool
 */
function xmldb_codereview_upgrade(int $oldversion): bool {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026072704) {
        $table = new xmldb_table('codereview_commits');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('submission', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('codereview', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('sha', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL, null, null);
        $table->add_field('position', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('submission', XMLDB_KEY_FOREIGN, ['submission'], 'codereview_submissions', ['id']);
        $table->add_key('codereview', XMLDB_KEY_FOREIGN, ['codereview'], 'codereview', ['id']);
        $table->add_index('codereview-sha', XMLDB_INDEX_NOTUNIQUE, ['codereview', 'sha']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_mod_savepoint(true, 2026072704, 'codereview');
    }

    if ($oldversion < 2026072800) {
        $table = new xmldb_table('codereview');
        $field = new xmldb_field('completionsubmit', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '0', 'cutoffdate');

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026072800, 'codereview');
    }

    if ($oldversion < 2026072805) {
        $instance = new xmldb_table('codereview');

        $teamsubmission = new xmldb_field(
            'teamsubmission',
            XMLDB_TYPE_INTEGER,
            '2',
            null,
            XMLDB_NOTNULL,
            null,
            '0',
            'tokenuserid'
        );
        if (!$dbman->field_exists($instance, $teamsubmission)) {
            $dbman->add_field($instance, $teamsubmission);
        }

        $grouping = new xmldb_field(
            'teamsubmissiongroupingid',
            XMLDB_TYPE_INTEGER,
            '10',
            null,
            XMLDB_NOTNULL,
            null,
            '0',
            'teamsubmission'
        );
        if (!$dbman->field_exists($instance, $grouping)) {
            $dbman->add_field($instance, $grouping);
        }

        // Zero on every existing row, which is what an individual submission carries.
        $submissions = new xmldb_table('codereview_submissions');
        $groupid = new xmldb_field('groupid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'userid');
        if (!$dbman->field_exists($submissions, $groupid)) {
            $dbman->add_field($submissions, $groupid);
        }

        // Not unique: individual submissions all share groupid 0, so one row per
        // group is enforced by submission_service instead of by the schema.
        $index = new xmldb_index('codereview-groupid', XMLDB_INDEX_NOTUNIQUE, ['codereview', 'groupid']);
        if (!$dbman->index_exists($submissions, $index)) {
            $dbman->add_index($submissions, $index);
        }

        upgrade_mod_savepoint(true, 2026072805, 'codereview');
    }

    if ($oldversion < 2026100200) {
        $submissions = new xmldb_table('codereview_submissions');
        $timesubmitted = new xmldb_field(
            'timesubmitted',
            XMLDB_TYPE_INTEGER,
            '10',
            null,
            XMLDB_NOTNULL,
            null,
            '0',
            'errormessage'
        );
        if (!$dbman->field_exists($submissions, $timesubmitted)) {
            $dbman->add_field($submissions, $timesubmitted);
        }

        // The time of a past resubmission was never stored, so the first submission
        // time is the closest value available for rows that already exist.
        $DB->execute('UPDATE {codereview_submissions} SET timesubmitted = timecreated WHERE timesubmitted = 0');

        upgrade_mod_savepoint(true, 2026100200, 'codereview');
    }

    if ($oldversion < 2026100800) {
        // The "N automated checks passing" completion rule is gone: what the checks found is
        // for the teacher to read, and a completion badge would show it to the student.
        $instance = new xmldb_table('codereview');
        $checks = new xmldb_field('completionchecks');

        if ($dbman->field_exists($instance, $checks)) {
            $dbman->drop_field($instance, $checks);
        }

        upgrade_mod_savepoint(true, 2026100800, 'codereview');
    }

    if ($oldversion < 2026121100) {
        // Store the GitHub tokens behind the enc:v1: marker. The personal tokens were already encrypted
        // by the core and only get the marker, which needs no encryption key. The site token was plain
        // text: it is sealed here when this process may encrypt, and otherwise the first time a page
        // of the site reads it.
        mod_codereview_upgrade_mark_personal_tokens();
        mod_codereview_upgrade_seal_site_token();
        upgrade_mod_savepoint(true, 2026121100, 'codereview');
    }

    return true;
}

// The functions below hold the work of single upgrade steps, frozen as it was in the version of that step. An
// upgrade step must not call the plugin's own classes: it runs against the schema of its version but with the
// newest code, so a later change to a class would silently change, or break, what an old step does on a site
// that skips versions. Change a step here only to fix it; give new behaviour a new step.

/**
 * Step 2026121100: puts the enc:v1: marker in front of every personal GitHub token.
 *
 * Until this version the token was stored as the output of \core\encryption::encrypt(), which starts with
 * the name of its method. Only values of that shape get the marker; anything else is left for the plugin to
 * read as plain text and seal on first use. Nothing is decrypted, so no encryption key is needed or created.
 *
 * @return int How many tokens were marked.
 */
function mod_codereview_upgrade_mark_personal_tokens(): int {
    global $DB;

    $params = [
        'name' => 'mod_codereview_githubtoken',
        'sodium' => $DB->sql_like_escape('sodium:') . '%',
        'openssl' => $DB->sql_like_escape('openssl:') . '%',
    ];
    $rows = $DB->get_records_select(
        'user_preferences',
        'name = :name AND (' . $DB->sql_like('value', ':sodium') . ' OR ' . $DB->sql_like('value', ':openssl') . ')',
        $params,
        '',
        'id, userid, value'
    );
    // One write per value: set_user_preference() also tells the user's sessions that their preferences changed.
    foreach ($rows as $row) {
        set_user_preference('mod_codereview_githubtoken', 'enc:v1:' . $row->value, (int) $row->userid);
    }

    return count($rows);
}

/**
 * Step 2026121100: seals the site GitHub token when it is still stored in plain text.
 *
 * Writes nothing when this process may not encrypt: a command line run as root on a site with no encryption key
 * yet would create a key file the web server cannot read. The token is then sealed the first time a page reads
 * it. The value is only replaced once its sealed form decrypts back to it.
 *
 * @return bool True when the token was sealed.
 */
function mod_codereview_upgrade_seal_site_token(): bool {
    global $CFG;

    $cli = defined('CLI_SCRIPT') && CLI_SCRIPT;
    if (!\core\encryption::key_exists() && (!empty($CFG->nokeygeneration) || $cli)) {
        return false;
    }

    $stored = (string) get_config('mod_codereview', 'sitetoken');
    if ($stored === '' || str_starts_with($stored, 'enc:v1:')) {
        return false;
    }
    try {
        $encrypted = \core\encryption::encrypt($stored);
        if (\core\encryption::decrypt($encrypted) !== $stored) {
            return false;
        }
    } catch (\Throwable $e) {
        return false;
    }
    set_config('sitetoken', 'enc:v1:' . $encrypted, 'mod_codereview');

    return true;
}

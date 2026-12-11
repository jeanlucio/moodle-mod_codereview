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
 * Instance settings form for mod_codereview.
 *
 * @package    mod_codereview
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');

use mod_codereview\local\github_token;

/**
 * Instance settings form.
 *
 * @package    mod_codereview
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_codereview_mod_form extends moodleform_mod {
    /**
     * Defines the form elements.
     *
     * @return void
     */
    public function definition(): void {
        global $USER, $DB, $PAGE;

        $mform = $this->_form;

        $mform->addElement('text', 'name', get_string('name'), ['size' => 64]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $this->standard_intro_elements();

        $mform->addElement('header', 'assessmentheader', get_string('modulename', 'mod_codereview'));

        $mform->addElement('text', 'weighttests', get_string('weighttests', 'mod_codereview'), ['size' => 4]);
        $mform->setType('weighttests', PARAM_INT);
        $mform->setDefault('weighttests', 50);
        $mform->addHelpButton('weighttests', 'weighttests', 'mod_codereview');

        $mform->addElement('text', 'weightai', get_string('weightai', 'mod_codereview'), ['size' => 4]);
        $mform->setType('weightai', PARAM_INT);
        $mform->setDefault('weightai', 50);
        $mform->addHelpButton('weightai', 'weightai', 'mod_codereview');
        if ($this->ai_policy_pending()) {
            // Saving with an AI weight sends student code to a provider later, from a task: the policy is asked now.
            $PAGE->requires->js_call_amd('mod_codereview/ai_policy', 'init', [false]);
            $PAGE->requires->js_call_amd('mod_codereview/form_ai_policy', 'init', [$mform->getAttribute('id')]);
        }

        $mform->addElement('textarea', 'rubric', get_string('rubric', 'mod_codereview'), [
            'rows' => 8,
            'cols' => 60,
        ]);
        $mform->setType('rubric', PARAM_TEXT);
        $mform->addHelpButton('rubric', 'rubric', 'mod_codereview');
        $mform->hideIf('rubric', 'weightai', 'eq', 0);

        $mform->addElement('text', 'citimeout', get_string('citimeout', 'mod_codereview'), ['size' => 4]);
        $mform->setType('citimeout', PARAM_INT);
        $mform->setDefault('citimeout', 30);
        $mform->addHelpButton('citimeout', 'citimeout', 'mod_codereview');

        $mform->addElement('text', 'templaterepourl', get_string('templaterepourl', 'mod_codereview'), [
            'size' => 60,
        ]);
        $mform->setType('templaterepourl', PARAM_URL);
        $mform->addRule('templaterepourl', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $mform->addHelpButton('templaterepourl', 'templaterepourl', 'mod_codereview');

        $mform->addElement('advcheckbox', 'integritychecks', get_string('integritychecks', 'mod_codereview'));
        $mform->setDefault('integritychecks', 1);
        $mform->addHelpButton('integritychecks', 'integritychecks', 'mod_codereview');

        $mform->addElement('date_time_selector', 'duedate', get_string('duedate', 'mod_codereview'), [
            'optional' => true,
        ]);
        $mform->addHelpButton('duedate', 'duedate', 'mod_codereview');

        $mform->addElement('date_time_selector', 'cutoffdate', get_string('cutoffdate', 'mod_codereview'), [
            'optional' => true,
        ]);
        $mform->addHelpButton('cutoffdate', 'cutoffdate', 'mod_codereview');

        $this->add_token_elements();
        $this->add_team_elements();

        $this->standard_grading_coursemodule_elements();
        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    /**
     * Adds the team-submission elements.
     *
     * The grouping list is built from the course's own groupings, so an instance can
     * take its teams from one set of groups while the course uses others for
     * something else entirely.
     *
     * @return void
     */
    protected function add_team_elements(): void {
        $mform = $this->_form;

        $mform->addElement('header', 'teamheader', get_string('teamheader', 'mod_codereview'));

        $mform->addElement('selectyesno', 'teamsubmission', get_string('teamsubmission', 'mod_codereview'));
        $mform->setDefault('teamsubmission', 0);
        $mform->addHelpButton('teamsubmission', 'teamsubmission', 'mod_codereview');

        $options = [0 => get_string('none')];
        foreach (groups_get_all_groupings($this->current->course ?? 0) as $grouping) {
            $options[$grouping->id] = format_string($grouping->name);
        }

        $mform->addElement(
            'select',
            'teamsubmissiongroupingid',
            get_string('teamsubmissiongroupingid', 'mod_codereview'),
            $options
        );
        $mform->addHelpButton('teamsubmissiongroupingid', 'teamsubmissiongroupingid', 'mod_codereview');
        $mform->hideIf('teamsubmissiongroupingid', 'teamsubmission', 'eq', 0);
    }

    /**
     * Adds the personal token elements, which only ever show a name, never a secret.
     *
     * @return void
     */
    protected function add_token_elements(): void {
        global $USER, $DB;

        $mform = $this->_form;

        // The same pointer serves the GitHub token and the AI keys, so the option is worth
        // showing when either of them may be used.
        $githubok = github_token::personal_tokens_allowed((int) $USER->id, context_course::instance($this->get_course()->id));
        $aiok = class_exists(\local_aihub\local\keys::class)
            && \local_aihub\local\keys::personal_keys_allowed((int) $USER->id);

        // Hiding the option without a word leaves the teacher hunting for a setting that is
        // only missing because the administrator has not enabled it for them.
        if (!$githubok && !$aiok) {
            $mform->addElement('static', 'tokenunavailable', '', get_string('tokenunavailable', 'mod_codereview'));
            return;
        }

        $current = 0;
        if (!empty($this->_instance)) {
            $current = (int) $DB->get_field('codereview', 'tokenuserid', ['id' => $this->_instance]);
        }

        if ($current > 0 && $current !== (int) $USER->id) {
            $owner = $DB->get_record('user', ['id' => $current], '*', IGNORE_MISSING);
            if ($owner) {
                $mform->addElement(
                    'static',
                    'tokeninuse',
                    '',
                    get_string('tokeninuse', 'mod_codereview', fullname($owner))
                );
            }
        }

        $mform->addElement('advcheckbox', 'tokenusemine', get_string('tokenusemine', 'mod_codereview'));
        $mform->setDefault('tokenusemine', $current === (int) $USER->id ? 1 : 0);
        $mform->addHelpButton('tokenusemine', 'tokenusemine', 'mod_codereview');

        if ($githubok && !github_token::has_personal_token((int) $USER->id)) {
            $link = html_writer::link(
                new moodle_url('/mod/codereview/mytoken.php'),
                get_string('mytoken', 'mod_codereview')
            );
            // A saved token that no longer decrypts is not "missing": saying so would send the teacher to
            // generate a new one without knowing why the old one stopped working.
            $unreadable = github_token::personal_token_state((int) $USER->id) === \mod_codereview\local\secret::STATE_UNREADABLE;
            $name = $unreadable ? 'tokenunreadable' : 'tokenmissing';
            $mform->addElement('static', $name, '', get_string($name, 'mod_codereview', $link));
        }
    }

    /**
     * Adds the activity's own completion rules.
     *
     * The element name carries the form's suffix. The core shows this form on the "Default activity
     * completion" page with the suffix "_codereview" and drops any custom rule whose name lacks it,
     * which would also erase the rule from the defaults of every new activity.
     *
     * @return string[] The element names the rules live under.
     */
    public function add_completion_rules(): array {
        $mform = $this->_form;
        $name = 'completionsubmit' . $this->get_suffix();

        $mform->addElement(
            'advcheckbox',
            $name,
            '',
            get_string('completionsubmit', 'mod_codereview')
        );

        return [$name];
    }

    /**
     * Reports whether any of the activity's own rules is switched on.
     *
     * @param array $data The submitted data.
     * @return bool
     */
    public function completion_rule_enabled($data): bool {
        return !empty($data['completionsubmit' . $this->get_suffix()]);
    }

    /**
     * Tells whether saving with an AI weight still needs the site's AI usage policy from this teacher.
     *
     * Nothing is asked when no AI source would answer, since no code would be sent.
     *
     * @return bool
     */
    protected function ai_policy_pending(): bool {
        global $USER;

        if (\mod_codereview\local\ai_policy::agreed((int) $USER->id)) {
            return false;
        }
        return \mod_codereview\local\ai_reviewer::gateway()->is_available($this->context, (int) $USER->id);
    }

    /**
     * Validates the submitted settings.
     *
     * @param array $data The submitted data.
     * @param array $files The submitted files.
     * @return array Validation errors keyed by element name.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);

        $tests = (int) ($data['weighttests'] ?? 0);
        $ai = (int) ($data['weightai'] ?? 0);

        if ($tests < 0 || $tests > 100) {
            $errors['weighttests'] = get_string('weightsmustsum', 'mod_codereview');
        }
        if ($ai < 0 || $ai > 100) {
            $errors['weightai'] = get_string('weightsmustsum', 'mod_codereview');
        }
        if (!isset($errors['weighttests']) && !isset($errors['weightai']) && $tests + $ai !== 100) {
            $errors['weighttests'] = get_string('weightsmustsum', 'mod_codereview');
        }

        if (!isset($errors['weightai']) && $ai > 0 && $this->ai_policy_pending()) {
            $errors['weightai'] = get_string('aipolicyrequired', 'mod_codereview');
        }

        if ((int) ($data['citimeout'] ?? 0) < 1) {
            $errors['citimeout'] = get_string('citimeout', 'mod_codereview');
        }

        $cutoff = (int) ($data['cutoffdate'] ?? 0);
        $due = (int) ($data['duedate'] ?? 0);
        if ($cutoff > 0 && $due > 0 && $cutoff < $due) {
            $errors['cutoffdate'] = get_string('cutoffdate_help', 'mod_codereview');
        }

        if (!empty($data['templaterepourl'])) {
            try {
                \mod_codereview\local\repo_url_parser::parse((string) $data['templaterepourl']);
            } catch (moodle_exception $e) {
                $errors['templaterepourl'] = $e->getMessage();
            }
        }

        return $errors;
    }
}

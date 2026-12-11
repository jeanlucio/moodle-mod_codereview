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
 * Unit tests for mod_codereview_mod_form's completion rule.
 *
 * @package    mod_codereview
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_codereview;

/**
 * Tests for mod_codereview_mod_form.
 *
 * @covers \mod_codereview_mod_form
 */
final class mod_form_test extends \advanced_testcase {
    /**
     * The completion rule element carries the form's suffix.
     *
     * The core shows the form on the "Default activity completion" page with a suffix and removes any
     * custom rule whose name lacks it, which would erase the rule from the defaults of every new activity.
     *
     * @return void
     */
    public function test_the_completion_rule_element_carries_the_form_suffix(): void {
        global $CFG, $PAGE;
        require_once($CFG->dirroot . '/mod/codereview/mod_form.php');
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('codereview', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('codereview', $instance->id);
        $PAGE->set_course($course);
        $form = new \mod_codereview_mod_form((object) [
            'instance' => $instance->id, 'id' => $cm->id, 'course' => $course->id,
        ], 0, $cm, $course);
        $quickform = (new \ReflectionProperty(\mod_codereview_mod_form::class, '_form'))->getValue($form);

        $form->set_suffix('_codereview');
        $names = $form->add_completion_rules();

        $this->assertSame(['completionsubmit_codereview'], $names);
        $this->assertTrue($quickform->elementExists('completionsubmit_codereview'));
        $this->assertFalse($quickform->elementExists('completionsubmit'));
        $this->assertTrue($form->completion_rule_enabled(['completionsubmit_codereview' => 1]));
        $this->assertFalse($form->completion_rule_enabled(['completionsubmit' => 1]));
    }

    /**
     * Saving with an AI weight needs the site's AI usage policy, since the review later sends student code to a
     * provider from a scheduled task, with nobody to ask then.
     *
     * Regression test: the policy was never asked, so the code of every submission went to the provider without it.
     *
     * @return void
     */
    public function test_an_ai_weight_needs_the_policy_when_an_ai_source_would_answer(): void {
        global $CFG, $PAGE, $USER;
        require_once($CFG->dirroot . '/mod/codereview/mod_form.php');
        require_once($CFG->dirroot . '/mod/codereview/tests/fixtures/ai_gateway_stub.php');
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('codereview', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('codereview', $instance->id);
        $PAGE->set_course($course);
        // What the rest of the form needs to validate, so only the weights decide the outcome here.
        $base = [
            'name' => 'Review', 'citimeout' => 30, 'course' => $course->id, 'modulename' => 'codereview',
            'instance' => $instance->id, 'coursemodule' => $cm->id, 'cmidnumber' => '',
            'availabilityconditionsjson' => json_encode(\core_availability\tree::get_root_json([])),
        ];
        $data = $base + ['weighttests' => 50, 'weightai' => 50];
        $noweight = $base + ['weighttests' => 100, 'weightai' => 0];
        $build = static fn(): \mod_codereview_mod_form => new \mod_codereview_mod_form((object) [
            'instance' => $instance->id, 'id' => $cm->id, 'course' => $course->id,
        ], 0, $cm, $course);

        try {
            local\ai_reviewer::set_gateway_for_testing(new fixtures\ai_gateway_stub('', false));
            $this->assertArrayNotHasKey('weightai', $build()->validation($data, []));

            local\ai_reviewer::set_gateway_for_testing(new fixtures\ai_gateway_stub('', true));
            $errors = $build()->validation($data, []);
            $this->assertSame(get_string('aipolicyrequired', 'mod_codereview'), $errors['weightai'] ?? null);
            $this->assertArrayNotHasKey('weightai', $build()->validation($noweight, []));

            \core_ai\manager::user_policy_accepted((int) $USER->id, \context_system::instance()->id);
            $this->assertArrayNotHasKey('weightai', $build()->validation($data, []));
        } finally {
            local\ai_reviewer::set_gateway_for_testing(null);
        }
    }

    /**
     * A saved personal token that no longer decrypts gets its own notice, not the one for a missing token.
     *
     * @return void
     */
    public function test_an_unreadable_token_is_not_reported_as_missing(): void {
        global $CFG, $PAGE, $USER;
        require_once($CFG->dirroot . '/mod/codereview/mod_form.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('enablepersonaltokens', 1, 'mod_codereview');

        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('codereview', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('codereview', $instance->id);
        $PAGE->set_course($course);
        $build = function () use ($instance, $cm, $course): \MoodleQuickForm {
            $form = new \mod_codereview_mod_form((object) [
                'instance' => $instance->id, 'id' => $cm->id, 'course' => $course->id,
            ], 0, $cm, $course);
            return (new \ReflectionProperty(\mod_codereview_mod_form::class, '_form'))->getValue($form);
        };

        $quickform = $build();
        $this->assertTrue($quickform->elementExists('tokenmissing'));
        $this->assertFalse($quickform->elementExists('tokenunreadable'));

        set_user_preference(local\github_token::PREFERENCE, local\secret::MARKER . 'sodium:broken', $USER->id);
        $quickform = $build();
        $this->assertFalse($quickform->elementExists('tokenmissing'));
        $this->assertTrue($quickform->elementExists('tokenunreadable'));
    }
}

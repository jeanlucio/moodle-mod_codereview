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

/**
 * Resolves an AI provider and asks it for text.
 *
 * Tries local_aihub first, because when it is present it already owns the key
 * ladder and the usage log, then falls back to the core_ai subsystem. Isolating
 * this behind one class keeps ai_reviewer testable without either being installed.
 *
 * @package    mod_codereview
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_gateway {
    /**
     * Returns true when some provider is expected to answer.
     *
     * A course (or activity) that has the AI tools turned off has none, whatever source the site offers.
     *
     * @param context $context The course or activity context the request belongs to.
     * @param int $userid Whose personal keys count, or 0 to leave it to whoever is logged in.
     * @return bool
     */
    public function is_available(context $context, int $userid = 0): bool {
        if (!$this->enabled_in_context($context)) {
            return false;
        }
        if ($this->hub_installed() && $this->hub_is_available($userid > 0 ? $userid : null)) {
            return true;
        }

        return $this->core_ai_available($context);
    }

    /**
     * Asks a provider for a completion.
     *
     * @param string $system The system prompt.
     * @param string $user The user prompt.
     * @param context $context The course or activity context the request belongs to.
     * @param int $userid Whose personal keys are tried first, or 0 to leave it to whoever is logged in.
     * @return array{success: bool, text: string, provider: string, model: string, error: string}
     */
    public function generate(string $system, string $user, context $context, int $userid = 0): array {
        // Checked here as well as by is_available(): nothing of the student's code may leave a course that
        // turned the AI tools off, whichever source would have answered.
        if (!$this->enabled_in_context($context)) {
            return ['success' => false, 'text' => '', 'provider' => '', 'model' => '',
                'error' => get_string('erroraidisabledincourse', 'mod_codereview')];
        }

        $hubmessage = '';

        if ($this->hub_installed()) {
            // The hub answers with an array whose generated text is under "data" and
            // whose failure reason is under "message". Reading it as an object, or
            // looking for "text", silently turns every success into a fallback.
            $result = $this->hub_generate($system, $user, $userid > 0 ? $userid : null);

            if (!empty($result['success'])) {
                return [
                    'success' => true,
                    'text' => (string) ($result['data'] ?? ''),
                    'provider' => 'local_aihub/' . (string) ($result['provider'] ?? ''),
                    'model' => (string) ($result['model'] ?? ''),
                    'error' => '',
                ];
            }

            $hubmessage = (string) ($result['message'] ?? '');
        }

        $result = $this->generate_with_core_ai($system, $user, $context, $userid);

        // When neither layer answered, the hub's reason is the more specific of the
        // two and is what the teacher needs to read.
        if (empty($result['success']) && !empty($hubmessage)) {
            $result['error'] = $hubmessage;
        }

        return $result;
    }

    /**
     * Tells whether the course (or the activity) of a context has the AI tools turned on.
     *
     * The switch says whether the course accepts AI tools at all, whoever provides them, so it
     * holds for the AI Hub as well as for core_ai: the hub never learns which course a request
     * comes from and cannot check it itself. Core answers from Moodle 5.1; before it there is no
     * such switch and the answer is yes, never blocking the feature outright.
     *
     * @param context $context The course or activity context the request belongs to.
     * @return bool
     */
    public function enabled_in_context(context $context): bool {
        if (!class_exists(\core_ai\manager::class) || !class_exists(\core_ai\aiactions\generate_text::class)) {
            return true;
        }
        try {
            $manager = \core\di::get(\core_ai\manager::class);
        } catch (\Throwable $e) {
            return true;
        }
        if (!method_exists($manager, 'is_action_enabled_in_context')) {
            return true;
        }
        return (bool) $manager->is_action_enabled_in_context($context, \core_ai\aiactions\generate_text::class);
    }

    /**
     * Returns true when local_aihub is installed.
     *
     * @return bool
     */
    protected function hub_installed(): bool {
        return class_exists(\local_aihub\ai::class);
    }

    /**
     * Asks the hub whether a key would resolve for a user.
     *
     * The three hub calls are kept apart from the logic around them so that tests can stand
     * in for the hub, which is not installed wherever the plugin's own CI runs.
     *
     * @param int|null $userid Whose personal keys count, or null for whoever is logged in.
     * @return bool
     */
    protected function hub_is_available(?int $userid): bool {
        return \local_aihub\ai::is_available($userid);
    }

    /**
     * Asks the hub for a completion.
     *
     * @param string $system The system prompt.
     * @param string $user The user prompt.
     * @param int|null $userid Whose personal keys are tried first, or null for whoever is logged in.
     * @return array The hub's answer.
     */
    protected function hub_generate(string $system, string $user, ?int $userid): array {
        return \local_aihub\ai::generate_text(
            $system,
            $user,
            true,
            'mod_codereview',
            'Code review suggestion',
            $userid
        );
    }

    /**
     * Asks the core_ai subsystem for a completion.
     *
     * @param string $system The system prompt.
     * @param string $user The user prompt.
     * @param context $context The course or activity context the request belongs to.
     * @param int $userid The user the usage is recorded against, or 0 for whoever is logged in.
     * @return array{success: bool, text: string, provider: string, model: string, error: string}
     */
    protected function generate_with_core_ai(string $system, string $user, context $context, int $userid = 0): array {
        $failure = ['success' => false, 'text' => '', 'provider' => '', 'model' => '', 'error' => 'noprovider'];

        if (!$this->core_ai_available($context)) {
            return $failure;
        }

        try {
            $manager = \core\di::get(\core_ai\manager::class);
            $action = $this->build_core_ai_action($system . "\n\n" . $user, $context, $userid);

            $response = $manager->process_action($action);
            if (!$response->get_success()) {
                return array_merge($failure, ['error' => (string) $response->get_errormessage()]);
            }

            $data = $response->get_response_data();

            return [
                'success' => true,
                'text' => (string) ($data['generatedcontent'] ?? ''),
                'provider' => 'core_ai',
                'model' => (string) ($data['model'] ?? ''),
                'error' => '',
            ];
        } catch (\Throwable $e) {
            return array_merge($failure, ['error' => $e->getMessage()]);
        }
    }

    /**
     * Builds the core_ai text generation action.
     *
     * Core records the action, and applies any per-user rate limit, against the user it
     * carries. From cron that would be the cron user rather than the teacher whose
     * activity asked for the review, so an explicit owner takes precedence.
     *
     * @param string $prompt The full prompt text.
     * @param context $context The course or activity context the request belongs to.
     * @param int $userid The user the usage is recorded against, or 0 for whoever is logged in.
     * @return \core_ai\aiactions\generate_text
     */
    protected function build_core_ai_action(string $prompt, context $context, int $userid): \core_ai\aiactions\generate_text {
        return new \core_ai\aiactions\generate_text(
            contextid: $context->id,
            userid: $userid > 0 ? $userid : (int) $GLOBALS['USER']->id,
            prompttext: $prompt,
        );
    }

    /**
     * Returns true when core_ai has an enabled and configured provider for text generation.
     *
     * The course's switch for the AI tools is checked by is_available() and generate(), before
     * any source.
     *
     * @param context $context The course or activity context the request belongs to.
     * @return bool
     */
    protected function core_ai_available(context $context): bool {
        if (!class_exists(\core_ai\manager::class)) {
            return false;
        }

        try {
            $manager = \core\di::get(\core_ai\manager::class);
        } catch (\Throwable $e) {
            return false;
        }

        // Static on Moodle 4.5 and an instance method from 5.0; calling it on the instance works for both.
        return (bool) $manager->is_action_available(\core_ai\aiactions\generate_text::class);
    }
}

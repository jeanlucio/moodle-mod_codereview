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
use context_system;

/**
 * Tests for the AI gateway.
 *
 * The hub is not installed where these run, so its two entry points are replaced by a
 * subclass that records what it was asked, which is all that matters here.
 *
 * @package    mod_codereview
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_codereview\local\ai_gateway
 */
final class ai_gateway_test extends advanced_testcase {
    /**
     * Builds a gateway whose hub is a recorder.
     *
     * @return ai_gateway
     */
    private function recording_gateway(): ai_gateway {
        return new class extends ai_gateway {
            /** @var array The users the hub was asked about, one entry per question. */
            public array $asked = [];

            #[\Override]
            protected function hub_installed(): bool {
                return true;
            }

            #[\Override]
            protected function hub_is_available(?int $userid): bool {
                $this->asked[] = ['available', $userid];

                return true;
            }

            #[\Override]
            protected function hub_generate(string $system, string $user, ?int $userid): array {
                $this->asked[] = ['generate', $userid];

                return ['success' => true, 'data' => 'hello', 'provider' => 'Groq', 'model' => 'm', 'message' => ''];
            }
        };
    }

    /**
     * An owner's id reaches the hub, which is what lets it use that teacher's personal keys
     * when the request is made by cron, where nobody is logged in.
     *
     * @return void
     */
    public function test_the_owner_reaches_the_hub(): void {
        $gateway = $this->recording_gateway();
        $context = context_system::instance();

        $this->assertTrue($gateway->is_available($context, 42));
        $result = $gateway->generate('system', 'user', $context, 42);

        $this->assertTrue($result['success']);
        $this->assertSame('hello', $result['text']);
        $this->assertSame([['available', 42], ['generate', 42]], $gateway->asked);
    }

    /**
     * With no owner the hub is asked the way it always was, for whoever is logged in.
     *
     * @return void
     */
    public function test_without_an_owner_the_hub_decides_by_itself(): void {
        $gateway = $this->recording_gateway();
        $context = context_system::instance();

        $gateway->is_available($context);
        $gateway->generate('system', 'user', $context);

        $this->assertSame([['available', null], ['generate', null]], $gateway->asked);
    }

    /**
     * A course that turned the AI tools off is reported as having no AI and none of the student's
     * code reaches the hub, while another course keeps its AI.
     *
     * Regression test: the switch was only checked on the core_ai path, after the hub.
     *
     * @return void
     */
    public function test_nothing_is_sent_where_the_course_turned_ai_off(): void {
        global $DB;
        if (!method_exists(\core_ai\manager::class, 'is_action_enabled_in_context')) {
            $this->markTestSkipped('This Moodle version has no course switch for the AI tools.');
        }
        $this->resetAfterTest();
        $off = $this->getDataGenerator()->create_course();
        $on = $this->getDataGenerator()->create_course();
        $DB->set_field('course', 'enableaitools', 0, ['id' => $off->id]);
        $gateway = $this->recording_gateway();

        $this->assertFalse($gateway->is_available(\context_course::instance($off->id), 42));
        $result = $gateway->generate('system', 'user', \context_course::instance($off->id), 42);
        $this->assertFalse($result['success']);
        $this->assertSame(get_string('erroraidisabledincourse', 'mod_codereview'), $result['error']);
        $this->assertSame([], $gateway->asked);
        $this->assertFalse($gateway->enabled_in_context(\context_course::instance($off->id)));

        $this->assertTrue($gateway->is_available(\context_course::instance($on->id), 42));
    }

    /**
     * Without an enabled and configured provider core_ai is not reported as available, so
     * the review is skipped instead of failing after the student's code was fetched.
     *
     * @return void
     */
    public function test_core_ai_is_unavailable_without_a_provider(): void {
        $this->resetAfterTest();

        $this->assertFalse((new ai_gateway())->is_available(context_system::instance()));
    }

    /**
     * The usage is recorded against the owner when there is one, and against the
     * logged-in user otherwise.
     *
     * @return void
     */
    public function test_core_ai_usage_is_attributed_to_the_owner(): void {
        $this->resetAfterTest();
        $teacher = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $this->setUser($other);
        $context = context_system::instance();

        $gateway = new class extends ai_gateway {
            /**
             * Exposes the protected builder.
             *
             * @param context_system $context The context.
             * @param int $userid The owner.
             * @return int The user the action carries.
             */
            public function action_userid(context_system $context, int $userid): int {
                return $this->build_core_ai_action('prompt', $context, $userid)->get_configuration('userid');
            }
        };

        $this->assertSame((int) $teacher->id, $gateway->action_userid($context, (int) $teacher->id));
        $this->assertSame((int) $other->id, $gateway->action_userid($context, 0));
    }
}

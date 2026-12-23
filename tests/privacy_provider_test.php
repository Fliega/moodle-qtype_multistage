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

namespace qtype_multistage;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\tests\provider_testcase;
use qtype_multistage\local\engine;
use qtype_multistage\privacy\provider;

/**
 * Privacy provider.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_multistage\privacy\provider
 */
final class privacy_provider_test extends provider_testcase {
    /**
     * A student answers stage 1 of a preview-like usage.
     *
     * @return array [user, shadow usage id, context]
     */
    private function data(): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
        require_once(__DIR__ . '/helper.php');
        $this->resetAfterTest();
        engine::reset_cache();
        $course = $this->getDataGenerator()->create_course();
        $qbank = $this->getDataGenerator()->create_module('qbank', ['course' => $course->id]);
        $context = \context_module::instance($qbank->cmid);
        $category = question_get_default_category($context->id, true);
        $this->setAdminUser();
        [$question] = \qtype_multistage_test_helper::create_branching($category);
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $quba = \question_engine::make_questions_usage_by_activity('unit_test', \context_system::instance());
        $quba->set_preferred_behaviour('deferredfeedback');
        $slot = $quba->add_question(\question_bank::load_question($question->id));
        $quba->start_all_questions();
        \question_engine::save_questions_usage_by_activity($quba);
        $engine = engine::for_attempt($quba->get_question_attempt($slot));
        $shadow = $engine->ensure();
        $engine->save_draft([$shadow->get_field_prefix((int)$engine->state->active->slot) . 'answer' => '45']);
        return [$user, (int)$shadow->get_id(), $context];
    }

    /**
     * Metadata, contexts, export and deletion.
     */
    public function test_provider(): void {
        global $DB;
        [$user, $shadowid, $context] = $this->data();
        $this->assertNotEmpty(provider::get_metadata(new \core_privacy\local\metadata\collection('qtype_multistage'))
            ->get_collection());
        $contexts = provider::get_contexts_for_userid($user->id)->get_contextids();
        $this->assertEquals([$context->id], array_values($contexts));
        $userlist = new userlist($context, 'qtype_multistage');
        provider::get_users_in_context($userlist);
        $this->assertContains((int)$user->id, array_map('intval', $userlist->get_userids()));

        $this->export_context_data_for_user($user->id, $context, 'qtype_multistage');
        $this->assertTrue(\core_privacy\local\request\writer::with_context($context)->has_any_data());

        provider::delete_data_for_users(new approved_userlist($context, 'qtype_multistage', [$user->id]));
        $this->assertFalse($DB->record_exists('question_usages', ['id' => $shadowid]));
        $this->assertFalse($DB->record_exists('qtype_multistage_shadows', ['questionusageid' => $shadowid]));
    }

    /**
     * Deleting for one user in approved contexts.
     */
    public function test_delete_for_user(): void {
        global $DB;
        [$user, $shadowid, $context] = $this->data();
        provider::delete_data_for_user(new approved_contextlist($user, 'qtype_multistage', [$context->id]));
        $this->assertFalse($DB->record_exists('question_usages', ['id' => $shadowid]));
    }

    /**
     * The export of an attempt has the marks of the stages only if the quiz shows them to the student.
     *
     * @dataProvider export_marks_provider
     * @param array $settings quiz settings
     * @param string $feedbackmode feedback mode of the question
     * @param bool $finish whether the attempt has ended
     * @param bool $expected whether the export has a mark
     */
    public function test_export_follows_the_review_options(
        array $settings,
        string $feedbackmode,
        bool $finish,
        bool $expected
    ): void {
        global $CFG;
        require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
        require_once(__DIR__ . '/helper.php');
        $this->resetAfterTest();
        engine::reset_cache();
        [$qubaid, $slot, $user, , $context] =
            \qtype_multistage_test_helper::start_quiz_attempt($settings, 'student', ['feedbackmode' => $feedbackmode]);
        $quba = \question_engine::load_questions_usage_by_activity($qubaid);
        $engine = engine::for_attempt($quba->get_question_attempt($slot));
        $shadow = $engine->ensure();
        $engine->commit([$shadow->get_field_prefix((int)$engine->state->active->slot) . 'answer' => '40']);
        if ($finish) {
            $attemptobj = \mod_quiz\quiz_attempt::create_from_usage_id($qubaid);
            $attemptobj->process_submit(time(), false);
            $attemptobj->process_grade_submission(time());
        }
        engine::reset_cache();

        provider::export_user_data(new approved_contextlist($user, 'qtype_multistage', [$context->id]));
        $path = [get_string('pluginname', 'qtype_multistage'),
            get_string('privacy:stageanswers', 'qtype_multistage', $shadow->get_id()),
            get_string('questions', 'core_question'), 1];
        $data = \core_privacy\local\request\writer::with_context($context)->get_data($path);
        $this->assertSame('40', $data->answer);
        $this->assertSame($expected, property_exists($data, 'mark'));
    }

    /**
     * Cases for the export.
     *
     * @return array
     */
    public static function export_marks_provider(): array {
        $hidden = ['marksduring' => 0, 'marksimmediately' => 0, 'marksopen' => 0, 'marksclosed' => 0];
        return [
            'review shows marks' => [[], 'immediate', true, true],
            'review hides marks' => [$hidden, 'immediate', true, false],
            'locked stage with immediate feedback' => [$hidden, 'immediate', false, true],
            'locked stage with silent progression' => [[], 'silent', false, false],
        ];
    }
}

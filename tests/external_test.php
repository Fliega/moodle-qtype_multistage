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

use core_external\external_api;
use qtype_multistage\local\engine;

/**
 * Web services, in a real quiz attempt.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_multistage\external\advance_stage
 * @covers     \qtype_multistage\external\search_questions
 * @covers     \qtype_multistage\external\create_child
 * @covers     \qtype_multistage\local\access
 */
final class external_test extends \externallib_advanced_testcase {

    /**
     * Quiz with a multistage question and a started attempt of a student.
     *
     * @return array [quba id, slot, student, other student, quiz context, question category]
     */
    private function attempt(): array {
        global $CFG;
        require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        require_once(__DIR__ . '/helper.php');
        $this->resetAfterTest();
        engine::reset_cache();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $other = $generator->create_and_enrol($course, 'student');
        $quiz = $generator->create_module('quiz', ['course' => $course->id, 'preferredbehaviour' => 'deferredfeedback']);
        $context = \context_module::instance($quiz->cmid);
        $category = question_get_default_category($context->id, true);
        [$question] = \qtype_multistage_test_helper::create_branching($category);
        quiz_add_quiz_question($question->id, $quiz, 0, 10);

        $this->setUser($student);
        $quizobj = \mod_quiz\quiz_settings::create($quiz->id, $student->id);
        $quba = \question_engine::make_questions_usage_by_activity('mod_quiz', $quizobj->get_context());
        $quba->set_preferred_behaviour($quizobj->get_quiz()->preferredbehaviour);
        $now = time();
        $attempt = quiz_create_attempt($quizobj, 1, false, $now, false, $student->id);
        quiz_start_new_attempt($quizobj, $quba, $attempt, 1, $now);
        quiz_attempt_save_started($quizobj, $quba, $attempt);
        return [(int)$quba->get_id(), 1, $student, $other, $context, $category];
    }

    /**
     * Fields of the active stage, as the browser would send them.
     *
     * @param int $qubaid parent usage
     * @param int $slot parent slot
     * @param string $answer answer
     * @return string
     */
    private function formdata(int $qubaid, int $slot, string $answer): string {
        // As the page does on load: create the stage usage and store it in the state.
        external_api::call_external_function('qtype_multistage_advance_stage',
            ['qubaid' => $qubaid, 'slot' => $slot, 'action' => 'sync']);
        engine::reset_cache();
        $quba = \question_engine::load_questions_usage_by_activity($qubaid);
        $engine = engine::for_attempt($quba->get_question_attempt($slot));
        $shadow = $engine->load($engine->state->shadow);
        return http_build_query([$shadow->get_field_prefix((int)$engine->state->active->slot) . 'answer' => $answer]);
    }

    /**
     * Lock two stages through the web service; events are logged and the quiz finishes with the grade.
     */
    public function test_commit_flow(): void {
        [$qubaid, $slot] = $this->attempt();
        $sink = $this->redirectEvents();
        $result = external_api::call_external_function('qtype_multistage_advance_stage', [
            'qubaid' => $qubaid, 'slot' => $slot, 'action' => 'commit', 'formdata' => $this->formdata($qubaid, $slot, '45'),
        ]);
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertSame('next', $result['data']['outcome']);
        $this->assertArrayNotHasKey('html', $result['data']);
        // The page reloads; the next stage shows the piped value.
        engine::reset_cache();
        $quba = \question_engine::load_questions_usage_by_activity($qubaid);
        $html = $quba->render_question($slot, new \question_display_options());
        $this->assertStringContainsString('$1800 left', $html);
        $result = external_api::call_external_function('qtype_multistage_advance_stage', [
            'qubaid' => $qubaid, 'slot' => $slot, 'action' => 'commit', 'formdata' => $this->formdata($qubaid, $slot, '54000'),
        ]);
        $this->assertTrue($result['data']['terminal']);
        $events = array_values(array_filter($sink->get_events(), fn($e) => $e instanceof event\stage_committed));
        $this->assertCount(2, $events);
        $this->assertSame('s1', $events[0]->other['stagekey']);
        $this->assertSame('s2', $events[1]->other['stagekey']);
        $this->assertSame(CONTEXT_MODULE, $events[0]->contextlevel);
        $this->assertNotEmpty($events[0]->get_description());

        engine::reset_cache();
        $quba = \question_engine::load_questions_usage_by_activity($qubaid);
        $quba->finish_all_questions();
        $this->assertEqualsWithDelta(1.0, $quba->get_question_fraction($slot), 1e-7);
    }

    /**
     * Drafts, optional parameters left out, and another student's attempt.
     */
    public function test_draft_and_access(): void {
        [$qubaid, $slot, , $other] = $this->attempt();
        $result = external_api::call_external_function('qtype_multistage_advance_stage', [
            'qubaid' => $qubaid, 'slot' => $slot, 'action' => 'draft', 'formdata' => $this->formdata($qubaid, $slot, '45'),
        ]);
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertSame('draft', $result['data']['outcome']);
        // Sync without the optional parameters.
        $result = external_api::call_external_function('qtype_multistage_advance_stage', [
            'qubaid' => $qubaid, 'slot' => $slot, 'action' => 'sync',
        ]);
        $this->assertFalse($result['error'], json_encode($result));
        $this->setUser($other);
        $result = external_api::call_external_function('qtype_multistage_advance_stage', [
            'qubaid' => $qubaid, 'slot' => $slot, 'action' => 'sync',
        ]);
        $this->assertTrue($result['error']);
    }

    /**
     * Teachers find bank questions and create questions from blueprints.
     */
    public function test_search_and_create(): void {
        [, , , , $context, $category] = $this->attempt();
        $this->setAdminUser();
        $result = external_api::call_external_function('qtype_multistage_search_questions', [
            'contextid' => $context->id, 'query' => 'lag',
        ]);
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertSame(['Replication lag'], array_column($result['data']['questions'], 'name'));
        $result = external_api::call_external_function('qtype_multistage_create_child', [
            'contextid' => $context->id,
            'blueprint' => json_encode(['qtype' => 'numerical', 'name' => 'Bolus', 'text' => 'Rate?',
                'answers' => [['answer' => '120', 'fraction' => 1, 'tolerance' => 5]]]),
        ]);
        $this->assertFalse($result['error'], json_encode($result));
        $id = $result['data']['id'];
        $this->assertTrue(local\children::is_own($id));
        $this->assertSame('hidden', $GLOBALS['DB']->get_field('question_versions', 'status', ['questionid' => $id]));
        $this->setUser($this->getDataGenerator()->create_user());
        $result = external_api::call_external_function('qtype_multistage_search_questions', ['contextid' => $context->id]);
        $this->assertTrue($result['error']);
    }
}

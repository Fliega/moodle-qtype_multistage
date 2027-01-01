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
use qtype_multistage\local\access;
use qtype_multistage\local\engine;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Web services, in a real quiz attempt.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_multistage\external\advance_stage
 * @covers     \qtype_multistage\external\search_questions
 * @covers     \qtype_multistage\external\create_child
 * @covers     \qtype_multistage\local\access
 * @covers     \qtype_multistage\local\children
 */
final class external_test extends \externallib_advanced_testcase {
    /**
     * Quiz with a multistage question and a started attempt of a student.
     *
     * @param array $settings quiz settings
     * @param string $role role of the user who attempts the quiz
     * @param array $overrides form data of the question
     * @return array [quba id, slot, student, other student, quiz context, question category]
     */
    private function attempt(array $settings = [], string $role = 'student', array $overrides = []): array {
        global $CFG;
        require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
        require_once(__DIR__ . '/helper.php');
        $this->resetAfterTest();
        engine::reset_cache();
        [$qubaid, $slot, $user, $course, $context, $category] =
            \qtype_multistage_test_helper::start_quiz_attempt($settings, $role, $overrides);
        $other = $this->getDataGenerator()->create_and_enrol($course, 'student');
        return [$qubaid, $slot, $user, $other, $context, $category];
    }

    /**
     * Call a web service as the page does, with the session key of the current user.
     *
     * @param string $name function
     * @param array $args parameters
     * @return array
     */
    private function call(string $name, array $args): array {
        $_POST['sesskey'] = sesskey();
        return external_api::call_external_function($name, $args);
    }

    /**
     * Check the access to the files of a stage like a request of its own, with a page that is not set up yet.
     *
     * @param int $shadowid shadow usage id
     * @param int $shadowslot slot of the stage
     * @return array|null
     */
    private function files(int $shadowid, int $shadowslot): ?array {
        global $PAGE;
        $PAGE = new \moodle_page();
        return access::for_files($shadowid, $shadowslot);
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
        $this->call(
            'qtype_multistage_advance_stage',
            ['qubaid' => $qubaid, 'slot' => $slot, 'action' => 'sync']
        );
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
        $result = $this->call('qtype_multistage_advance_stage', [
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
        $result = $this->call('qtype_multistage_advance_stage', [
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
     * Titles and recorded answers are escaped once. Without the stage usage, as after a restore, the answer is a summary.
     */
    public function test_titles_and_recorded_answers_are_escaped_once(): void {
        global $DB;
        [$qubaid, $slot] = $this->attempt();
        $DB->set_field('qtype_multistage_stages', 'title', 'Lag & <i>load</i>', ['stagekey' => 's1']);
        \question_bank::notify_question_edited(
            (int)$DB->get_field('question_attempts', 'questionid', ['questionusageid' => $qubaid, 'slot' => $slot])
        );
        $this->call('qtype_multistage_advance_stage', [
            'qubaid' => $qubaid, 'slot' => $slot, 'action' => 'commit',
            'formdata' => $this->formdata($qubaid, $slot, 'n<30 & more'),
        ]);
        engine::reset_cache();
        $quba = \question_engine::load_questions_usage_by_activity($qubaid);
        engine::delete_shadows([engine::for_attempt($quba->get_question_attempt($slot))->state->shadow]);
        engine::reset_cache();
        $html = $quba->render_question($slot, new \question_display_options());
        $this->assertStringContainsString('Lag &amp; load', $html);
        $this->assertStringContainsString('n&lt;30 &amp; more', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
        $this->assertStringNotContainsString('&amp;lt;', $html);
    }

    /**
     * Drafts, optional parameters left out, and another student's attempt.
     */
    public function test_draft_and_access(): void {
        [$qubaid, $slot, , $other] = $this->attempt();
        $result = $this->call('qtype_multistage_advance_stage', [
            'qubaid' => $qubaid, 'slot' => $slot, 'action' => 'draft', 'formdata' => $this->formdata($qubaid, $slot, '45'),
        ]);
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertSame('draft', $result['data']['outcome']);
        // Sync without the optional parameters.
        $result = $this->call('qtype_multistage_advance_stage', [
            'qubaid' => $qubaid, 'slot' => $slot, 'action' => 'sync',
        ]);
        $this->assertFalse($result['error'], json_encode($result));
        $this->setUser($other);
        $result = $this->call('qtype_multistage_advance_stage', [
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
        $result = $this->call('qtype_multistage_search_questions', [
            'contextid' => $context->id, 'query' => 'lag',
        ]);
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertSame(['Replication lag'], array_column($result['data']['questions'], 'name'));
        $result = $this->call('qtype_multistage_create_child', [
            'contextid' => $context->id,
            'blueprint' => json_encode(['qtype' => 'numerical', 'name' => 'Bolus', 'text' => 'Rate?',
                'answers' => [['answer' => '120', 'fraction' => 1, 'tolerance' => 5]]]),
        ]);
        $this->assertFalse($result['error'], json_encode($result));
        $id = $result['data']['id'];
        $this->assertTrue(local\children::is_own($id));
        $this->assertSame('hidden', $GLOBALS['DB']->get_field('question_versions', 'status', ['questionid' => $id]));
        $this->setUser($this->getDataGenerator()->create_user());
        $result = $this->call('qtype_multistage_search_questions', ['contextid' => $context->id]);
        $this->assertTrue($result['error']);
    }

    /**
     * Error code of a request to store the state of the stages.
     *
     * @param int $qubaid parent usage
     * @param int $slot parent slot
     * @return string|null null when it was accepted
     */
    private function sync_error(int $qubaid, int $slot): ?string {
        $result = $this->call(
            'qtype_multistage_advance_stage',
            ['qubaid' => $qubaid, 'slot' => $slot, 'action' => 'sync']
        );
        engine::reset_cache();
        return $result['error'] ? $result['exception']->errorcode : null;
    }

    /**
     * In a quiz with sequential navigation, stages on earlier pages are closed.
     */
    public function test_sequential_quiz(): void {
        global $DB;
        [$qubaid, $slot] = $this->attempt(['navmethod' => 'sequential']);
        $this->assertNull($this->sync_error($qubaid, $slot));
        $DB->set_field('quiz_attempts', 'currentpage', 1, ['uniqueid' => $qubaid]);
        $this->assertSame('submissionoutofsequencefriendlymessage', $this->sync_error($qubaid, $slot));
        $DB->set_field('quiz', 'navmethod', 'free', []);
        $this->assertNull($this->sync_error($qubaid, $slot));
    }

    /**
     * Students need the right to attempt the quiz; teachers can work on stages in a preview without it.
     */
    public function test_right_to_attempt(): void {
        global $DB;
        [$qubaid, $slot] = $this->attempt();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        assign_capability('mod/quiz:attempt', CAP_PROHIBIT, $roleid, \context_system::instance()->id, true);
        $this->assertSame('nopermissions', $this->sync_error($qubaid, $slot));

        $this->setAdminUser();
        [$qubaid, $slot] = $this->attempt([], 'editingteacher');
        $this->assertFalse(has_capability('mod/quiz:attempt', \question_engine::load_questions_usage_by_activity($qubaid)
            ->get_owning_context()));
        $this->assertNull($this->sync_error($qubaid, $slot));
    }

    /**
     * Shadow usage of an attempt.
     *
     * @param int $qubaid parent usage
     * @param int $slot parent slot
     * @return int
     */
    private function shadow(int $qubaid, int $slot): int {
        $quba = \question_engine::load_questions_usage_by_activity($qubaid);
        return engine::for_attempt($quba->get_question_attempt($slot))->state->shadow;
    }

    /**
     * Files of stages follow the same rules as files of other questions in the quiz.
     */
    public function test_access_to_files(): void {
        global $DB;
        $hidden = ['attemptimmediately' => 0, 'attemptopen' => 0, 'attemptclosed' => 0];
        [$qubaid, $slot, $student, $other, $context] = $this->attempt($hidden);
        $this->call(
            'qtype_multistage_advance_stage',
            ['qubaid' => $qubaid, 'slot' => $slot, 'action' => 'commit', 'formdata' => $this->formdata($qubaid, $slot, '45')]
        );
        engine::reset_cache();
        $shadowid = $this->shadow($qubaid, $slot);

        // With immediate feedback, the locked stage shows its feedback and the active one does not.
        $this->assertSame(\question_display_options::VISIBLE, $this->files($shadowid, 1)[1]->feedback);
        $this->assertSame(\question_display_options::HIDDEN, $this->files($shadowid, 2)[1]->feedback);
        $this->assertNull($this->files($shadowid, 3));
        $this->setUser($other);
        $this->assertNull($this->files($shadowid, 1));

        // Without the right to attempt the quiz, the student sees nothing of the open attempt.
        $this->setUser($student);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        assign_capability('mod/quiz:attempt', CAP_PROHIBIT, $roleid, $context->id, true);
        $this->assertNull($this->files($shadowid, 1));
        assign_capability('mod/quiz:attempt', CAP_ALLOW, $roleid, $context->id, true);
        $this->assertNotNull($this->files($shadowid, 1));

        // The quiz hides the attempt after it has ended.
        $attemptobj = \mod_quiz\quiz_attempt::create_from_usage_id($qubaid);
        $attemptobj->process_submit(time(), false);
        $attemptobj->process_grade_submission(time());
        $this->assertNull($this->files($shadowid, 1));
        $this->setAdminUser();
        $this->assertNotNull($this->files($shadowid, 1));
    }

    /**
     * With silent progression, files of the feedback stay hidden during the attempt.
     */
    public function test_silent_stages_hide_files_of_feedback(): void {
        [$qubaid, $slot] = $this->attempt([], 'student', ['feedbackmode' => 'silent']);
        $this->call(
            'qtype_multistage_advance_stage',
            ['qubaid' => $qubaid, 'slot' => $slot, 'action' => 'commit', 'formdata' => $this->formdata($qubaid, $slot, '45')]
        );
        engine::reset_cache();
        [$shadow, $options] = $this->files($this->shadow($qubaid, $slot), 1);
        $this->assertTrue($shadow->get_question_state(1)->is_finished());
        $this->assertSame(\question_display_options::HIDDEN, $options->feedback);
        $this->assertSame(\question_display_options::HIDDEN, $options->generalfeedback);
        $this->assertSame(\question_display_options::HIDDEN, $options->rightanswer);
    }

    /**
     * With silent progression the page and the reply say nothing about scores, feedback or right answers of locked stages.
     */
    public function test_silent_stages_tell_nothing(): void {
        [$qubaid, $slot] = $this->attempt([], 'student', ['feedbackmode' => 'silent']);
        foreach (['40', '54000'] as $answer) {
            $result = $this->call('qtype_multistage_advance_stage', ['qubaid' => $qubaid, 'slot' => $slot, 'action' => 'commit',
                'formdata' => $this->formdata($qubaid, $slot, $answer)]);
            $this->assertSame(['sequencecheck', 'outcome', 'message', 'terminal'], array_keys($result['data']));
            engine::reset_cache();
            $quba = \question_engine::load_questions_usage_by_activity($qubaid);
            $options = \mod_quiz\quiz_attempt::create_from_usage_id($qubaid)->get_display_options(false);
            $html = $quba->render_question($slot, $options);
            $this->assertStringContainsString('value="' . $answer . '"', $html);
            foreach (['Checked', 'qms-score', 'rightanswer', 'correct', '48000', 'partially'] as $text) {
                $this->assertStringNotContainsStringIgnoringCase($text, $html);
            }
        }
    }

    /**
     * The question editor returns with the session key, which the landing page checks.
     */
    public function test_return_address_has_the_session_key(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $url = new \moodle_url(local\children::return_url());
        $this->assertSame(sesskey(), $url->param('sesskey'));
        $this->assertSame(local\children::return_url(), clean_param(local\children::return_url(), PARAM_LOCALURL));
    }

    /**
     * A second window, or a request that is sent again after its answer was lost, must not lock the next stage unread.
     */
    public function test_outdated_page(): void {
        [$qubaid, $slot] = $this->attempt([], 'student', ['navmode' => 'free']);
        $request = ['qubaid' => $qubaid, 'slot' => $slot, 'formdata' => $this->formdata($qubaid, $slot, '45'), 'rev' => 1];
        $result = $this->call('qtype_multistage_advance_stage', ['action' => 'commit'] + $request);
        $this->assertSame('next', $result['data']['outcome']);
        foreach (['commit', 'draft', 'reopen'] as $action) {
            engine::reset_cache();
            $result = $this->call('qtype_multistage_advance_stage', ['action' => $action, 'stagekey' => 's1'] + $request);
            $this->assertTrue($result['error']);
            $this->assertSame('erroutofdate', $result['exception']->errorcode);
        }
        engine::reset_cache();
        // The page still gets the sequence check of the quiz.
        $result = $this->call('qtype_multistage_advance_stage', ['action' => 'sync'] + $request);
        $this->assertFalse($result['error']);
        $state = $this->state($qubaid, $slot);
        $this->assertSame('s2', $state->active->key);
        $this->assertCount(1, $state->history);
        // The response history has a text for each step, also for those without a locked stage.
        $attempt = \question_engine::load_questions_usage_by_activity($qubaid)->get_question_attempt($slot);
        foreach ($attempt->get_step_iterator() as $step) {
            $this->assertStringNotContainsString('{$a}', $attempt->summarise_action($step));
        }
        // The page of the second stage goes on.
        $result = $this->call('qtype_multistage_advance_stage', ['action' => 'commit', 'rev' => $state->rev,
            'formdata' => $this->formdata($qubaid, $slot, '54000')] + $request);
        $this->assertTrue($result['data']['terminal']);
    }

    /**
     * The page gets the revision it has to send.
     */
    public function test_page_has_the_revision(): void {
        global $PAGE;
        [$qubaid, $slot] = $this->attempt();
        $this->call('qtype_multistage_advance_stage', [
            'qubaid' => $qubaid, 'slot' => $slot, 'action' => 'commit', 'formdata' => $this->formdata($qubaid, $slot, '45'),
        ]);
        engine::reset_cache();
        $PAGE = new \moodle_page();
        $PAGE->set_url('/');
        $PAGE->set_context(\context_system::instance());
        \question_engine::load_questions_usage_by_activity($qubaid)
            ->render_question($slot, new \question_display_options());
        $this->assertMatchesRegularExpression(
            '~qtype_multistage/runtime.*"?rev"?:2\b~s',
            $PAGE->requires->get_end_code()
        );
    }

    /**
     * An answer that is too large to calculate with does not erase the stages of the student.
     */
    public function test_answer_too_large(): void {
        global $DB;
        [$qubaid, $slot] = $this->attempt();
        $DB->set_field(
            'qtype_multistage_stages',
            'exportsjson',
            json_encode([['name' => 'lag_sec', 'source' => 'expr:num(raw) * 1200']]),
            ['stagekey' => 's1']
        );
        \question_bank::notify_question_edited(
            (int)$DB->get_field('question_attempts', 'questionid', ['questionusageid' => $qubaid, 'slot' => $slot])
        );
        $result = $this->call('qtype_multistage_advance_stage', [
            'qubaid' => $qubaid, 'slot' => $slot, 'action' => 'commit', 'formdata' => $this->formdata($qubaid, $slot, '1e307'),
        ]);
        $this->assertFalse($result['error']);
        $state = $this->state($qubaid, $slot);
        $this->assertSame('s2b', $state->active->key);
        $this->assertSame('1e307', $state->history[0]->raw);
        $this->assertSame('', $state->vars['lag_sec']);
    }

    /**
     * Names of questions reach the builder as plain text, complete and escaped by the browser only.
     */
    public function test_names_with_signs(): void {
        [, , , , $context] = $this->attempt();
        $this->setAdminUser();
        $name = 'Ohm & "Volt", n<30';
        $result = $this->call('qtype_multistage_create_child', [
            'contextid' => $context->id,
            'blueprint' => json_encode(['qtype' => 'truefalse', 'name' => $name, 'text' => 'Is it?', 'correct' => 1]),
        ]);
        $this->assertSame($name, $result['data']['name']);
        $id = $result['data']['id'];
        $this->assertSame($name, local\children::describe([$id])[$id]['name']);
        $category = $this->getDataGenerator()->get_plugin_generator('core_question')->create_question_category(
            ['contextid' => $context->id, 'name' => 'Lab & <i>theory</i>, p<0.05']
        );
        $this->getDataGenerator()->get_plugin_generator('core_question')
            ->create_question('truefalse', null, ['category' => $category->id, 'name' => $name]);
        $result = $this->call('qtype_multistage_search_questions', ['contextid' => $context->id, 'query' => 'n<30']);
        $this->assertSame([$name], array_column($result['data']['questions'], 'name'));
        $this->assertSame(['Lab & theory, p<0.05'], array_column($result['data']['questions'], 'category'));
    }

    /**
     * The name of a question bank is complete in the search of the builder.
     */
    public function test_name_of_a_bank_with_signs(): void {
        [, , , , $context] = $this->attempt();
        $this->setAdminUser();
        $course = $context->get_course_context();
        $name = 'Lab & "theory", p<0.05';
        $bank = $this->getDataGenerator()->create_module('qbank', ['course' => $course->instanceid, 'name' => $name]);
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category(['contextid' => \context_module::instance($bank->cmid)->id]);
        $generator->create_question('truefalse', null, ['category' => $category->id, 'name' => 'In the other bank']);
        $result = $this->call('qtype_multistage_search_questions', ['contextid' => $context->id, 'query' => 'other bank']);
        $this->assertSame([$name], array_column($result['data']['questions'], 'bank'));
    }

    /**
     * Definitions that cannot be stored are refused with a reason, before anything is written.
     */
    public function test_definitions_that_cannot_be_stored(): void {
        global $DB;
        [, , , , $context] = $this->attempt();
        $this->setAdminUser();
        $before = $DB->count_records('question');
        foreach (['five', '1e999'] as $answer) {
            $result = $this->call('qtype_multistage_create_child', ['contextid' => $context->id, 'blueprint' => json_encode(
                ['qtype' => 'numerical', 'text' => 'x', 'answers' => [['answer' => $answer, 'fraction' => 1]]]
            )]);
            $this->assertSame('errblueprintnumber', $result['exception']->errorcode);
        }
        $lists = ['qtype' => 'shortanswer', 'name' => ['a'], 'answers' => [['answer' => 'x', 'fraction' => 1]]];
        $result = $this->call('qtype_multistage_create_child', ['contextid' => $context->id, 'blueprint' => json_encode($lists)]);
        $this->assertSame('invalidparameter', $result['exception']->errorcode);
        $right = ['qtype' => 'truefalse', 'text' => 'x', 'correct' => 1];
        $result = $this->call('qtype_multistage_create_child', [
            'contextid' => \context_course::instance(SITEID)->id, 'blueprint' => json_encode($right),
        ]);
        $this->assertSame('invalidparameter', $result['exception']->errorcode);
        $this->assertSame($before, $DB->count_records('question'));
        $numbers = [['answer' => '54000', 'fraction' => 1], ['answer' => '-1.5e3', 'fraction' => 0], ['answer' => '*']];
        $result = $this->call('qtype_multistage_create_child', ['contextid' => $context->id, 'blueprint' => json_encode(
            ['qtype' => 'numerical', 'text' => 'x', 'answers' => $numbers]
        )]);
        $this->assertFalse($result['error']);
        $this->assertSame(3, $DB->count_records('question_answers', ['question' => $result['data']['id']]));
    }

    /**
     * A new version may add stages. When it has lost one, its attempts are left out of the regrade of the quiz.
     */
    public function test_regrade_with_another_version(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/quiz/report/reportlib.php');
        require_once($CFG->dirroot . '/mod/quiz/report/overview/report.php');
        [$qubaid, $slot] = $this->attempt();
        foreach (['45', '54000'] as $answer) {
            $this->call('qtype_multistage_advance_stage', ['qubaid' => $qubaid, 'slot' => $slot, 'action' => 'commit',
                'formdata' => $this->formdata($qubaid, $slot, $answer)]);
            engine::reset_cache();
        }
        $quba = \question_engine::load_questions_usage_by_activity($qubaid);
        $quba->finish_all_questions();
        \question_engine::save_questions_usage_by_activity($quba);
        $this->assertEqualsWithDelta(1.0, $quba->get_question_fraction($slot), 1e-7);

        // Another way through a new stage, and the first stage counts more.
        $this->setAdminUser();
        $question = $quba->get_question($slot);
        $definition = json_decode($question->graph->to_json(), true);
        $children = array_column($definition['stages'], 'childquestionid', 'key');
        $definition['stages'][0]['transitions'][1]['penalty'] = 0.5;
        $definition['stages'][] = ['key' => 's3', 'title' => 'Report', 'childquestionid' => $children['s2b'], 'weight' => 4,
            'transitions' => []];
        $definition['stages'][1]['transitions'] = [['to' => 's3', 'type' => 'fraction_lt', 'value' => '0.5']];
        $longer = $this->new_version($question, $definition);
        $this->assertNull($quba->validate_can_regrade_with_other_version($slot, $longer));
        $quba->regrade_question($slot, true, null, $longer);
        $this->assertEqualsWithDelta(1.0, $quba->get_question_fraction($slot), 1e-7);
        $this->assertCount(2, $quba->get_question($slot)->state_from([])->history);

        // The way back would lose the new stage.
        $reason = $quba->validate_can_regrade_with_other_version($slot, $question);
        $this->assertSame(get_string('regradestagesmissing', 'qtype_multistage', 's3'), $reason);
        try {
            $quba->regrade_question($slot, true, null, $question);
            $this->fail('The regrade has to be refused.');
        } catch (\coding_exception $e) {
            $this->assertStringContainsString($reason, $e->getMessage());
        }

        // The regrade of the quiz reports the attempt and does not stop.
        $definition = json_decode($question->graph->to_json(), true);
        $definition['stages'][2]['key'] = 'crash';
        $definition['stages'][0]['transitions'][1]['to'] = 'crash';
        $this->new_version($question, $definition);
        $attempt = $DB->get_record('quiz_attempts', ['uniqueid' => $qubaid]);
        $quiz = $DB->get_record('quiz', ['id' => $attempt->quiz]);
        $report = new \quiz_overview_report();
        $report->init(
            'overview',
            'quiz_overview_settings_form',
            $quiz,
            get_coursemodule_from_instance('quiz', $quiz->id),
            get_course($quiz->course)
        );
        $this->assertSame(
            [$slot => get_string('regradestagesmissing', 'qtype_multistage', 's2b')],
            $report->regrade_attempt($attempt)
        );
        engine::reset_cache();
        $quba = \question_engine::load_questions_usage_by_activity($qubaid);
        $this->assertEqualsWithDelta(1.0, $quba->get_question_fraction($slot), 1e-7);
    }

    /**
     * An attempt that nobody has opened begins with the start stage of the new version, any other one keeps its place.
     *
     * Moodle creates attempts in advance and moves them to the newest version when the student starts.
     *
     * @dataProvider start_stage_provider
     * @param string $progress what has happened in the attempt
     * @param string|null $expected key of the active stage after the regrade, null when the question has ended
     */
    public function test_regrade_with_another_start_stage(string $progress, ?string $expected): void {
        global $DB;
        [$qubaid, $slot] = $this->attempt();
        $answers = ['locked' => ['45'], 'unsaved' => [], 'ended' => ['45', '54000']][$progress] ?? [];
        if ($progress === 'viewed') {
            // The page was shown, but its first request has not arrived.
            \question_engine::load_questions_usage_by_activity($qubaid)
                ->render_question($slot, new \question_display_options());
        } else if ($progress === 'opened' || $progress === 'draft') {
            $this->call('qtype_multistage_advance_stage', ['qubaid' => $qubaid, 'slot' => $slot, 'action' => 'draft',
                'formdata' => $this->formdata($qubaid, $slot, $progress === 'draft' ? '45' : '')]);
        }
        foreach ($answers as $answer) {
            $this->call('qtype_multistage_advance_stage', ['qubaid' => $qubaid, 'slot' => $slot, 'action' => 'commit',
                'formdata' => $this->formdata($qubaid, $slot, $answer)]);
            engine::reset_cache();
        }
        engine::reset_cache();
        $quba = \question_engine::load_questions_usage_by_activity($qubaid);
        if ($progress === 'unsaved') {
            // Progress that is not in the database yet.
            $engine = engine::for_attempt($quba->get_question_attempt($slot));
            $engine->commit([$engine->ensure()->get_field_prefix((int)$engine->state->active->slot) . 'answer' => '45']);
            $quba->process_action($slot, [local\state::VAR => $engine->state->encode()]);
        }
        $before = $quba->get_question($slot)->state_from($quba->get_question_attempt($slot)->get_last_qt_data());

        $this->setAdminUser();
        $question = $quba->get_question($slot);
        $definition = json_decode($question->graph->to_json(), true);
        $definition['stages'][0]['initial'] = 0;
        array_unshift($definition['stages'], ['key' => 'intro', 'title' => 'Briefing', 'initial' => 1, 'weight' => 1,
            'childquestionid' => $definition['stages'][2]['childquestionid'],
            'transitions' => [['to' => 's1', 'type' => 'always']]]);
        $longer = $this->new_version($question, $definition);
        $this->assertNull($quba->validate_can_regrade_with_other_version($slot, $longer));
        $quba->regrade_question($slot, false, null, $longer);
        \question_engine::save_questions_usage_by_activity($quba);

        engine::reset_cache();
        $state = $this->state($qubaid, $slot);
        $this->assertSame($expected, $state->active->key ?? null);
        if ($expected === 'intro') {
            $html = \question_engine::load_questions_usage_by_activity($qubaid)
                ->render_question($slot, new \question_display_options());
            $this->assertStringContainsString('Briefing', $html);
            $this->assertSame(1, $DB->count_records('question_attempt_steps', ['questionattemptid' =>
                $quba->get_question_attempt($slot)->get_database_id()]));
        } else {
            $this->assertEquals($before, $state);
        }
    }

    /**
     * Attempts for {@see test_regrade_with_another_start_stage()}.
     *
     * @return array
     */
    public static function start_stage_provider(): array {
        return [
            'created in advance' => ['new', 'intro'],
            'page shown' => ['viewed', 's1'],
            'opened' => ['opened', 's1'],
            'answer saved' => ['draft', 's1'],
            'first stage locked' => ['locked', 's2'],
            'first stage locked, not in the database' => ['unsaved', 's2'],
            'ended' => ['ended', null],
        ];
    }

    /**
     * Save a new version of a question.
     *
     * @param \qtype_multistage_question $question a version of the question
     * @param array $definition definition of the stages
     * @return \qtype_multistage_question
     */
    private function new_version(\qtype_multistage_question $question, array $definition): \qtype_multistage_question {
        $data = \question_bank::load_question_data($question->id);
        $record = (object)['id' => $data->id, 'qtype' => $data->qtype, 'category' => $data->category, 'name' => $data->name,
            'status' => $data->status, 'defaultmark' => $data->defaultmark];
        $record = $this->getDataGenerator()->get_plugin_generator('core_question')
            ->update_question($record, 'branching', ['definition' => json_encode($definition)]);
        return \question_bank::load_question($record->id);
    }

    /**
     * With certainty-based marking, the page sends the certainty without the state of the stages.
     *
     * @dataProvider certainty_provider
     * @param array $order what happens on the page: an answer is locked or a certainty is saved with the page
     * @param float $expected fraction of the attempt
     */
    public function test_certainty(array $order, float $expected): void {
        [$qubaid, $slot] = $this->attempt(['preferredbehaviour' => 'deferredcbm']);
        foreach ($order as $action) {
            if (is_string($action)) {
                $result = $this->call('qtype_multistage_advance_stage', ['qubaid' => $qubaid, 'slot' => $slot,
                    'action' => 'commit', 'formdata' => $this->formdata($qubaid, $slot, $action)]);
                $this->assertFalse($result['error']);
            } else {
                $quba = \question_engine::load_questions_usage_by_activity($qubaid);
                $quba->process_action($slot, ['-certainty' => $action]);
                \question_engine::save_questions_usage_by_activity($quba);
            }
            engine::reset_cache();
        }
        $quba = \question_engine::load_questions_usage_by_activity($qubaid);
        $quba->finish_all_questions();
        $this->assertEqualsWithDelta($expected, $quba->get_question_fraction($slot), 1e-7);
        $this->assertStringContainsString('Triage: ', $quba->get_question_attempt($slot)->get_response_summary());
        \question_engine::save_questions_usage_by_activity($quba);
        engine::reset_cache();
        $quba = \question_engine::load_questions_usage_by_activity($qubaid);
        $quba->regrade_question($slot, true);
        $this->assertEqualsWithDelta($expected, $quba->get_question_fraction($slot), 1e-7);
    }

    /**
     * Answers and certainties in the order in which they are given. A certain right answer counts three times, a wrong
     * one takes away six.
     *
     * @return array
     */
    public static function certainty_provider(): array {
        return [
            'certainty last' => [['45', '54000', 3], 3.0],
            'certainty changed last' => [['45', 3, '54000', 1, 2], 2.0],
            'certainty before the last stage' => [['45', 3, '54000'], 3.0],
            'wrong answers' => [['1', '0', 3], -6.0],
        ];
    }

    /**
     * Stored state of the question.
     *
     * @param int $qubaid parent usage
     * @param int $slot parent slot
     * @return local\state
     */
    private function state(int $qubaid, int $slot): local\state {
        engine::reset_cache();
        return engine::for_attempt(
            \question_engine::load_questions_usage_by_activity($qubaid)->get_question_attempt($slot)
        )->state;
    }
}

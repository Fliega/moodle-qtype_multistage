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
 * Test helper for multistage questions.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Builds multistage questions for tests.
 *
 * Stages need real bank questions, so tests create them first and pass a "definition"
 * to the core question generator: create_question('multistage', 'branching', [... 'definition' => ...]).
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_multistage_test_helper extends question_test_helper {
    #[\Override]
    public function get_test_questions() {
        return ['branching'];
    }

    /**
     * Form data of the "branching" question. The definition is filled in by the test.
     *
     * @return stdClass
     */
    public function get_multistage_question_form_data_branching(): stdClass {
        return (object)[
            'name' => 'Production database outage',
            'questiontext' => ['text' => '<p>Production latency just spiked to 12 s.</p>', 'format' => FORMAT_HTML],
            'generalfeedback' => ['text' => '', 'format' => FORMAT_HTML],
            'defaultmark' => 10,
            'penalty' => 0,
            'qtype' => 'multistage',
            'status' => \core_question\local\bank\question_version_status::QUESTION_STATUS_READY,
            'navmode' => 'backtrack',
            'backtrackpenalty' => 0.1,
            'feedbackmode' => 'immediate',
            'grademethod' => 'weighted',
            'pathmultiplier' => 1.1,
            'retrypenalty' => 0.1,
            'ecfmode' => 'dynamic',
            'showtimeline' => 1,
            'definition' => json_encode(['stages' => []]),
        ];
    }

    /**
     * Create the stage questions and a branching multistage question in a category.
     *
     * Stage s1 (numerical: 45 right, 40 half right, exported as lag_sec) leads to s2 with at least
     * half marks and to s2b otherwise; s2 checks lag_sec * 1200 with error carried forward; s2b and s2 end.
     *
     * @param stdClass $category question category
     * @param array $overrides form data overrides
     * @return array [multistage question, child question ids by stage key]
     */
    public static function create_branching(stdClass $category, array $overrides = []): array {
        /** @var core_question_generator $generator */
        $generator = \testing_util::get_data_generator()->get_plugin_generator('core_question');
        $children = [];
        $numerical = fn(string $name, array $answers) => $generator->create_question('numerical', 'pi', [
            'category' => $category->id, 'name' => $name,
            'answer' => array_map('strval', array_keys($answers)) + [count($answers) => '*'],
            'fraction' => array_values($answers) + [count($answers) => '0.0'],
            'tolerance' => array_fill(0, count($answers) + 1, 0),
            'feedback' => array_fill(0, count($answers) + 1, ['text' => 'Checked', 'format' => FORMAT_HTML]),
            'noanswers' => count($answers) + 1,
        ]);
        // 45 is right; 40 is half right and still leads to stage s2, which then expects 40 * 1200.
        $children['s1'] = (int)$numerical('Replication lag', ['45' => '1.0', '40' => '0.5'])->id;
        $children['s2'] = (int)$numerical('Orphaned transactions', ['54000' => '1.0'])->id;
        $children['s2b'] = (int)$generator->create_question('truefalse', 'true', ['category' => $category->id])->id;
        $definition = ['stages' => [
            ['key' => 's1', 'title' => 'Triage', 'childquestionid' => $children['s1'], 'initial' => 1, 'weight' => 1,
                'maxretries' => 0, 'exports' => [['name' => 'lag_sec', 'source' => 'raw']],
                'transitions' => [
                    ['to' => 's2', 'type' => 'fraction_gte', 'value' => '0.5', 'setvars' => [['name' => 'budget_left',
                        'expr' => '1800']]],
                    ['to' => 's2b', 'type' => 'always', 'penalty' => 0.1],
                ]],
            ['key' => 's2', 'title' => 'Data recovery', 'childquestionid' => $children['s2'], 'weight' => 2,
                'intro' => 'You have ${{budget_left}} left.', 'ecf' => 'num(lag_sec) * 1200', 'transitions' => []],
            ['key' => 's2b', 'title' => 'Crash recovery', 'childquestionid' => $children['s2b'], 'weight' => 2,
                'transitions' => []],
        ]];
        $question = $generator->create_question(
            'multistage',
            'branching',
            ['category' => $category->id, 'definition' => json_encode($definition)] + $overrides
        );
        return [$question, $children];
    }

    /**
     * Quiz with a branching question and a started attempt of a new user, who is logged in afterwards.
     *
     * @param array $settings quiz settings
     * @param string $role role of the user; the attempt of a teacher is a preview
     * @param array $overrides form data of the question
     * @return array [quba id, slot, user, course, quiz context, question category]
     */
    public static function start_quiz_attempt(array $settings = [], string $role = 'student', array $overrides = []): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $generator = \testing_util::get_data_generator();
        $course = $generator->create_course();
        $user = $generator->create_and_enrol($course, $role);
        $quiz = $generator->create_module(
            'quiz',
            $settings + ['course' => $course->id, 'preferredbehaviour' => 'deferredfeedback']
        );
        $context = \context_module::instance($quiz->cmid);
        $category = question_get_default_category($context->id, true);
        [$question] = self::create_branching($category, $overrides);
        quiz_add_quiz_question($question->id, $quiz, 0, 10);
        \mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();

        \advanced_testcase::setUser($user);
        $quizobj = \mod_quiz\quiz_settings::create($quiz->id, $user->id);
        $quba = \question_engine::make_questions_usage_by_activity('mod_quiz', $quizobj->get_context());
        $quba->set_preferred_behaviour($quizobj->get_quiz()->preferredbehaviour);
        $now = time();
        $attempt = quiz_create_attempt($quizobj, 1, false, $now, $quizobj->is_preview_user(), $user->id);
        quiz_start_new_attempt($quizobj, $quba, $attempt, 1, $now);
        quiz_attempt_save_started($quizobj, $quba, $attempt);
        return [(int)$quba->get_id(), 1, $user, $course, $context, $category];
    }
}

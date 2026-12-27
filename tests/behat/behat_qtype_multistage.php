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
 * Behat steps of the multistage question type.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

/**
 * Behat steps of the multistage question type.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_qtype_multistage extends behat_base {
    /**
     * Create the branching sample question, with its stage questions, in a quiz's question bank and add it to the quiz.
     *
     * @Given /^the multistage sample question is in quiz "(?P<quiz_string>(?:[^"]|\\")*)"$/
     * @param string $quizname quiz name
     */
    public function the_multistage_sample_question_is_in_quiz(string $quizname): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        require_once(__DIR__ . '/../helper.php');
        $quiz = $DB->get_record('quiz', ['name' => $quizname], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('quiz', $quiz->id, 0, false, MUST_EXIST);
        $category = question_get_default_category(context_module::instance($cm->id)->id, true);
        [$question] = qtype_multistage_test_helper::create_branching($category);
        quiz_add_quiz_question($question->id, $quiz, 0, 10);
        \mod_quiz\quiz_settings::create((int)$quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
    }

    /**
     * Lock the stage a student works on, as a second window does, while the page stays open.
     *
     * @When the stage of :username is locked with :answer in another window
     * @param string $username user name
     * @param string $answer answer
     */
    public function the_stage_is_locked_in_another_window(string $username, string $answer): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/questionlib.php');
        $attempts = $DB->get_records('quiz_attempts', ['userid' => $this->get_user_id_by_identifier($username)], 'id DESC');
        $quba = question_engine::load_questions_usage_by_activity(reset($attempts)->uniqueid);
        $engine = \qtype_multistage\local\engine::for_attempt($quba->get_question_attempt(1));
        $prefix = $engine->ensure()->get_field_prefix((int)$engine->state->active->slot);
        $engine->commit([$prefix . 'answer' => $answer]);
        $quba->process_action(1, [\qtype_multistage\local\state::VAR => $engine->state->encode()]);
        question_engine::save_questions_usage_by_activity($quba);
    }

    /**
     * End the session of the person, as a timeout does, while the page stays open.
     *
     * @When the session behind the multistage question ends
     */
    public function the_session_behind_the_multistage_question_ends(): void {
        global $CFG;
        $this->getSession()->setCookie('MoodleSession' . $CFG->sessioncookie, null);
    }

    /**
     * The server does what it is asked, but its next answer does not reach the page.
     *
     * @When the next reply to the multistage question gets lost
     */
    public function the_next_reply_gets_lost(): void {
        $this->execute_script(<<<'JS'
            window.fetch = ((send) => async(...args) => {
                const reply = await send(...args);
                if (!String(args[0]).includes('qtype_multistage_advance_stage')) {
                    return reply;
                }
                window.fetch = send;
                // Another error would open the exception window of Moodle, and every browser test stops there.
                const exception = {errorcode: 'servicerequireslogin', message: 'Reply lost'};
                return new Response(JSON.stringify([{error: true, exception}]));
            })(window.fetch);
        JS);
    }

    /**
     * Cut the connection of the page or bring it back.
     *
     * @When /^the multistage question is (?P<state>offline|online again)$/
     * @param string $state offline or online again
     */
    public function the_multistage_question_is_offline(string $state): void {
        $this->execute_script($state === 'offline'
            ? "window.qmsSend = window.fetch;
                window.fetch = (...args) => String(args[0]).includes('qtype_multistage_advance_stage')
                    ? Promise.reject(new TypeError('Offline')) : window.qmsSend(...args);"
            : 'window.fetch = window.qmsSend;');
    }

    /**
     * Lock the answer while the server cannot be reached, close the message and bring the connection back.
     *
     * The page closes the message itself, because every browser test stops at an open exception window of Moodle.
     *
     * @When I lock the multistage answer while the server is out of reach
     */
    public function i_lock_the_answer_while_the_server_is_out_of_reach(): void {
        $this->the_multistage_question_is_offline('offline');
        $this->execute_script(<<<'JS'
            const timer = window.setInterval(() => {
                const close = document.querySelector('.moodle-dialogue-exception .closebutton');
                if (close) {
                    window.clearInterval(timer);
                    window.fetch = window.qmsSend;
                    close.click();
                    document.querySelectorAll('.moodle-dialogue-exception').forEach((node) => node.remove());
                }
            }, 5);
        JS);
        $this->execute('behat_general::i_click_on', ['Lock answer and continue', 'button']);
        $this->execute('behat_general::i_click_on_in_the', ['Lock answer and continue', 'button', '.modal-dialog', 'css_element']);
    }

    /**
     * Refuse the drafts of one question, while the server takes everything else.
     *
     * @When the multistage question in slot :slot cannot be saved
     * @param int $slot slot
     */
    public function the_question_in_slot_cannot_be_saved(int $slot): void {
        $this->execute_script("window.fetch = ((send) => (...args) => {
            const calls = String(args[0]).includes('qtype_multistage_advance_stage') ? JSON.parse(args[1].body) : [];
            if (!calls.some((call) => call.args.slot === {$slot})) {
                return send(...args);
            }
            const exception = {errorcode: 'servicerequireslogin', message: 'Refused'};
            return Promise.resolve(new Response(JSON.stringify([{error: true, exception}])));
        })(window.fetch);");
    }

    /**
     * Stages that students reach by different answers have the same title, text and weight, and keys such as s2a and s2b.
     *
     * @Then the branches of the multistage scenario look the same to students
     */
    public function the_branches_look_the_same_to_students(): void {
        global $DB;
        $definition = json_decode($this->evaluate_script("document.querySelector('textarea[name=definition]').value"), true);
        $stages = array_column($definition['stages'], null, 'key');
        $look = static function (string $key) use ($stages, $DB): array {
            $stage = $stages[$key];
            $question = $DB->get_record('question', ['id' => $stage['childquestionid']], 'qtype, questiontext', MUST_EXIST);
            $name = preg_replace('/(?<=\d)[a-z]$/', '', $key);
            return [$name, $stage['title'], $stage['intro'], $stage['weight'], $question->qtype, $question->questiontext];
        };
        foreach ($stages as $stage) {
            $looks = array_map($look, array_unique(array_filter(array_column($stage['transitions'], 'to'))));
            if (count(array_unique($looks, SORT_REGULAR)) > 1) {
                throw new \Behat\Mink\Exception\ExpectationException(
                    'Students can tell the branches after "' . $stage['title'] . '" apart: ' . json_encode($looks),
                    $this->getSession()
                );
            }
        }
    }
}

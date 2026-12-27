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
 * Questions and answers of the test plan, with the marks they must give.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_multistage_sample_data {
    /**
     * Creates the five sample questions.
     *
     * @param int $contextid Context of the question bank.
     * @param int $categoryid Category of the questions.
     * @return stdClass[] Questions by number, 1 to 5.
     */
    public function create(int $contextid, int $categoryid): array {
        global $USER;
        $qtype = question_bank::get_qtype('multistage');
        $questions = [];
        foreach ($this->definitions() as $number => [$name, $settings, $stages]) {
            foreach ($stages as &$stage) {
                $stage['childquestionid'] = \qtype_multistage\local\children::create_from_blueprint(
                    $contextid,
                    json_decode(json_encode($stage['question']))
                );
                unset($stage['question']);
            }
            unset($stage);
            $form = (object)($settings + [
                'category' => $categoryid . ',' . $contextid,
                'name' => $name,
                'questiontext' => ['text' => '<p>' . s($name) . '</p>', 'format' => FORMAT_HTML],
                'generalfeedback' => ['text' => '<p>General feedback ' . $number . '</p>', 'format' => FORMAT_HTML],
                'defaultmark' => 10,
                'penalty' => 0,
                'qtype' => 'multistage',
                'status' => \core_question\local\bank\question_version_status::QUESTION_STATUS_READY,
                'definition' => json_encode(['stages' => $stages]),
            ] + qtype_multistage::DEFAULTS);
            $question = (object)['qtype' => 'multistage', 'category' => $categoryid, 'createdby' => $USER->id,
                'idnumber' => null, 'status' => $form->status];
            $questions[$number] = $qtype->save_question($question, $form);
        }
        return $questions;
    }

    /**
     * Name, settings and stages of the questions.
     *
     * @return array[]
     */
    private function definitions(): array {
        $numerical = fn(string $name, string $text, array $answers): array => ['qtype' => 'numerical', 'name' => $name,
            'text' => $text, 'answers' => array_map(fn($value, $fraction): array => ['answer' => (string)$value,
                'fraction' => $fraction, 'feedback' => 'Compare n<30 & more'], array_keys($answers), $answers)];
        return [
            1 => ['Database outage', ['navmode' => 'strict', 'feedbackmode' => 'immediate', 'retrypenalty' => 0.1], [
                ['key' => 's1', 'title' => 'Triage', 'initial' => 1, 'weight' => 1, 'maxretries' => 1,
                    'question' => $numerical('Lag', 'How many seconds is the replica behind?', ['45' => 1, '40' => 0.5]),
                    'exports' => [['name' => 'lag', 'source' => 'raw']],
                    'transitions' => [['to' => 's2', 'type' => 'fraction_gte', 'value' => '0.5'],
                        ['to' => 's2b', 'type' => 'always', 'penalty' => 0.1]]],
                ['key' => 's2', 'title' => 'Lost transactions', 'weight' => 2, 'ecf' => 'num(lag) * 1200',
                    'intro' => 'The replica was {{lag}} s behind.',
                    'question' => $numerical('Lost', 'At 1200 per second, how many are lost?', ['54000' => 1])],
                ['key' => 's2b', 'title' => 'Crash recovery', 'weight' => 2,
                    'question' => ['qtype' => 'truefalse', 'name' => 'Crash', 'correct' => 1,
                        'text' => 'The primary has to be restored from the backup.']],
            ]],
            2 => ['Dose for n<30 & "Müller"', ['navmode' => 'strict', 'feedbackmode' => 'silent'], [
                ['key' => 's1', 'title' => 'Dose for n<30 & "A"', 'initial' => 1, 'weight' => 1,
                    'question' => $numerical('Dose', '5 mg/kg for 50 kg, in mg', ['250' => 1]),
                    'exports' => [['name' => 'dose', 'source' => 'raw']],
                    'transitions' => [['to' => 's2', 'type' => 'always']]],
                ['key' => 's2', 'title' => 'Volume', 'weight' => 2, 'ecf' => 'num(dose) / 50',
                    'question' => $numerical('Volume', '50 mg/ml. How many ml for {{dose}} mg?', ['5' => 1]),
                    'transitions' => [['to' => 's3', 'type' => 'always']]],
                ['key' => 's3', 'title' => 'Rate', 'weight' => 1,
                    'question' => ['qtype' => 'shortanswer', 'name' => 'Rate', 'text' => 'How is it given?',
                        'answers' => [['answer' => 'slowly', 'fraction' => 1]]]],
            ]],
            3 => ['Chest pain', ['navmode' => 'free', 'grademethod' => 'pathbonus', 'pathmultiplier' => 1.2], [
                ['key' => 's1', 'title' => 'First step', 'initial' => 1, 'weight' => 1, 'optimal' => 1,
                    'question' => ['qtype' => 'multichoice', 'name' => 'First step', 'text' => 'What is first?',
                        'answers' => [['answer' => 'ECG & blood', 'fraction' => 1], ['answer' => 'SpO2 <92 %', 'fraction' => 0.5],
                            ['answer' => '<b>Wait</b>', 'fraction' => 0]]],
                    'transitions' => [['to' => 's2a', 'type' => 'fraction_gte', 'value' => '1'],
                        ['to' => 's2b', 'type' => 'always', 'penalty' => 0.1]]],
                ['key' => 's2a', 'title' => 'Follow up', 'weight' => 2, 'optimal' => 1, 'intro' => 'You chose *{{s1.clean}}*.',
                    'question' => ['qtype' => 'shortanswer', 'name' => 'Follow up', 'text' => 'What next?',
                        'answers' => [['answer' => 'monitor', 'fraction' => 1]]],
                    'transitions' => [['to' => 's3', 'type' => 'always']]],
                ['key' => 's2b', 'title' => 'Recover', 'weight' => 2, 'intro' => 'You chose *{{s1.clean}}*.',
                    'question' => ['qtype' => 'shortanswer', 'name' => 'Recover', 'text' => 'How do you recover?',
                        'answers' => [['answer' => 'oxygen', 'fraction' => 1]]],
                    'transitions' => [['to' => 's3', 'type' => 'always']]],
                ['key' => 's3', 'title' => 'Score', 'weight' => 1, 'optimal' => 1,
                    'question' => $numerical('Score', 'What is the score?', ['7' => 1])],
            ]],
            4 => ['Budget', ['navmode' => 'backtrack', 'backtrackpenalty' => 0.15, 'grademethod' => 'terminal'], [
                ['key' => 's1', 'title' => 'Contract', 'initial' => 1, 'weight' => 1,
                    'question' => ['qtype' => 'truefalse', 'name' => 'Contract', 'text' => 'The contract is valid.',
                        'correct' => 1],
                    'transitions' => [
                        ['to' => 's2', 'type' => 'var_expr', 'value' => 's1.fraction == 1',
                            'setvars' => [['name' => 'budget', 'expr' => '1800']]],
                        ['to' => 's2', 'type' => 'always', 'penalty' => 0.1,
                            'setvars' => [['name' => 'budget', 'expr' => '1800 / 3']]]]],
                ['key' => 's2', 'title' => 'Half', 'weight' => 1, 'ecf' => 'budget / 2',
                    'question' => $numerical('Half', 'What is half of {{budget}}?', ['900' => 1])],
            ]],
            5 => ['Report', ['navmode' => 'strict'], [
                ['key' => 's1', 'title' => 'Cause', 'initial' => 1, 'weight' => 1,
                    'question' => ['qtype' => 'shortanswer', 'name' => 'Cause', 'text' => 'What was the cause?',
                        'answers' => [['answer' => '*replic*', 'fraction' => 1]]],
                    'transitions' => [['to' => 's2', 'type' => 'response_regex', 'value' => 'replic(a|ation)']]],
                ['key' => 's2', 'title' => 'Explanation', 'weight' => 1,
                    'question' => ['qtype' => 'essay', 'name' => 'Explanation', 'text' => 'Explain {{s1.clean}}.']],
            ]],
        ];
    }

    /**
     * What the students do in a question, and the fraction it must give. Null waits for manual grading.
     *
     * @param int $number Question, 1 to 5.
     * @return array[]
     */
    public function journeys(int $number): array {
        $commit = fn(string $answer): array => ['commit', $answer];
        return [
            1 => [
                [[$commit('45'), $commit('54000')], 1.0],
                // Half right, tried again without a better answer: 0.5 - 0.1. The error is carried forward.
                [[$commit('40'), $commit('40'), $commit('48000')], (0.4 + 2) / 3],
                [[$commit('1'), $commit('1'), $commit('1')], 2 / 3 - 0.1],
                [[$commit('1'), $commit('45')], 0.9 / 3],
                [[['draft', '45']], 1 / 3],
                [[], 0.0],
            ],
            2 => [
                [[$commit('250'), $commit('5'), $commit('slowly')], 1.0],
                [[$commit('200'), $commit('4'), $commit('slowly')], 3 / 4],
                [[$commit('200'), $commit('5'), $commit('p<0.05 fast')], 0.0],
                [[$commit('250'), ['draft', '5']], 3 / 4],
            ],
            3 => [
                [[$commit('ECG & blood'), $commit('monitor'), $commit('7')], 1.0],
                [[$commit('ECG & blood'), $commit('watch'), $commit('7')], 0.5 * 1.2],
                [[$commit('SpO2 <92 %'), $commit('oxygen'), $commit('1')], 2.5 / 4 - 0.1],
                [[$commit('<b>Wait</b>'), ['reopen', 's1'], $commit('ECG & blood'), $commit('monitor')], 3 / 4],
            ],
            4 => [
                [[$commit('1'), $commit('900')], 1.0],
                [[$commit('0'), $commit('300')], 0.9],
                [[$commit('0'), ['reopen', 's1'], $commit('1'), $commit('900')], 0.85],
                [[$commit('1'), $commit('300')], 0.0],
                [[$commit('1')], 0.0],
            ],
            5 => [
                [[$commit('replication lag'), $commit('The replica was too slow.')], null],
                [[$commit('something else')], 0.0],
                [[$commit('Replica <b>n<30</b>'), $commit('Größer & "schneller" n<30')], null],
                // The next stage is open and has no answer.
                [[$commit('replicate')], 0.5],
            ],
        ][$number];
    }

    /**
     * Sends one action of a student through the web service, as the page does.
     *
     * @param int $qubaid Usage of the quiz attempt.
     * @param int $slot Slot of the question.
     * @param string[] $action Action and answer, or action and stage.
     * @return array Reply of the web service.
     */
    public function play(int $qubaid, int $slot, array $action): array {
        [$name, $value] = $action;
        if ($name === 'reopen') {
            return $this->call($qubaid, $slot, 'reopen', $value);
        }
        $this->call($qubaid, $slot, 'sync');
        $attempt = question_engine::load_questions_usage_by_activity($qubaid)->get_question_attempt($slot);
        $engine = \qtype_multistage\local\engine::for_attempt($attempt);
        $stage = $engine->ensure()->get_question_attempt((int)$engine->state->active->slot);
        $fields = [':sequencecheck' => $stage->get_sequence_check_count()];
        $question = $stage->get_question();
        if ($question instanceof qtype_multichoice_single_question) {
            foreach ($question->get_order($stage) as $position => $answerid) {
                if (html_to_text($question->answers[$answerid]->answer, 0, false) === $value) {
                    $fields['answer'] = $position;
                }
            }
        } else {
            $fields['answer'] = $value;
            $fields['answerformat'] = FORMAT_HTML;
        }
        $formdata = [];
        foreach ($fields as $field => $content) {
            $formdata[$stage->get_field_prefix() . $field] = $content;
        }
        return $this->call($qubaid, $slot, $name, '', http_build_query($formdata, '', '&'));
    }

    /**
     * Calls the web service on a new page, as every request of a browser does.
     *
     * @param int $qubaid Usage of the quiz attempt.
     * @param int $slot Slot of the question.
     * @param string $action Action.
     * @param string $stagekey Stage to open again.
     * @param string $formdata Fields of the stage.
     * @return array Reply of the web service.
     */
    private function call(int $qubaid, int $slot, string $action, string $stagekey = '', string $formdata = ''): array {
        global $PAGE;
        $PAGE = new moodle_page();
        return \qtype_multistage\external\advance_stage::execute($qubaid, $slot, $action, $stagekey, $formdata);
    }
}

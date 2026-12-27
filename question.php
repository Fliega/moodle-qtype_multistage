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
 * Multistage question definition.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use qtype_multistage\local\engine;
use qtype_multistage\local\grader;
use qtype_multistage\local\graph;
use qtype_multistage\local\state;

/**
 * A question made of stages, each an ordinary question from the bank.
 *
 * The state of an attempt lives in the step variables _state and state, written only by server code
 * through {@see \qtype_multistage\external\advance_stage}. Grading reads it, so regrading
 * repeats the exact path the student took.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_multistage_question extends question_graded_automatically {
    /**
     * @var stdClass options: navmode, backtrackpenalty, feedbackmode, grademethod, pathmultiplier,
     *      retrypenalty, ecfmode and showtimeline
     */
    public $options;

    /** @var graph stages and rules */
    public $graph;

    /** @var string|null state of the latest step that had one, as far as this request has seen it */
    private $laststate = null;

    /** @var int first step of the attempt in the database, 0 while it is not stored */
    private $firststepid = 0;

    #[\Override]
    public function make_behaviour(question_attempt $qa, $preferredbehaviour) {
        // Stages give their own feedback, so the parent always uses deferred feedback (or CBM when the quiz asks for it).
        $behaviour = $preferredbehaviour === 'deferredcbm' ? 'deferredcbm' : 'deferredfeedback';
        return question_engine::make_behaviour($behaviour, $qa, $preferredbehaviour);
    }

    #[\Override]
    public function start_attempt(question_attempt_step $step, $variant) {
        $state = engine::start($this);
        $step->set_qt_var(state::START_VAR, $state->encode());
        $this->apply_attempt_state($step);
    }

    #[\Override]
    public function apply_attempt_state(question_attempt_step $step) {
        $this->laststate = state::find($step->get_qt_data());
        $this->firststepid = (int)$step->get_id();
    }

    #[\Override]
    public function get_expected_data() {
        // Nothing comes from the form: stages are submitted through the web service.
        return [];
    }

    #[\Override]
    public function get_correct_response() {
        return [];
    }

    /**
     * State stored in a response.
     *
     * With certainty-based marking, a step can contain the certainty only. The state of the step before still counts.
     *
     * @param array $response response
     * @return state
     */
    public function state_from(array $response): state {
        return state::decode(state::find($response) ?? $this->last_state());
    }

    /**
     * Latest state of this attempt.
     *
     * @return string|null
     */
    private function last_state(): ?string {
        global $DB;
        if ($this->firststepid) {
            $sql = "SELECT d.value
                      FROM {question_attempt_steps} f
                      JOIN {question_attempt_steps} s ON s.questionattemptid = f.questionattemptid
                      JOIN {question_attempt_step_data} d ON d.attemptstepid = s.id
                     WHERE f.id = :step AND d.name = :name
                  ORDER BY s.sequencenumber DESC";
            $stored = $DB->get_field_sql($sql, ['step' => $this->firststepid, 'name' => state::VAR], IGNORE_MULTIPLE);
            if ($stored !== false) {
                return $stored;
            }
        }
        return $this->laststate;
    }

    #[\Override]
    public function summarise_response(array $response) {
        $state = $this->state_from($response);
        $parts = [];
        foreach ($state->history as $entry) {
            $parts[] = $entry->title . ': ' . $entry->clean;
        }
        // The response history has no text for null, it would show a raw placeholder.
        return $parts ? implode('; ', $parts) : '-';
    }

    #[\Override]
    public function is_complete_response(array $response) {
        return $this->state_from($response)->is_terminal();
    }

    #[\Override]
    public function is_gradable_response(array $response) {
        $state = $this->state_from($response);
        if ($state->history) {
            return true;
        }
        return (new engine($this, $state))->active_has_answer();
    }

    #[\Override]
    public function get_validation_error(array $response) {
        return get_string('notcomplete', 'qtype_multistage');
    }

    #[\Override]
    public function is_same_response(array $prevresponse, array $newresponse) {
        // A form submission never carries the state, so it never changes anything.
        $new = state::find($newresponse);
        $old = state::find($prevresponse);
        $this->laststate = $new ?? $old ?? $this->laststate;
        return $new === null || $old === $new;
    }

    #[\Override]
    public function grade_response(array $response) {
        $state = $this->state_from($response);
        $grader = new grader($this->graph, $this->options);
        $active = $state->is_terminal() ? null : (new engine($this, $state))->active_fraction();
        [$fraction, $needsgrading] = $grader->grade($state, $active);
        if ($needsgrading) {
            return [null, question_state::$needsgrading];
        }
        return [$fraction, question_state::graded_state_for_fraction($fraction)];
    }

    #[\Override]
    public function get_right_answer_summary() {
        return null;
    }

    #[\Override]
    public function classify_response(array $response) {
        return [];
    }

    /**
     * Whether an attempt at this version can be regraded with another one.
     *
     * @param question_definition $otherversion version to regrade with
     * @return string|null reason why not
     */
    #[\Override]
    public function validate_can_regrade_with_other_version(question_definition $otherversion): ?string {
        $message = parent::validate_can_regrade_with_other_version($otherversion);
        if ($message) {
            return $message;
        }
        $missing = array_diff(array_keys($this->graph->stages), array_keys($otherversion->graph->stages));
        if ($missing) {
            return get_string('regradestagesmissing', 'qtype_multistage', implode(', ', $missing));
        }
        return null;
    }

    #[\Override]
    public function update_attempt_state_data_for_new_version(
        question_attempt_step $oldstep,
        question_definition $oldquestion
    ) {
        // The parent method asks the new version about the old one. The answer depends on the direction.
        $message = $oldquestion->validate_can_regrade_with_other_version($this);
        if ($message) {
            throw new coding_exception($message);
        }
        $data = $oldstep->get_qt_data();
        if ($this->graph->initial_key() !== $oldquestion->graph->initial_key() && $oldquestion->is_untouched($oldstep)) {
            // Created in advance and never opened: the student begins with the start stage of this version.
            unset($data[state::VAR]);
            $data[state::START_VAR] = engine::start($this)->encode();
        }
        return $data;
    }

    /**
     * Whether nothing has happened in an attempt at this version since it was created.
     *
     * A regrade passes the first step only. Later steps, and the usage that is made when the stage is shown for the first
     * time, are in the database. In case of doubt the attempt counts as begun, so no answer is lost.
     *
     * @param question_attempt_step $firststep first step of the attempt
     * @return bool
     */
    private function is_untouched(question_attempt_step $firststep): bool {
        global $DB;
        $stored = state::find($firststep->get_qt_data());
        $state = state::decode($stored);
        // An attempt that builds on the last one starts with its stages. A later state may not be in the database yet.
        if (!$state->active || $state->history || $state->shadow || $this->laststate !== $stored || !$firststep->get_id()) {
            return false;
        }
        $attemptid = $DB->get_field('question_attempt_steps', 'questionattemptid', ['id' => $firststep->get_id()]);
        return $attemptid && $DB->count_records('question_attempt_steps', ['questionattemptid' => $attemptid]) === 1
            && !$DB->record_exists('qtype_multistage_shadows', ['questionattemptid' => $attemptid]);
    }

    /**
     * Stage maximum marks for display, measured like the final grade.
     *
     * @param state $state state
     * @param float $maxmark mark of the whole question
     * @param string $key stage key
     * @param float $weight stage weight
     * @return float
     */
    public function stage_max_mark(state $state, float $maxmark, string $key, float $weight): float {
        $grader = new grader($this->graph, $this->options);
        $denominator = $grader->denominator($state);
        if ($denominator <= 0) {
            return 0.0;
        }
        return $maxmark * $grader->weight($key, $weight) / $denominator;
    }
}

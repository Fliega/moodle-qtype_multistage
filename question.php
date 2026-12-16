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
 * The state of an attempt lives in the step variable _state, written only by server code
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

    #[\Override]
    public function make_behaviour(question_attempt $qa, $preferredbehaviour) {
        // Stages give their own feedback, so the parent always uses deferred feedback (or CBM when the quiz asks for it).
        $behaviour = $preferredbehaviour === 'deferredcbm' ? 'deferredcbm' : 'deferredfeedback';
        return question_engine::make_behaviour($behaviour, $qa, $preferredbehaviour);
    }

    #[\Override]
    public function start_attempt(question_attempt_step $step, $variant) {
        $state = engine::start($this);
        $step->set_qt_var(state::VAR, $state->encode());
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
     * @param array $response response
     * @return state
     */
    public function state_from(array $response): state {
        return state::decode($response[state::VAR] ?? null);
    }

    #[\Override]
    public function summarise_response(array $response) {
        $state = $this->state_from($response);
        $parts = [];
        foreach ($state->history as $entry) {
            $parts[] = $entry->title . ': ' . $entry->clean;
        }
        return $parts ? implode('; ', $parts) : null;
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
        if (!array_key_exists(state::VAR, $newresponse)) {
            return true;
        }
        return ($prevresponse[state::VAR] ?? null) === $newresponse[state::VAR];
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

    #[\Override]
    public function validate_can_regrade_with_other_version(question_definition $otherversion): ?string {
        $message = parent::validate_can_regrade_with_other_version($otherversion);
        if ($message) {
            return $message;
        }
        $missing = array_diff(array_keys($otherversion->graph->stages), array_keys($this->graph->stages));
        if ($missing) {
            return get_string('regradestagesmissing', 'qtype_multistage', implode(', ', $missing));
        }
        return null;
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

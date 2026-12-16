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

namespace qtype_multistage\local;

/**
 * Turns the stages a student completed into one grade.
 *
 * Pure calculation without database access, so it gives the same result when a quiz is regraded.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class grader {

    /**
     * Constructor.
     *
     * @param graph $graph the stages
     * @param \stdClass $options question options (grademethod, navmode, backtrackpenalty, retrypenalty, pathmultiplier)
     */
    public function __construct(
        /** @var graph the stages */
        private graph $graph,
        /** @var \stdClass question options */
        private \stdClass $options,
    ) {
    }

    /**
     * Fraction of one locked stage after retry deductions.
     *
     * @param \stdClass $entry history entry
     * @return float|null null while it needs manual grading
     */
    public function stage_fraction(\stdClass $entry): ?float {
        if ($entry->fraction === null) {
            return null;
        }
        $deduction = (int)$entry->tries * (float)$this->options->retrypenalty;
        return max(0.0, (float)$entry->fraction - $deduction);
    }

    /**
     * Weight of a stage, from the current definition when it still exists, otherwise as recorded.
     *
     * Using the current definition is what lets a regrade apply changed weights.
     *
     * @param string $key stage key
     * @param float $recorded weight recorded in the attempt
     * @return float
     */
    public function weight(string $key, float $recorded): float {
        $stage = $this->graph->stage($key);
        return $stage ? (float)$stage->weight : $recorded;
    }

    /**
     * The total weight a finished attempt is measured against.
     *
     * Locked stages plus the active one, plus the heaviest path that could still follow,
     * so stopping early never inflates the grade.
     *
     * @param state $state state
     * @return float
     */
    public function denominator(state $state): float {
        $total = 0.0;
        foreach ($state->history as $entry) {
            $total += $this->weight($entry->key, (float)$entry->weight);
        }
        if ($state->active) {
            $total += $this->weight($state->active->key, 1.0);
            $total += $this->graph->max_remaining_weight($state->active->key);
        }
        return $total;
    }

    /**
     * Grade a state.
     *
     * @param state $state state
     * @param float|null $activefraction score of the unlocked answer in the active stage, if any
     * @return array [fraction or null, needs manual grading]
     */
    public function grade(state $state, ?float $activefraction = null): array {
        $needsgrading = false;
        foreach ($state->history as $entry) {
            if ($entry->fraction === null) {
                $needsgrading = true;
            }
        }
        if (!$state->history && !$state->active) {
            return [0.0, false];
        }
        $method = $this->options->grademethod;
        if ($method === 'terminal') {
            if (!$state->is_terminal()) {
                return [0.0, $needsgrading];
            }
            $last = end($state->history);
            $fraction = (float)$this->stage_fraction($last);
        } else {
            $sum = 0.0;
            foreach ($state->history as $entry) {
                $sum += (float)$this->stage_fraction($entry) * $this->weight($entry->key, (float)$entry->weight);
            }
            if ($state->active && $activefraction !== null) {
                $deduction = (int)$state->active->tries * (float)$this->options->retrypenalty;
                $sum += max(0.0, $activefraction - $deduction) * $this->weight($state->active->key, 1.0);
            }
            $denominator = $this->denominator($state);
            $fraction = $denominator > 0 ? $sum / $denominator : 0.0;
            if ($method === 'pathbonus' && $state->is_terminal() && $this->all_optimal($state)) {
                $fraction *= max(1.0, (float)$this->options->pathmultiplier);
            }
        }
        $fraction -= $this->penalties($state);
        return [max(0.0, min(1.0, $fraction)), $needsgrading];
    }

    /**
     * Deductions for reopened stages and penalised branches.
     *
     * @param state $state state
     * @return float
     */
    public function penalties(state $state): float {
        $penalty = 0.0;
        if ($this->options->navmode === 'backtrack') {
            $penalty += $state->backtracks * (float)$this->options->backtrackpenalty;
        }
        foreach ($state->history as $entry) {
            $penalty += (float)$entry->penalty;
        }
        return $penalty;
    }

    /**
     * Did the student stay on stages marked as the optimal path?
     *
     * @param state $state state
     * @return bool
     */
    private function all_optimal(state $state): bool {
        foreach ($state->history as $entry) {
            $stage = $this->graph->stage($entry->key);
            if (!$stage || !$stage->optimal) {
                return false;
            }
        }
        return true;
    }
}

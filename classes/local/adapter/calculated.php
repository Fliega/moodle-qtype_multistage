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

namespace qtype_multistage\local\adapter;

use qtype_multistage\local\expression;

/**
 * Calculated questions: dataset variables with the same name as a stage variable take its value.
 *
 * For example a wildcard {R_total} uses the R_total the student calculated in an earlier stage,
 * so the answer formula is graded against the student's own value. Only in dynamic mode.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class calculated extends numerical {

    #[\Override]
    public function qtypes(): array {
        return ['calculated', 'calculatedsimple', 'calculatedmulti'];
    }

    #[\Override]
    public function prepare(\question_definition $question, array $vars, $ecfvalue): void {
        generic::prepare($question, $vars, $ecfvalue);
    }

    #[\Override]
    public function after_init(\question_definition $question, array $vars, $ecfvalue): void {
        if ($ecfvalue === null || !isset($question->vs) || !($question->vs instanceof \qtype_calculated_variable_substituter)) {
            return;
        }
        $values = $question->vs->get_values();
        $changed = false;
        foreach ($values as $name => $value) {
            if (array_key_exists($name, $vars) && is_numeric(expression::to_number($vars[$name]))) {
                $values[$name] = expression::to_number($vars[$name]);
                $changed = true;
            }
        }
        if ($changed) {
            $question->vs = new \qtype_calculated_variable_substituter($values, get_string('decsep', 'langconfig'));
        }
    }
}

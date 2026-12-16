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

use qtype_multistage\local\piping;

/**
 * Choice questions: variables in the choice texts. The raw value is the chosen text.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class multichoice extends generic {

    #[\Override]
    public function qtypes(): array {
        return ['multichoice', 'truefalse'];
    }

    #[\Override]
    public function prepare(\question_definition $question, array $vars, $ecfvalue): void {
        parent::prepare($question, $vars, $ecfvalue);
        if (!empty($question->answers) && $question instanceof \qtype_multichoice_base) {
            foreach ($question->answers as $answer) {
                $answer->answer = piping::apply((string)$answer->answer, $vars);
            }
        }
    }
}

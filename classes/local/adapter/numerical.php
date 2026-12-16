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
 * Numerical questions: the correct answer can follow the student's earlier result.
 *
 * With error carried forward, every answer worth full marks is replaced by the value of the
 * stage's expression; the tolerance the teacher set stays as it is.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class numerical extends generic {

    #[\Override]
    public function qtypes(): array {
        return ['numerical'];
    }

    #[\Override]
    public function supports_ecf(): bool {
        return true;
    }

    #[\Override]
    public function prepare(\question_definition $question, array $vars, $ecfvalue): void {
        parent::prepare($question, $vars, $ecfvalue);
        if ($ecfvalue === null || empty($question->answers)) {
            return;
        }
        $value = expression::to_number($ecfvalue);
        foreach ($question->answers as $answer) {
            if ((float)$answer->fraction >= 0.9999999 && $answer->answer !== '*') {
                $answer->answer = (string)$value;
            }
        }
    }

    #[\Override]
    public function raw(\question_attempt $qa): string {
        $answer = $this->field($qa, 'answer');
        if ($answer === null || $answer === '') {
            return parent::raw($qa);
        }
        $unit = $this->field($qa, 'unit');
        return $unit ? $answer . ' ' . $unit : $answer;
    }
}

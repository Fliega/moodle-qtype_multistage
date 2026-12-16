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

/**
 * Short answer questions: the typed text is the raw value; error carried forward replaces the full-mark answer.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class shortanswer extends generic {

    #[\Override]
    public function qtypes(): array {
        return ['shortanswer'];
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
        foreach ($question->answers as $answer) {
            if ((float)$answer->fraction >= 0.9999999) {
                // Wildcards in the value are taken literally.
                $answer->answer = str_replace('*', '\*', \qtype_multistage\local\piping::format($ecfvalue));
            }
        }
    }

    #[\Override]
    public function raw(\question_attempt $qa): string {
        return $this->field($qa, 'answer') ?? parent::raw($qa);
    }
}

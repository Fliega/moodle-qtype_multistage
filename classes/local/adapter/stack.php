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
 * STACK questions: numeric stage variables are added in front of the question variables.
 *
 * A variable R_total = 42.5 becomes "R_total: 42.5;" so the question's own variables and
 * potential response trees use the student's earlier value. Only in dynamic mode.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class stack extends generic {

    #[\Override]
    public function qtypes(): array {
        return ['stack'];
    }

    #[\Override]
    public function supports_ecf(): bool {
        return true;
    }

    #[\Override]
    public function prepare(\question_definition $question, array $vars, $ecfvalue): void {
        parent::prepare($question, $vars, $ecfvalue);
        if ($ecfvalue === null || !property_exists($question, 'questionvariables')) {
            return;
        }
        $lines = [];
        foreach ($vars as $name => $value) {
            // Only plain names and numbers: nothing a student typed reaches Maxima as code.
            if (preg_match('~^[a-zA-Z][a-zA-Z0-9_]{0,39}$~', $name) && is_numeric($value)) {
                $lines[] = $name . ': ' . sprintf('%.12G', expression::to_number($value)) . ';';
            }
        }
        if ($lines) {
            $question->questionvariables = implode("\n", $lines) . "\n" . $question->questionvariables;
        }
    }

    #[\Override]
    public function raw(\question_attempt $qa): string {
        $data = $qa->get_last_qt_data();
        foreach ($data as $name => $value) {
            if (strpos($name, '_') !== 0 && is_scalar($value) && substr($name, -4) !== '_val') {
                return trim((string)$value);
            }
        }
        return parent::raw($qa);
    }
}

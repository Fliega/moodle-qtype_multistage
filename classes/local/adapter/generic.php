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

defined('MOODLE_INTERNAL') || die();

// The question engine is not autoloaded: web service and cron requests do not load it on their own.
global $CFG;
require_once($CFG->libdir . '/questionlib.php');

/**
 * Adapter for any question type: variables in the question text and general feedback.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class generic implements adapter {

    #[\Override]
    public function qtypes(): array {
        return [];
    }

    #[\Override]
    public function supports_ecf(): bool {
        return false;
    }

    #[\Override]
    public function prepare(\question_definition $question, array $vars, $ecfvalue): void {
        $question->questiontext = piping::apply((string)$question->questiontext, $vars);
        $question->generalfeedback = piping::apply((string)$question->generalfeedback, $vars);
        foreach (['correctfeedback', 'partiallycorrectfeedback', 'incorrectfeedback'] as $field) {
            if (isset($question->$field) && is_string($question->$field)) {
                $question->$field = piping::apply($question->$field, $vars);
            }
        }
        if (!empty($question->answers) && is_array($question->answers)) {
            foreach ($question->answers as $answer) {
                if (isset($answer->feedback) && is_string($answer->feedback)) {
                    $answer->feedback = piping::apply($answer->feedback, $vars);
                }
            }
        }
    }

    #[\Override]
    public function after_init(\question_definition $question, array $vars, $ecfvalue): void {
    }

    #[\Override]
    public function raw(\question_attempt $qa): string {
        return (string)$qa->get_response_summary();
    }

    /**
     * Value of a response field, as typed.
     *
     * @param \question_attempt $qa attempt
     * @param string $name field
     * @return string|null
     */
    protected function field(\question_attempt $qa, string $name): ?string {
        $data = $qa->get_last_qt_data();
        return isset($data[$name]) && is_scalar($data[$name]) ? trim((string)$data[$name]) : null;
    }
}

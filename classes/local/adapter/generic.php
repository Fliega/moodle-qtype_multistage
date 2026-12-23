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
        foreach (
            ['questiontext', 'generalfeedback', 'correctfeedback', 'partiallycorrectfeedback',
                'incorrectfeedback'] as $field
        ) {
            $this->pipe($question, $field, $vars);
        }
        if (!empty($question->answers) && is_array($question->answers)) {
            foreach ($question->answers as $answer) {
                $this->pipe($answer, 'feedback', $vars);
            }
        }
    }

    /**
     * Put variables into a text of a question or an answer. The text becomes HTML if it has placeholders.
     *
     * @param object $target question or answer
     * @param string $field name of the text; the format is in the field with "format" added
     * @param array $vars variables
     */
    protected function pipe(object $target, string $field, array $vars): void {
        if (!isset($target->$field) || !is_string($target->$field)) {
            return;
        }
        $oldformat = (int)($target->{$field . 'format'} ?? FORMAT_HTML);
        [$target->$field, $format] = piping::apply_formatted($target->$field, $oldformat, $vars);
        if ($format !== $oldformat) {
            $target->{$field . 'format'} = $format;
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

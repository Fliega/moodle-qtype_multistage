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

defined('MOODLE_INTERNAL') || die();

// The question engine is not autoloaded: web service and cron requests do not load it on their own.
global $CFG;
require_once($CFG->libdir . '/questionlib.php');

/**
 * Puts variables into one question type: texts, answer keys (error carried forward) and raw responses.
 *
 * Plugins can add adapters for their own question types with the
 * {@see \qtype_multistage\hook\collect_adapters} hook.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface adapter {

    /**
     * Question types (qtype names, such as 'numerical') this adapter handles.
     *
     * @return string[]
     */
    public function qtypes(): array;

    /**
     * Can this adapter change the correct answer from earlier stages (error carried forward)?
     *
     * The builder warns teachers who set an error carried forward expression on other types.
     *
     * @return bool
     */
    public function supports_ecf(): bool;

    /**
     * Change the question before it is initialised: texts, answers, variables.
     *
     * Called on the question object of the stage before apply_attempt_state() runs,
     * every time the stage is loaded, so the change never has to be stored.
     *
     * @param \question_definition $question the stage question
     * @param array $vars variables
     * @param mixed $ecfvalue value of the stage's error carried forward expression, or null
     */
    public function prepare(\question_definition $question, array $vars, $ecfvalue): void;

    /**
     * Change the question after it is initialised, for types that set things up in apply_attempt_state().
     *
     * @param \question_definition $question the stage question
     * @param array $vars variables
     * @param mixed $ecfvalue value of the error carried forward expression, or null
     */
    public function after_init(\question_definition $question, array $vars, $ecfvalue): void;

    /**
     * The raw response, such as the number typed.
     *
     * @param \question_attempt $qa the stage attempt
     * @return string
     */
    public function raw(\question_attempt $qa): string;
}

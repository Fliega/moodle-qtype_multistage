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
 * Web services of the multistage question type.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'qtype_multistage_advance_stage' => [
        'classname' => \qtype_multistage\external\advance_stage::class,
        'description' => 'Save, lock, retry or reopen a stage of a multistage question during an attempt.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'qtype_multistage_search_questions' => [
        'classname' => \qtype_multistage\external\search_questions::class,
        'description' => 'Find bank questions that can be used as a stage.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'qtype_multistage_create_child' => [
        'classname' => \qtype_multistage\external\create_child::class,
        'description' => 'Create a stage question from a blueprint.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
];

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

namespace qtype_multistage\event;

/**
 * Event: stage committed in a multistage question.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class stage_committed extends \core\event\base {

    #[\Override]
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'question_attempts';
    }

    #[\Override]
    public static function get_name() {
        return get_string('eventstagecommitted', 'qtype_multistage');
    }

    #[\Override]
    public function get_description() {
        return "The user with id '{$this->userid}' locked stage '{$this->other['stagekey']}' " .
            "of the multistage question attempt with id '{$this->objectid}' (outcome: {$this->other['outcome']}).";
    }

    #[\Override]
    public function get_url() {
        if ($this->contextlevel == CONTEXT_MODULE) {
            return new \moodle_url('/mod/quiz/view.php', ['id' => $this->contextinstanceid]);
        }
        return null;
    }

    #[\Override]
    protected function validate_data() {
        parent::validate_data();
        foreach (['stagekey', 'outcome', 'qubaid', 'slot', 'questionid'] as $key) {
            if (!array_key_exists($key, (array)$this->other)) {
                throw new \coding_exception("The '{$key}' value must be set in other.");
            }
        }
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => 'question_attempts', 'restore' => self::NOT_MAPPED];
    }

    #[\Override]
    public static function get_other_mapping() {
        return [
            'questionid' => ['db' => 'question', 'restore' => 'question'],
            'qubaid' => self::NOT_MAPPED,
            'slot' => self::NOT_MAPPED,
        ];
    }
}

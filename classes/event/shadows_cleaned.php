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
 * Event: the cleanup task deleted stage usages and unused builder questions.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class shadows_cleaned extends \core\event\base {

    #[\Override]
    protected function init() {
        $this->data['crud'] = 'd';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    #[\Override]
    public static function get_name() {
        return get_string('eventshadowscleaned', 'qtype_multistage');
    }

    #[\Override]
    public function get_description() {
        return "An automatic process deleted {$this->other['usages']} unused multistage stage usages and " .
            "{$this->other['questions']} unused builder questions.";
    }

    #[\Override]
    protected function validate_data() {
        parent::validate_data();
        foreach (['usages', 'questions', 'automatic'] as $key) {
            if (!array_key_exists($key, (array)$this->other)) {
                throw new \coding_exception("The '{$key}' value must be set in other.");
            }
        }
    }

    #[\Override]
    public static function get_other_mapping() {
        return false;
    }
}

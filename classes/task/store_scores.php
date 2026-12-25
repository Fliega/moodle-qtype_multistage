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

namespace qtype_multistage\task;

use qtype_multistage\local\engine;

/**
 * Stores the scores of answered but not locked stages for attempts made before version 1.0.12.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class store_scores extends \core\task\adhoc_task {
    /** @var int Usages handled per run. */
    public const BATCH = 500;

    #[\Override]
    public function get_name() {
        return get_string('taskstorescores', 'qtype_multistage');
    }

    #[\Override]
    public function execute() {
        global $DB;
        $last = (int)($this->get_custom_data()->last ?? 0);
        $rows = $DB->get_records_sql("
                SELECT DISTINCT qa.questionusageid
                  FROM {qtype_multistage_shadows} s
                  JOIN {question_attempts} qa ON qa.id = s.questionattemptid
                 WHERE qa.questionusageid > ?
              ORDER BY qa.questionusageid", [$last], 0, self::BATCH);
        $changed = 0;
        foreach (array_keys($rows) as $qubaid) {
            $last = (int)$qubaid;
            try {
                $changed += engine::store_active_fractions($last);
            } catch (\Throwable $e) {
                // One damaged attempt must not stop the others.
                mtrace("Multistage: usage {$last} skipped: " . $e->getMessage());
            }
            engine::reset_cache();
        }
        mtrace("Multistage: scores of {$changed} attempt(s) stored.");
        if (count($rows) === self::BATCH) {
            $next = new self();
            $next->set_custom_data(['last' => $last]);
            \core\task\manager::queue_adhoc_task($next, true);
        }
    }
}

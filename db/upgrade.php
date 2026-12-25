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
 * Upgrade steps for the multistage question type.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin.
 *
 * @param int $oldversion the version we are upgrading from
 * @return bool
 */
function xmldb_qtype_multistage_upgrade($oldversion): bool {
    global $DB;
    require_once(__DIR__ . '/upgradelib.php');

    if ($oldversion < 2026121201) {
        // Sites that had an earlier, different multistage build keep its tables: bring them in line.
        foreach (qtype_multistage_repair_schema() as $message) {
            mtrace('qtype_multistage: ' . $message);
        }
        upgrade_plugin_savepoint(true, 2026121201, 'qtype', 'multistage');
    }

    if ($oldversion < 2026122301) {
        // A regrade keeps only variables without an underscore, except in the first step.
        $DB->execute(
            "UPDATE {question_attempt_step_data}
                SET name = :newname
              WHERE name = :oldname
                    AND attemptstepid IN (SELECT s.id
                                            FROM {question_attempt_steps} s
                                            JOIN {question_attempts} qa ON qa.id = s.questionattemptid
                                            JOIN {question} q ON q.id = qa.questionid
                                           WHERE s.sequencenumber > 0 AND q.qtype = :qtype)",
            ['newname' => 'state', 'oldname' => '_state', 'qtype' => 'multistage']
        );
        upgrade_plugin_savepoint(true, 2026122301, 'qtype', 'multistage');
    }

    if ($oldversion < 2026122501) {
        // Stored attempts get the score of a stage that was answered but not locked, so that a backup contains it.
        \core\task\manager::queue_adhoc_task(new \qtype_multistage\task\store_scores(), true);
        upgrade_plugin_savepoint(true, 2026122501, 'qtype', 'multistage');
    }

    return true;
}

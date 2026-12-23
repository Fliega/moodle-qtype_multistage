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

use qtype_multistage\local\children;
use qtype_multistage\local\engine;

defined('MOODLE_INTERNAL') || die();

// The question engine is not autoloaded: web service and cron requests do not load it on their own.
global $CFG;
require_once($CFG->libdir . '/questionlib.php');

/**
 * Deletes stage usages whose attempt is gone and builder questions no stage uses.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup extends \core\task\scheduled_task {
    /** @var int Days before an unused usage or builder question is removed. */
    public const GRACEDAYS = 7;

    /** @var int Most items handled per run. */
    public const BATCH = 1000;

    #[\Override]
    public function get_name() {
        return get_string('taskcleanup', 'qtype_multistage');
    }

    #[\Override]
    public function execute() {
        global $DB;
        $start = microtime(true);
        $cutoff = time() - self::GRACEDAYS * DAYSECS;

        // Usages of attempts that were deleted, for example with their quiz attempt.
        $orphans = $DB->get_fieldset_sql("
                SELECT s.questionusageid
                  FROM {qtype_multistage_shadows} s
             LEFT JOIN {question_attempts} qa ON qa.id = s.questionattemptid
                 WHERE s.questionattemptid IS NOT NULL AND qa.id IS NULL", [], 0, self::BATCH);
        // Usages never opened by their attempt. Opening the question later creates a new one.
        $unbound = $DB->get_fieldset_select(
            'qtype_multistage_shadows',
            'questionusageid',
            'questionattemptid IS NULL AND timecreated < ?',
            [$cutoff],
            0,
            self::BATCH
        );
        $usages = array_unique(array_merge($orphans, $unbound));
        engine::delete_shadows($usages);
        // Registry rows whose usage disappeared some other way.
        $DB->delete_records_select(
            'qtype_multistage_shadows',
            'NOT EXISTS (SELECT 1 FROM {question_usages} qu WHERE qu.id = {qtype_multistage_shadows}.questionusageid)'
        );

        $unused = $DB->get_fieldset_sql(
            "
                SELECT q.id
                  FROM {question} q
                  JOIN {question_versions} qv ON qv.questionid = q.id
                  JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
             LEFT JOIN {qtype_multistage_stages} st ON st.childquestionid = q.id
                 WHERE qc.idnumber = ? AND q.timecreated < ? AND st.id IS NULL",
            [children::IDNUMBER, $cutoff],
            0,
            self::BATCH
        );
        children::delete_unused($unused);

        mtrace(sprintf(
            'Multistage cleanup: %d stage usages and %d unused builder questions removed in %.1f s.',
            count($usages),
            count($unused),
            microtime(true) - $start
        ));
        if ($usages || $unused) {
            \qtype_multistage\event\shadows_cleaned::create([
                'context' => \context_system::instance(),
                'userid' => 0,
                'other' => ['usages' => count($usages), 'questions' => count($unused), 'automatic' => true],
            ])->trigger();
        }
    }
}

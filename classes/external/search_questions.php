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

namespace qtype_multistage\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use qtype_multistage\local\children;
use qtype_multistage\local\plain_text;

defined('MOODLE_INTERNAL') || die();

// The question engine is not autoloaded: web service and cron requests do not load it on their own.
global $CFG;
require_once($CFG->libdir . '/questionlib.php');

/**
 * Find bank questions to use as stages: the bank being edited and the other banks of the course.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class search_questions extends external_api {
    /** @var int Most results returned. */
    public const LIMIT = 50;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Context of the multistage question'),
            'query' => new external_value(PARAM_RAW, 'Words in the name or text', VALUE_DEFAULT, ''),
            'qtype' => new external_value(PARAM_PLUGIN, 'Only this question type', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Search.
     *
     * @param int $contextid context
     * @param string $query words
     * @param string $qtype question type
     * @return array
     */
    public static function execute(int $contextid, string $query = '', string $qtype = ''): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), compact('contextid', 'query', 'qtype'));
        $context = \context::instance_by_id($params['contextid']);
        self::validate_context($context);
        require_capability('moodle/question:add', $context);

        $contexts = [$context->id => $context];
        $banks = [];
        $coursecontext = $context->get_course_context(false);
        if ($coursecontext) {
            $modinfo = get_fast_modinfo($coursecontext->instanceid);
            foreach (['qbank', 'quiz'] as $modname) {
                foreach ($modinfo->get_instances_of($modname) as $cm) {
                    $cmcontext = \context_module::instance($cm->id);
                    if ($cm->uservisible && has_capability('moodle/question:useall', $cmcontext)) {
                        $contexts[$cmcontext->id] = $cmcontext;
                        $banks[$cmcontext->id] = plain_text::format($cm->name, ['context' => $cmcontext]);
                    }
                }
            }
        }
        if (!has_capability('moodle/question:useall', $context)) {
            unset($contexts[$context->id]);
        }
        if (!$contexts) {
            return ['questions' => [], 'more' => false];
        }
        [$incontexts, $sqlparams] = $DB->get_in_or_equal(array_keys($contexts), SQL_PARAMS_NAMED, 'ctx');
        [$notqtypes, $qtparams] = $DB->get_in_or_equal(children::EXCLUDED, SQL_PARAMS_NAMED, 'qt', false);
        $sqlparams += $qtparams + ['ready' => \core_question\local\bank\question_version_status::QUESTION_STATUS_READY,
            'own' => children::IDNUMBER];
        $where = '';
        if (trim($params['query']) !== '') {
            $where .= ' AND (' . $DB->sql_like('q.name', ':q1', false) . ' OR ' . $DB->sql_like('q.questiontext', ':q2', false)
                . ')';
            $sqlparams['q1'] = $sqlparams['q2'] = '%' . $DB->sql_like_escape(trim($params['query'])) . '%';
        }
        if ($params['qtype'] !== '') {
            $where .= ' AND q.qtype = :qtype';
            $sqlparams['qtype'] = $params['qtype'];
        }
        $sql = "SELECT q.id, q.name, q.qtype, qv.version, qc.name AS categoryname, qc.contextid
                  FROM {question} q
                  JOIN {question_versions} qv ON qv.questionid = q.id
                  JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                 WHERE qc.contextid $incontexts
                   AND q.parent = 0
                   AND q.qtype $notqtypes
                   AND qv.status = :ready
                   AND (qc.idnumber IS NULL OR qc.idnumber <> :own)
                   AND qv.version = (SELECT MAX(v.version) FROM {question_versions} v
                                      WHERE v.questionbankentryid = qbe.id)
                       $where
              ORDER BY q.name, q.id";
        $rows = $DB->get_records_sql($sql, $sqlparams, 0, self::LIMIT + 1);
        $out = [];
        foreach (array_slice($rows, 0, self::LIMIT) as $row) {
            $out[] = [
                'id' => (int)$row->id,
                'name' => plain_text::format($row->name),
                'qtype' => $row->qtype,
                'qtypename' => \question_bank::get_qtype_name($row->qtype),
                'version' => (int)$row->version,
                'category' => plain_text::format($row->categoryname),
                'bank' => $banks[$row->contextid] ?? $contexts[$row->contextid]->get_context_name(false, true, false),
            ];
        }
        return ['questions' => $out, 'more' => count($rows) > self::LIMIT];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'questions' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Question id'),
                'name' => new external_value(PARAM_RAW, 'Name as plain text'),
                'qtype' => new external_value(PARAM_PLUGIN, 'Question type'),
                'qtypename' => new external_value(PARAM_TEXT, 'Question type name'),
                'version' => new external_value(PARAM_INT, 'Version'),
                'category' => new external_value(PARAM_RAW, 'Category as plain text'),
                'bank' => new external_value(PARAM_RAW, 'Question bank as plain text'),
            ])),
            'more' => new external_value(PARAM_BOOL, 'More questions match; refine the search'),
        ]);
    }
}

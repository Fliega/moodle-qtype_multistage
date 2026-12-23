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
 * Multistage question type class.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/questionlib.php');

use qtype_multistage\local\children;
use qtype_multistage\local\graph;

/**
 * The multistage question type: stages from the bank, joined by branching rules.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_multistage extends question_type {
    /** @var string[] Option fields stored in qtype_multistage_options. */
    public const OPTIONFIELDS = ['navmode', 'backtrackpenalty', 'feedbackmode', 'grademethod', 'pathmultiplier',
        'retrypenalty', 'ecfmode', 'showtimeline'];

    /** @var array Defaults for new questions. */
    public const DEFAULTS = ['navmode' => 'strict', 'backtrackpenalty' => 0.1, 'feedbackmode' => 'immediate',
        'grademethod' => 'weighted', 'pathmultiplier' => 1.1, 'retrypenalty' => 0.1, 'ecfmode' => 'dynamic',
        'showtimeline' => 1];

    #[\Override]
    public function is_usable_by_random() {
        return true;
    }

    #[\Override]
    public function can_analyse_responses() {
        return false;
    }

    #[\Override]
    public function get_question_options($question) {
        global $DB;
        parent::get_question_options($question);
        $options = $DB->get_record('qtype_multistage_options', ['questionid' => $question->id]);
        if (!$options) {
            $options = (object)self::DEFAULTS;
        }
        $question->options = $question->options ?? new stdClass();
        foreach (self::OPTIONFIELDS as $field) {
            $question->options->$field = $options->$field;
        }
        $stages = $DB->get_records('qtype_multistage_stages', ['questionid' => $question->id], 'sortorder, id');
        foreach ($stages as $stage) {
            $stage->transitions = [];
        }
        if ($stages) {
            [$in, $params] = $DB->get_in_or_equal(array_keys($stages));
            foreach (
                $DB->get_records_select(
                    'qtype_multistage_transitions',
                    "fromstageid $in",
                    $params,
                    'sortorder, id'
                ) as $t
            ) {
                $stages[$t->fromstageid]->transitions[] = $t;
            }
        }
        $question->options->stages = array_values($stages);
        return true;
    }

    #[\Override]
    public function save_defaults_for_new_questions(stdClass $fromform): void {
        parent::save_defaults_for_new_questions($fromform);
        foreach (['navmode', 'feedbackmode', 'grademethod', 'ecfmode', 'showtimeline'] as $field) {
            if (isset($fromform->$field)) {
                $this->set_default_value($field, $fromform->$field);
            }
        }
    }

    #[\Override]
    public function save_question_options($fromform) {
        global $DB;
        $options = $DB->get_record('qtype_multistage_options', ['questionid' => $fromform->id]);
        if (!$options) {
            $options = (object)['questionid' => $fromform->id];
            $options->id = $DB->insert_record('qtype_multistage_options', (object)(['questionid' => $fromform->id]
                + self::DEFAULTS));
        }
        foreach (self::OPTIONFIELDS as $field) {
            $options->$field = $fromform->$field ?? self::DEFAULTS[$field];
        }
        $DB->update_record('qtype_multistage_options', $options);

        $graph = isset($fromform->definition) ? graph::from_json((string)$fromform->definition)
            : graph::from_records($fromform->options->stages ?? []);
        $this->delete_stages($fromform->id);

        $ids = [];
        $order = 0;
        foreach ($graph->stages as $key => $stage) {
            $ids[$key] = $DB->insert_record('qtype_multistage_stages', (object)[
                'questionid' => $fromform->id,
                'stagekey' => $stage->key,
                'title' => $stage->title,
                'childquestionid' => $stage->childquestionid,
                'alwayslatest' => $stage->alwayslatest,
                'contextintro' => $stage->intro,
                'contextintroformat' => $stage->introformat ?: FORMAT_MARKDOWN,
                'weight' => $stage->weight,
                'isinitial' => $stage->initial,
                'maxretries' => $stage->maxretries,
                'ecfexpr' => $stage->ecf !== '' ? $stage->ecf : null,
                'exportsjson' => $stage->exports ? json_encode($stage->exports, JSON_UNESCAPED_UNICODE) : null,
                'isoptimal' => $stage->optimal,
                'sortorder' => $order++,
            ]);
            children::hide_if_own($stage->childquestionid);
        }
        foreach ($graph->stages as $key => $stage) {
            foreach (array_values($stage->transitions) as $i => $t) {
                $DB->insert_record('qtype_multistage_transitions', (object)[
                    'fromstageid' => $ids[$key],
                    'tostageid' => $t->to !== null ? ($ids[$t->to] ?? null) : null,
                    'sortorder' => $i,
                    'conditiontype' => $t->type,
                    'conditionvalue' => $t->value !== '' ? $t->value : null,
                    'setvarsjson' => $t->setvars ? json_encode($t->setvars, JSON_UNESCAPED_UNICODE) : null,
                    'pathpenalty' => $t->penalty,
                ]);
            }
        }
        return true;
    }

    /**
     * Delete the stages and rules of one question version.
     *
     * @param int $questionid question id
     * @return int[] child question ids the stages used
     */
    private function delete_stages(int $questionid): array {
        global $DB;
        $stages = $DB->get_records('qtype_multistage_stages', ['questionid' => $questionid], '', 'id, childquestionid');
        if ($stages) {
            [$in, $params] = $DB->get_in_or_equal(array_keys($stages));
            $DB->delete_records_select('qtype_multistage_transitions', "fromstageid $in", $params);
            $DB->delete_records('qtype_multistage_stages', ['questionid' => $questionid]);
        }
        return array_map(fn($s) => (int)$s->childquestionid, $stages);
    }

    #[\Override]
    public function delete_question($questionid, $contextid) {
        global $DB;
        $children = $this->delete_stages((int)$questionid);
        $DB->delete_records('qtype_multistage_options', ['questionid' => $questionid]);
        parent::delete_question($questionid, $contextid);
        // Builder questions no other version uses go too; questions picked from the bank stay.
        children::delete_unused($children);
    }

    #[\Override]
    protected function initialise_question_instance(question_definition $question, $questiondata) {
        parent::initialise_question_instance($question, $questiondata);
        $question->options = new stdClass();
        foreach (self::OPTIONFIELDS as $field) {
            $question->options->$field = $questiondata->options->$field ?? self::DEFAULTS[$field];
        }
        $question->graph = graph::from_records($questiondata->options->stages ?? []);
    }

    #[\Override]
    public function get_random_guess_score($questiondata) {
        return null;
    }

    #[\Override]
    public function get_possible_responses($questiondata) {
        return [];
    }

    #[\Override]
    public function extra_question_fields() {
        return null;
    }

    #[\Override]
    public function export_to_xml($question, qformat_xml $format, $extra = null) {
        $out = '';
        foreach (self::OPTIONFIELDS as $field) {
            $out .= "    <{$field}>" . $format->xml_escape((string)$question->options->$field) . "</{$field}>\n";
        }
        $graph = graph::from_records($question->options->stages ?? []);
        $children = children::describe(array_map(fn($s) => $s->childquestionid, $graph->stages));
        $refs = [];
        foreach ($graph->stages as $stage) {
            $refs[$stage->key] = $this->child_reference($stage->childquestionid, $children);
        }
        $out .= "    <stages>" . $format->xml_escape(json_encode(['graph' => json_decode($graph->to_json()),
            'children' => $refs], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "</stages>\n";
        return $out;
    }

    /**
     * How an exported stage refers to its question: id number and name, so it can be found after import.
     *
     * @param int $questionid question id
     * @param array $children described children
     * @return array
     */
    private function child_reference(int $questionid, array $children): array {
        global $DB;
        $entry = $DB->get_record_sql("SELECT qbe.idnumber
                                        FROM {question_versions} qv
                                        JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                                       WHERE qv.questionid = ?", [$questionid]);
        return ['idnumber' => $entry->idnumber ?? null, 'name' => $children[$questionid]['name'] ?? '',
            'qtype' => $children[$questionid]['qtype'] ?? ''];
    }

    #[\Override]
    public function import_from_xml($data, $question, qformat_xml $format, $extra = null) {
        global $DB, $OUTPUT;
        if (!isset($data['@']['type']) || $data['@']['type'] !== 'multistage') {
            return false;
        }
        $question = $format->import_headers($data);
        $question->qtype = 'multistage';
        foreach (self::OPTIONFIELDS as $field) {
            $question->$field = $format->getpath($data, ['#', $field, 0, '#'], self::DEFAULTS[$field]);
        }
        $payload = json_decode($format->getpath($data, ['#', 'stages', 0, '#'], '{}'));
        $stages = $payload->graph->stages ?? [];
        $contextid = $format->category->contextid ?? null;
        foreach ($stages as $stage) {
            $ref = $payload->children->{$stage->key} ?? null;
            $stage->childquestionid = 0;
            if ($ref && !empty($ref->idnumber) && $contextid) {
                // Look the stage question up by its id number in the bank the question is imported into.
                $stage->childquestionid = (int)$DB->get_field_sql("
                        SELECT MAX(qv.questionid)
                          FROM {question_bank_entries} qbe
                          JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                          JOIN {question_versions} qv ON qv.questionbankentryid = qbe.id
                         WHERE qc.contextid = ? AND qbe.idnumber = ?", [$contextid, $ref->idnumber]);
            }
            if (!$stage->childquestionid) {
                // The method qformat_default::error() is protected: show the reason ourselves, then decline the question.
                echo $OUTPUT->notification(get_string(
                    'importchildmissing',
                    'qtype_multistage',
                    ['stage' => s($stage->title), 'name' => s($ref->name ?? '')]
                ) . ' (' . s($question->name) . ')', 'error');
                return false;
            }
        }
        $question->definition = json_encode(['stages' => $stages]);
        return $question;
    }
}

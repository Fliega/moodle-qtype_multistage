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

namespace qtype_multistage\local;

use core_question\local\bank\question_version_status;

defined('MOODLE_INTERNAL') || die();

// The question engine is not autoloaded: web service and cron requests do not load it on their own.
global $CFG;
require_once($CFG->libdir . '/questionlib.php');

/**
 * Stage questions: the category for questions made in the builder, checks and blueprints.
 *
 * Stages can use any question from the bank. Questions created in the builder go to a
 * category of their own and are hidden, so they do not clutter the bank or random questions.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class children {
    /** @var string idnumber of the category for questions made in the builder. */
    public const IDNUMBER = 'qtype_multistage_children';

    /** @var string[] Question types that cannot be a stage. */
    public const EXCLUDED = ['multistage', 'random', 'randomsamatch', 'missingtype'];

    /** @var string[] Question types the blueprint import can create. */
    public const BLUEPRINT = ['multichoice', 'truefalse', 'shortanswer', 'numerical', 'essay'];

    /**
     * The category for builder questions in a context, created when needed.
     *
     * @param int $contextid question bank context
     * @return \stdClass category record
     */
    public static function category(int $contextid): \stdClass {
        global $DB;
        $category = $DB->get_record('question_categories', ['contextid' => $contextid, 'idnumber' => self::IDNUMBER]);
        if ($category) {
            return $category;
        }
        $top = question_get_top_category($contextid, true);
        $category = (object)[
            'name' => get_string('childcategory', 'qtype_multistage'),
            'info' => get_string('childcategoryinfo', 'qtype_multistage'),
            'infoformat' => FORMAT_HTML,
            'contextid' => $contextid,
            'parent' => $top->id,
            'sortorder' => 999,
            'stamp' => make_unique_id_code(),
            'idnumber' => self::IDNUMBER,
        ];
        $category->id = $DB->insert_record('question_categories', $category);
        return $category;
    }

    /**
     * Address the question editor returns to. It carries the session key, because the page can hide a question.
     *
     * @return string local address
     */
    public static function return_url(): string {
        return '/question/type/multistage/childsaved.php?sesskey=' . sesskey();
    }

    /**
     * Is the question in a builder category?
     *
     * @param int $questionid question id
     * @return bool
     */
    public static function is_own(int $questionid): bool {
        global $DB;
        $sql = "SELECT 1
                  FROM {question_versions} qv
                  JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                 WHERE qv.questionid = :id AND qc.idnumber = :idnumber";
        return $DB->record_exists_sql($sql, ['id' => $questionid, 'idnumber' => self::IDNUMBER]);
    }

    /**
     * Hide a builder question from the bank. Bank questions picked by the teacher are left alone.
     *
     * @param int $questionid question id
     */
    public static function hide_if_own(int $questionid): void {
        global $DB;
        if (self::is_own($questionid)) {
            $DB->set_field(
                'question_versions',
                'status',
                question_version_status::QUESTION_STATUS_HIDDEN,
                ['questionid' => $questionid]
            );
            \question_bank::notify_question_edited($questionid);
        }
    }

    /**
     * Labels for the builder.
     *
     * @param int[] $ids question ids
     * @return array id => ['id', 'name', 'qtype', 'qtypename', 'version', 'own', 'cmid', 'contextid']
     */
    public static function describe(array $ids): array {
        global $DB;
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $sql = "SELECT q.id, q.name, q.qtype, qv.version, qc.idnumber AS catidnumber, qc.contextid
                  FROM {question} q
                  JOIN {question_versions} qv ON qv.questionid = q.id
                  JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                 WHERE q.id $in";
        $out = [];
        foreach ($DB->get_records_sql($sql, $params) as $row) {
            $context = \context::instance_by_id($row->contextid, IGNORE_MISSING);
            $installed = \question_bank::is_qtype_installed($row->qtype);
            $out[(int)$row->id] = [
                'id' => (int)$row->id,
                'name' => plain_text::format($row->name),
                'qtype' => $row->qtype,
                'qtypename' => $installed ? \question_bank::get_qtype_name($row->qtype) : $row->qtype,
                'installed' => $installed,
                'version' => (int)$row->version,
                'own' => $row->catidnumber === self::IDNUMBER,
                'contextid' => (int)$row->contextid,
                'cmid' => $context && $context->contextlevel == CONTEXT_MODULE ? (int)$context->instanceid : 0,
            ];
        }
        return $out;
    }

    /**
     * Check that a question may be used as a stage by the current user.
     *
     * @param int $questionid question id
     * @return string|null message that says what is wrong, or null when it is fine
     */
    public static function check(int $questionid): ?string {
        global $DB;
        $question = $DB->get_record('question', ['id' => $questionid], 'id, qtype, name');
        if (!$question) {
            return get_string('errchildmissing', 'qtype_multistage', $questionid);
        }
        $a = ['name' => s(plain_text::format($question->name)), 'qtype' => s($question->qtype)];
        if (!\question_bank::is_qtype_installed($question->qtype)) {
            // Usually a third-party question type that was removed or is not installed on this site.
            return get_string('errchildtypemissing', 'qtype_multistage', $a);
        }
        if (in_array($question->qtype, self::EXCLUDED, true)) {
            return get_string('errchildtype', 'qtype_multistage', $a + ['qtypename' => \question_bank::get_qtype_name(
                $question->qtype
            )]);
        }
        if (!question_has_capability_on($questionid, 'use')) {
            return get_string('errchildaccess', 'qtype_multistage', $a);
        }
        return null;
    }

    /**
     * The question an imported stage uses.
     *
     * Only a question of the target bank counts, and only when nothing about it is in doubt: one single question has the
     * ID number, it has the same type as in the file, and the importing person could also choose it in the form.
     *
     * @param mixed $reference what the file says about the question: idnumber, name and qtype
     * @param int $contextid context of the question bank the file is imported into
     * @return int question id, or 0 when the stage has to stay without a question
     */
    public static function find_for_import(mixed $reference, int $contextid): int {
        global $DB;
        $idnumber = $reference->idnumber ?? null;
        $qtype = $reference->qtype ?? null;
        if (!$contextid || !is_scalar($idnumber) || (string)$idnumber === '' || !is_string($qtype)) {
            return 0;
        }
        // ID numbers are unique inside of a category only.
        $entries = $DB->get_fieldset_sql("
                SELECT qbe.id
                  FROM {question_bank_entries} qbe
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                 WHERE qc.contextid = ? AND qbe.idnumber = ?", [$contextid, (string)$idnumber]);
        if (count($entries) !== 1) {
            return 0;
        }
        $versions = $DB->get_records_sql("
                SELECT q.id, q.qtype
                  FROM {question_versions} qv
                  JOIN {question} q ON q.id = qv.questionid
                 WHERE qv.questionbankentryid = ? AND qv.status <> ?
              ORDER BY qv.version DESC", [reset($entries), question_version_status::QUESTION_STATUS_DRAFT], 0, 1);
        $question = reset($versions);
        if (!$question || $question->qtype !== $qtype || self::check((int)$question->id) !== null) {
            return 0;
        }
        return (int)$question->id;
    }

    /**
     * Question types offered in the builder.
     *
     * @return array list of ['name', 'label', 'blueprint']
     */
    public static function available_qtypes(): array {
        $out = [];
        foreach (\question_bank::get_creatable_qtypes() as $name => $qtype) {
            if (in_array($name, self::EXCLUDED, true)) {
                continue;
            }
            $out[] = ['name' => $name, 'label' => $qtype->local_name(),
                'blueprint' => in_array($name, self::BLUEPRINT, true)];
        }
        return $out;
    }

    /**
     * Refuse a blueprint with values the question types cannot store.
     *
     * @param \stdClass $blueprint blueprint
     */
    private static function check_blueprint(\stdClass $blueprint): void {
        global $CFG;
        require_once($CFG->dirroot . '/question/type/numerical/questiontype.php');
        $answers = array_filter((array)($blueprint->answers ?? []), 'is_object');
        foreach ([$blueprint, ...$answers] as $part) {
            foreach (['name', 'text', 'feedback', 'graderinfo', 'answer', 'fraction', 'tolerance'] as $field) {
                if (!is_scalar($part->$field ?? '')) {
                    throw new \invalid_parameter_exception('Blueprint field ' . $field . ' must be a text or a number');
                }
            }
        }
        if ($blueprint->qtype !== 'numerical') {
            return;
        }
        $numbers = new \qtype_numerical_answer_processor([]);
        foreach ($answers as $answer) {
            $value = trim((string)($answer->answer ?? ''));
            if (!in_array($value, ['', '*'], true) && !is_finite((float)($numbers->apply_units($value)[0] ?? NAN))) {
                throw new \moodle_exception('errblueprintnumber', 'qtype_multistage', '', $value);
            }
        }
    }

    /**
     * Create a stage question from a blueprint, in the builder category of a context.
     *
     * A blueprint is plain data such as {"qtype": "numerical", "name": "Bolus", "text": "...",
     * "answers": [{"answer": "54000", "fraction": 1, "tolerance": 1080}]}.
     *
     * @param int $contextid question bank context
     * @param \stdClass $blueprint blueprint
     * @return int new question id
     */
    public static function create_from_blueprint(int $contextid, \stdClass $blueprint): int {
        $qtype = (string)($blueprint->qtype ?? '');
        if (!in_array($qtype, self::BLUEPRINT, true) || !\question_bank::is_qtype_installed($qtype)) {
            throw new \invalid_parameter_exception('Unsupported blueprint question type');
        }
        if (\context::instance_by_id($contextid)->contextlevel !== CONTEXT_MODULE) {
            throw new \invalid_parameter_exception('Questions can only be created in a question bank or an activity');
        }
        self::check_blueprint($blueprint);
        $category = self::category($contextid);
        $text = (string)($blueprint->text ?? '');
        $html = fn(string $t) => ['text' => $t, 'format' => FORMAT_HTML];
        $form = (object)[
            'category' => $category->id . ',' . $contextid,
            'name' => \core_text::substr(plain_text::clean((string)($blueprint->name ?? '')), 0, 255)
                ?: get_string('newstagequestion', 'qtype_multistage'),
            'questiontext' => $html(format_text($text, FORMAT_MARKDOWN, ['noclean' => false, 'para' => false])),
            'generalfeedback' => $html((string)($blueprint->feedback ?? '')),
            'defaultmark' => 1,
            'penalty' => 0.3333333,
            'qtype' => $qtype,
            'status' => question_version_status::QUESTION_STATUS_HIDDEN,
        ];
        $answers = [];
        foreach ((array)($blueprint->answers ?? []) as $answer) {
            if (is_object($answer) && trim((string)($answer->answer ?? '')) !== '') {
                $answers[] = $answer;
            }
        }
        switch ($qtype) {
            case 'truefalse':
                $form->correctanswer = !empty($blueprint->correct) ? '1' : '0';
                $form->feedbacktrue = $html('');
                $form->feedbackfalse = $html('');
                $form->showstandardinstruction = 0;
                $form->penalty = 1;
                break;
            case 'essay':
                $form->responseformat = 'editor';
                $form->responserequired = 1;
                $form->responsefieldlines = 10;
                $form->minwordlimit = '';
                $form->maxwordlimit = '';
                $form->attachments = 0;
                $form->attachmentsrequired = 0;
                $form->maxbytes = 0;
                $form->filetypeslist = '';
                $form->graderinfo = $html((string)($blueprint->graderinfo ?? ''));
                $form->responsetemplate = $html('');
                break;
            case 'shortanswer':
            case 'numerical':
            case 'multichoice':
                if (!$answers) {
                    throw new \invalid_parameter_exception('A blueprint question needs answers');
                }
                $form->answer = [];
                $form->fraction = [];
                $form->feedback = [];
                $form->tolerance = [];
                foreach ($answers as $i => $answer) {
                    $value = trim((string)$answer->answer);
                    $form->answer[$i] = $qtype === 'multichoice' ? ['text' => s($value), 'format' => FORMAT_HTML] : $value;
                    $form->fraction[$i] = (string)max(-1, min(1, (float)($answer->fraction ?? 0)));
                    $form->feedback[$i] = $html(s((string)($answer->feedback ?? '')));
                    $form->tolerance[$i] = (string)abs((float)($answer->tolerance ?? 0));
                }
                $form->noanswers = count($answers);
                if ($qtype === 'shortanswer') {
                    $form->usecase = 0;
                } else if ($qtype === 'numerical') {
                    $form->unitrole = '3';
                    $form->unitpenalty = 0.1;
                    $form->unitgradingtypes = '1';
                    $form->unitsleft = '0';
                    $form->nounits = 1;
                    $form->multiplier = ['1.0'];
                } else {
                    $form->single = '1';
                    $form->shuffleanswers = 1;
                    $form->answernumbering = 'abc';
                    $form->showstandardinstruction = 0;
                    $form->shownumcorrect = 0;
                    $form->correctfeedback = $html('');
                    $form->partiallycorrectfeedback = $html('');
                    $form->incorrectfeedback = $html('');
                }
                break;
        }
        $question = (object)['category' => $category->id, 'qtype' => $qtype, 'createdby' => 0, 'idnumber' => null,
            'status' => question_version_status::QUESTION_STATUS_HIDDEN];
        $saved = \question_bank::get_qtype($qtype)->save_question($question, $form);
        self::hide_if_own((int)$saved->id);
        return (int)$saved->id;
    }

    /**
     * Delete builder questions no stage uses any more.
     *
     * @param int[] $questionids candidate question ids
     */
    public static function delete_unused(array $questionids): void {
        global $DB;
        foreach (array_unique(array_map('intval', $questionids)) as $id) {
            if ($id && self::is_own($id) && !$DB->record_exists('qtype_multistage_stages', ['childquestionid' => $id])) {
                // Core keeps questions that attempts use, and only hides them.
                question_delete_question($id);
            }
        }
    }
}

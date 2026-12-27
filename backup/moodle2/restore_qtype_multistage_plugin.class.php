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
 * Restore of multistage questions.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restores multistage questions and points their stages at the restored stage questions.
 *
 * Stage question ids are mapped in after_execute_question(), when every question of the
 * backup has been restored, because a stage question may come after its multistage question.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_qtype_multistage_plugin extends restore_qtype_plugin {
    /**
     * Paths of the question type inside the question. The parent class finds this method by its name.
     *
     * @return restore_path_element[]
     */
    protected function define_question_plugin_structure() {
        return [
            new restore_path_element('multistage', $this->get_pathfor('/multistage')),
            new restore_path_element('multistage_stage', $this->get_pathfor('/stages/stage')),
            new restore_path_element('multistage_transition', $this->get_pathfor('/stages/stage/transitions/transition')),
        ];
    }

    /**
     * Was the current question created by this restore (not matched to an existing one)?
     *
     * @return bool
     */
    private function created(): bool {
        return (bool)$this->get_mappingid('question_created', $this->get_old_parentid('question'));
    }

    /**
     * Options.
     *
     * @param array $data data
     */
    public function process_multistage($data) {
        global $DB;
        if (!$this->created()) {
            return;
        }
        $data = (object)$data;
        $data->questionid = $this->get_new_parentid('question');
        $DB->insert_record('qtype_multistage_options', $data);
    }

    /**
     * A stage. The stage question id is mapped later.
     *
     * @param array $data data
     */
    public function process_multistage_stage($data) {
        global $DB;
        if (!$this->created()) {
            return;
        }
        $data = (object)$data;
        $oldid = $data->id;
        $data->questionid = $this->get_new_parentid('question');
        $newid = $DB->insert_record('qtype_multistage_stages', $data);
        $this->set_mapping('qtype_multistage_stage', $oldid, $newid);
    }

    /**
     * A rule. The target stage is mapped later, as it may come after this rule.
     *
     * @param array $data data
     */
    public function process_multistage_transition($data) {
        global $DB;
        if (!$this->created()) {
            return;
        }
        $data = (object)$data;
        $oldid = $data->id;
        $data->fromstageid = $this->get_mappingid('qtype_multistage_stage', $data->fromstageid);
        $newid = $DB->insert_record('qtype_multistage_transitions', $data);
        $this->set_mapping('qtype_multistage_transition', $oldid, $newid);
    }

    /**
     * Map stage questions and rule targets once all questions exist.
     */
    public function after_execute_question() {
        global $DB;
        $stages = $DB->get_recordset_sql("
                SELECT st.id, st.childquestionid, st.stagekey, st.questionid
                  FROM {qtype_multistage_stages} st
                  JOIN {backup_ids_temp} bi ON bi.newitemid = st.questionid
                 WHERE bi.backupid = ? AND bi.itemname = 'question_created'", [$this->get_restoreid()]);
        foreach ($stages as $stage) {
            $child = $this->stage_question((int)$stage->childquestionid);
            if (!$child) {
                $this->task->log('Multistage question ' . $stage->questionid . ': the question of stage ' .
                    $stage->stagekey . ' is not in the backup or cannot be used. Choose another one.', backup::LOG_WARNING);
            }
            if ($child !== (int)$stage->childquestionid) {
                $DB->set_field('qtype_multistage_stages', 'childquestionid', $child, ['id' => $stage->id]);
            }
            $transitions = $DB->get_records('qtype_multistage_transitions', ['fromstageid' => $stage->id]);
            foreach ($transitions as $t) {
                if ($t->tostageid) {
                    $DB->set_field(
                        'qtype_multistage_transitions',
                        'tostageid',
                        $this->get_mappingid('qtype_multistage_stage', $t->tostageid) ?: null,
                        ['id' => $t->id]
                    );
                }
            }
        }
        $stages->close();
    }

    /**
     * The question a restored stage uses.
     *
     * A question outside the backup is only kept on the same site, and only if the restoring user could also
     * choose it in the form. On another site the same id belongs to an unrelated question.
     *
     * @param int $oldid question id in the backup
     * @return int question id, or 0 when the stage has to stay without a question
     */
    private function stage_question(int $oldid): int {
        global $DB;
        $newid = (int)$this->get_mappingid('question', $oldid);
        if (!$newid && !$this->task->is_samesite()) {
            return 0;
        }
        $question = $DB->get_record_sql("
                SELECT q.id, q.qtype, q.createdby, qc.contextid
                  FROM {question} q
                  JOIN {question_versions} qv ON qv.questionid = q.id
                  JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                 WHERE q.id = ?", [$newid ?: $oldid]);
        if (!$question || in_array($question->qtype, \qtype_multistage\local\children::EXCLUDED, true)) {
            return 0;
        }
        if ($newid) {
            return $newid;
        }
        $context = context::instance_by_id($question->contextid, IGNORE_MISSING);
        $userid = (int)$this->task->get_userid();
        $allowed = $context && (has_capability('moodle/question:useall', $context, $userid) ||
            ((int)$question->createdby === $userid && has_capability('moodle/question:usemine', $context, $userid)));
        return $allowed ? $oldid : 0;
    }

    /**
     * Restored attempts cannot reach the stage usages of the original site: they show the recorded answers.
     *
     * @param int $questionid question id
     * @param int $sequencenumber step number
     * @param array $response step data
     * @return array
     */
    public function recode_response($questionid, $sequencenumber, array $response) {
        $json = \qtype_multistage\local\state::find($response);
        if ($json !== null) {
            $state = \qtype_multistage\local\state::decode($json);
            $state->shadow = 0;
            foreach ($state->history as $entry) {
                $entry->shadow = 0;
            }
            // Backups of version 1.0.9 and earlier use the name of the first step in all steps.
            $first = \qtype_multistage\local\state::START_VAR;
            unset($response[$first]);
            $response[(int)$sequencenumber === 0 ? $first : \qtype_multistage\local\state::VAR] = $state->encode();
        }
        return $response;
    }

    /**
     * Texts whose links to pages of the course have to be translated.
     *
     * The parent class does not know this method, so an override attribute would be an error.
     *
     * @return restore_decode_content[]
     */
    public static function define_decode_contents() {
        return [new restore_decode_content('qtype_multistage_stages', ['contextintro'], 'qtype_multistage_stage')];
    }

    #[\Override]
    protected function define_excluded_identity_hash_fields(): array {
        return [
            '/options/id',
            '/options/questionid',
            '/options/stages/id',
            '/options/stages/questionid',
            '/options/stages/childquestionid',
            '/options/stages/transitions/id',
            '/options/stages/transitions/fromstageid',
            '/options/stages/transitions/tostageid',
        ];
    }

    #[\Override]
    public static function convert_backup_to_questiondata(array $backupdata): \stdClass {
        $questiondata = parent::convert_backup_to_questiondata($backupdata);
        $plugin = $backupdata['plugin_qtype_multistage_question'] ?? [];
        $questiondata->options = (object)($plugin['multistage'][0] ?? []);
        $stages = [];
        foreach ($plugin['stages']['stage'] ?? [] as $stage) {
            $transitions = [];
            foreach ($stage['transitions']['transition'] ?? [] as $t) {
                $transitions[] = (object)$t;
            }
            unset($stage['transitions']);
            $stage = (object)$stage;
            $stage->transitions = $transitions;
            $stages[] = $stage;
        }
        $questiondata->options->stages = $stages;
        return $questiondata;
    }
}

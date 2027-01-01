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

use question_attempt;
use question_bank;
use question_engine;
use question_usage_by_activity;

defined('MOODLE_INTERNAL') || die();

// The question engine is not autoloaded: web service and cron requests do not load it on their own.
global $CFG;
require_once($CFG->libdir . '/questionlib.php');

/**
 * Runs the stages of one multistage attempt inside a hidden question usage (the shadow usage).
 *
 * Every stage question keeps its own rendering, JavaScript and grading because it is a normal
 * question attempt in that usage. This class adds stages, locks them, follows the rules and keeps
 * the state that the parent attempt stores.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class engine {
    /** @var string Component that owns shadow usages. */
    public const COMPONENT = 'qtype_multistage';

    /** @var question_usage_by_activity[] Usages loaded in this request, by id. */
    private static array $loaded = [];

    /** @var \WeakMap|null Questions already prepared with variables. */
    private static ?\WeakMap $prepared = null;

    /** @var bool The state changed and must be stored in the parent attempt. */
    public bool $changed = false;

    /**
     * Constructor.
     *
     * @param \qtype_multistage_question $question the multistage question
     * @param state $state current state
     * @param int $qaid database id of the parent question attempt, 0 if not saved yet
     */
    public function __construct(
        /** @var \qtype_multistage_question the question */
        public readonly \qtype_multistage_question $question,
        /** @var state current state */
        public state $state,
        /** @var int parent question attempt id */
        public readonly int $qaid = 0,
    ) {
    }

    /**
     * Engine for a parent attempt.
     *
     * @param question_attempt $qa parent attempt
     * @return self
     */
    public static function for_attempt(question_attempt $qa): self {
        $state = state::decode($qa->get_last_qt_var(state::VAR) ?? $qa->get_last_qt_var(state::START_VAR));
        return new self($qa->get_question(false), $state, (int)$qa->get_database_id());
    }

    /**
     * The state of a new attempt: the start stage is active, nothing is stored yet.
     *
     * The stage usage is created when the student first opens the question (ensure()). Core starts
     * questions in temporary usages too, for example on the quiz editing page, so starting must not
     * write anything.
     *
     * @param \qtype_multistage_question $question question
     * @return state
     */
    public static function start(\qtype_multistage_question $question): state {
        $state = new state();
        $state->rev = 1;
        if ($question->graph->stages) {
            $state->active = (object)['key' => $question->graph->initial_key(), 'slot' => 0, 'tries' => 0, 'vars' => [],
                'prevslot' => 0];
        }
        return $state;
    }

    /**
     * Context for new shadow usages: the question's own context.
     *
     * @return \context
     */
    private function context(): \context {
        $context = $this->question->contextid ? \context::instance_by_id($this->question->contextid, IGNORE_MISSING) : null;
        return $context ?: \context_system::instance();
    }

    /**
     * Make and register an empty shadow usage.
     *
     * @return question_usage_by_activity
     */
    private function new_shadow(): question_usage_by_activity {
        global $DB;
        $quba = question_engine::make_questions_usage_by_activity(self::COMPONENT, $this->context());
        // Deferred feedback lets each stage be graded when it is locked, whatever the quiz uses.
        $quba->set_preferred_behaviour('deferredfeedback');
        question_engine::save_questions_usage_by_activity($quba);
        $DB->insert_record('qtype_multistage_shadows', (object)[
            'questionusageid' => $quba->get_id(),
            'questionattemptid' => $this->qaid ?: null,
            'timecreated' => time(),
        ]);
        self::$loaded[$quba->get_id()] = $quba;
        $this->state->shadow = (int)$quba->get_id();
        $this->changed = true;
        return $quba;
    }

    /**
     * Save a shadow usage.
     *
     * @param question_usage_by_activity $quba usage
     */
    public function save_shadow(question_usage_by_activity $quba): void {
        question_engine::save_questions_usage_by_activity($quba);
    }

    /**
     * Load a shadow usage, once per request, with variables applied to its stages.
     *
     * @param int $id usage id
     * @return question_usage_by_activity|null null when it no longer exists (for example after a restore)
     */
    public function load(int $id): ?question_usage_by_activity {
        global $DB;
        if ($id <= 0) {
            return null;
        }
        if (!isset(self::$loaded[$id])) {
            if (!$DB->record_exists('question_usages', ['id' => $id, 'component' => self::COMPONENT])) {
                return null;
            }
            self::$loaded[$id] = question_engine::load_questions_usage_by_activity($id);
        }
        $quba = self::$loaded[$id];
        foreach ($this->state->history as $entry) {
            if ((int)$entry->shadow === $id) {
                $this->prepare($quba, (int)$entry->slot, $entry->key, $entry->vars);
            }
        }
        if ($this->state->active && $this->state->shadow === $id) {
            $this->prepare($quba, (int)$this->state->active->slot, $this->state->active->key, $this->state->active->vars);
            if (!empty($this->state->active->prevslot)) {
                $this->prepare(
                    $quba,
                    (int)$this->state->active->prevslot,
                    $this->state->active->key,
                    $this->state->active->vars
                );
            }
        }
        return $quba;
    }

    /**
     * Forget loaded usages, for tests and long scripts.
     */
    public static function reset_cache(): void {
        self::$loaded = [];
        self::$prepared = null;
    }

    /**
     * Make sure the active stage can be shown and answered in a usage this attempt owns.
     *
     * Handles a usage that is missing (restored course) or shared with an earlier attempt
     * (quiz setting "Each attempt builds on last"): the active stage then moves to a new usage.
     *
     * @return question_usage_by_activity|null the usage, or null when the question has ended
     */
    public function ensure(): ?question_usage_by_activity {
        global $DB;
        $quba = $this->load($this->state->shadow);
        if (!$quba && $this->qaid && $this->state->active && $this->adopt()) {
            $quba = $this->load($this->state->shadow);
        }
        $owner = $quba ? $DB->get_record('qtype_multistage_shadows', ['questionusageid' => $quba->get_id()]) : null;
        if ($owner && $this->qaid && empty($owner->questionattemptid)) {
            $DB->set_field('qtype_multistage_shadows', 'questionattemptid', $this->qaid, ['id' => $owner->id]);
            $owner->questionattemptid = $this->qaid;
        }
        $foreign = $owner && $this->qaid && (int)$owner->questionattemptid !== $this->qaid;
        if (!$this->state->active) {
            return $quba;
        }
        $slotok = $quba && !$foreign && in_array((int)$this->state->active->slot, $quba->get_slots());
        if ($slotok) {
            return $quba;
        }
        $old = ($quba && in_array((int)$this->state->active->slot, $quba->get_slots()))
            ? $quba->get_question_attempt((int)$this->state->active->slot) : null;
        $new = $this->new_shadow();
        $active = $this->state->active;
        $this->start_stage($new, $active->key, $active->vars, $old);
        $this->state->active->tries = (int)$active->tries;
        $this->save_shadow($new);
        return $new;
    }

    /**
     * Reuse a stage usage this attempt already made but has not stored in its state yet.
     *
     * This happens when the page was shown (creating the usage) and the state update from the
     * browser has not arrived. Without it every page view would create another usage.
     *
     * @return bool whether a usage was adopted
     */
    private function adopt(): bool {
        global $DB;
        $rows = $DB->get_records(
            'qtype_multistage_shadows',
            ['questionattemptid' => $this->qaid],
            'id DESC',
            'id, questionusageid',
            0,
            1
        );
        $row = reset($rows);
        if (!$row || !($quba = $this->load((int)$row->questionusageid))) {
            return false;
        }
        $slots = $quba->get_slots();
        $last = $slots ? max($slots) : 0;
        if (!$last || $quba->get_question_attempt($last)->get_state()->is_finished()) {
            return false;
        }
        $this->state->shadow = (int)$quba->get_id();
        $this->state->active->slot = $last;
        $this->changed = true;
        return true;
    }

    /**
     * Apply variables to a stage question, once per loaded object.
     *
     * @param question_usage_by_activity $quba usage
     * @param int $slot slot
     * @param string $key stage key
     * @param array $vars variables when the stage started
     */
    private function prepare(question_usage_by_activity $quba, int $slot, string $key, array $vars): void {
        if (!in_array($slot, $quba->get_slots())) {
            return;
        }
        self::$prepared ??= new \WeakMap();
        $qa = $quba->get_question_attempt($slot);
        $question = $qa->get_question(false);
        if (isset(self::$prepared[$question])) {
            return;
        }
        self::$prepared[$question] = true;
        $adapter = adapters::for_qtype($question->get_type_name());
        $ecf = $this->ecf_value($key, $vars);
        $adapter->prepare($question, $vars, $ecf);
        if ($qa->get_num_steps() > 0) {
            $adapter->after_init($qa->get_question(), $vars, $ecf);
        }
    }

    /**
     * Value of the stage's error carried forward expression.
     *
     * @param string $key stage key
     * @param array $vars variables
     * @return mixed value, or null when not used
     */
    private function ecf_value(string $key, array $vars) {
        $stage = $this->question->graph->stage($key);
        if (!$stage || $stage->ecf === '' || $this->question->options->ecfmode !== 'dynamic') {
            return null;
        }
        try {
            $expression = new expression($stage->ecf);
            foreach ($expression->variables() as $name) {
                if (trim((string)($vars[$name] ?? '')) === '') {
                    // Nothing was answered there. The answer of the teacher stays, else 0 would be right from now on.
                    return null;
                }
            }
            return $expression->value($vars);
        } catch (expression_error $e) {
            return null;
        }
    }

    /**
     * The question a stage uses now.
     *
     * @param \stdClass $stage stage
     * @return int question id
     */
    public static function child_question_id(\stdClass $stage): int {
        global $DB;
        if (!$stage->alwayslatest) {
            return (int)$stage->childquestionid;
        }
        $sql = "SELECT qv.questionid
                  FROM {question_versions} cur
                  JOIN {question_versions} qv ON qv.questionbankentryid = cur.questionbankentryid
                 WHERE cur.questionid = :id AND qv.status <> :draft
              ORDER BY qv.version DESC";
        $latest = $DB->get_field_sql($sql, ['id' => $stage->childquestionid,
            'draft' => \core_question\local\bank\question_version_status::QUESTION_STATUS_DRAFT], IGNORE_MULTIPLE);
        return (int)($latest ?: $stage->childquestionid);
    }

    /**
     * Load a stage question, with a message that says what is wrong when it cannot be used.
     *
     * @param int $questionid question id
     * @param \stdClass $stage stage
     * @return \question_definition
     */
    public static function load_child(int $questionid, \stdClass $stage): \question_definition {
        global $DB;
        $qtype = $DB->get_field('question', 'qtype', ['id' => $questionid]);
        $a = ['stage' => s(plain_text::format($stage->title)), 'qtype' => s((string)$qtype)];
        if (!$qtype) {
            throw new \moodle_exception('errstagequestionmissing', 'qtype_multistage', '', $a);
        }
        if (!\question_bank::is_qtype_installed($qtype)) {
            throw new \moodle_exception('errstageqtypemissing', 'qtype_multistage', '', $a);
        }
        try {
            return question_bank::load_question($questionid);
        } catch (\Throwable $e) {
            throw new \moodle_exception('errstageload', 'qtype_multistage', '', $a + ['error' => s($e->getMessage())]);
        }
    }

    /**
     * Add a stage to the usage and start it.
     *
     * @param question_usage_by_activity $quba usage
     * @param string $key stage key
     * @param array $vars variables at the start of the stage
     * @param question_attempt|null $basedon earlier attempt whose answer is kept, when reopening
     */
    private function start_stage(
        question_usage_by_activity $quba,
        string $key,
        array $vars,
        ?question_attempt $basedon = null
    ): void {
        $stage = $this->question->graph->stage($key);
        if (!$stage) {
            throw new \coding_exception('Unknown stage ' . $key);
        }
        $questionid = $basedon ? (int)$basedon->get_question_id() : self::child_question_id($stage);
        $child = self::load_child($questionid, $stage);
        $slot = $quba->add_question($child, max(1.0, (float)$child->defaultmark));
        $adapter = adapters::for_qtype($child->get_type_name());
        $ecf = $this->ecf_value($key, $vars);
        $qa = $quba->get_question_attempt($slot);
        $adapter->prepare($qa->get_question(false), $vars, $ecf);
        self::$prepared ??= new \WeakMap();
        self::$prepared[$qa->get_question(false)] = true;
        if ($basedon) {
            $quba->start_question_based_on($slot, $basedon);
        } else {
            $quba->start_question($slot);
        }
        $adapter->after_init($qa->get_question(), $vars, $ecf);
        $this->state->active = (object)['key' => $key, 'slot' => $slot, 'tries' => 0, 'vars' => $vars,
            'prevslot' => 0];
        $this->changed = true;
    }

    /**
     * Store an answer in the active stage without locking it.
     *
     * @param array $postdata submitted form data
     * @return bool whether anything was saved
     */
    public function save_draft(array $postdata): bool {
        $quba = $this->ensure();
        if (!$quba || !$this->state->active) {
            return false;
        }
        $slot = (int)$this->state->active->slot;
        $before = $quba->get_question_attempt($slot)->get_sequence_check_count();
        $quba->process_action($slot, $quba->extract_responses($slot, $postdata));
        $this->save_shadow($quba);
        return $quba->get_question_attempt($slot)->get_sequence_check_count() !== $before;
    }

    /**
     * Lock the active stage, grade it and move to the next stage.
     *
     * @param array $postdata submitted form data
     * @return string 'retry', 'next' or 'end'
     */
    public function commit(array $postdata): string {
        $quba = $this->ensure();
        if (!$quba || !$this->state->active) {
            throw new \moodle_exception('errnoactivestage', 'qtype_multistage');
        }
        $active = $this->state->active;
        $stage = $this->question->graph->stage($active->key);
        $slot = (int)$active->slot;
        $quba->process_action($slot, $quba->extract_responses($slot, $postdata));
        $quba->finish_question($slot);
        $qa = $quba->get_question_attempt($slot);
        // Manually graded questions (essay) have no score yet: null marks them for the teacher.
        // An empty answer is graded as zero, not left for manual grading.
        $fraction = $qa->get_state() === \question_state::$needsgrading ? null : (float)($qa->get_fraction() ?? 0);
        $this->state->rev++;
        $this->changed = true;

        $canretry = $fraction !== null && $fraction < 0.9999999 && $active->tries < $stage->maxretries
            && $this->question->options->feedbackmode === 'immediate';
        if ($canretry) {
            $child = self::load_child((int)$qa->get_question_id(), $stage);
            $prevslot = $quba->add_question_in_place_of_other($slot, $child);
            $fresh = $quba->get_question_attempt($slot);
            $adapter = adapters::for_qtype($child->get_type_name());
            $ecf = $this->ecf_value($active->key, $active->vars);
            $adapter->prepare($fresh->get_question(false), $active->vars, $ecf);
            self::$prepared ??= new \WeakMap();
            self::$prepared[$fresh->get_question(false)] = true;
            $quba->start_question($slot);
            $adapter->after_init($fresh->get_question(), $active->vars, $ecf);
            $this->state->active->tries++;
            $this->state->active->prevslot = $prevslot;
            $this->save_shadow($quba);
            return 'retry';
        }

        $adapter = adapters::for_qtype($qa->get_question(false)->get_type_name());
        $result = [
            'raw' => \core_text::substr($adapter->raw($qa), 0, 1000),
            'clean' => \core_text::substr(trim((string)$qa->get_response_summary()), 0, 1000),
            'fraction' => $fraction,
        ];
        $vars = $this->question->graph->exports($stage, $result, $this->state->vars);
        $vars = $this->state->vars ? array_merge($this->state->vars, $vars) : $vars;
        $transition = $this->question->graph->choose($stage, $fraction, $result['clean'], $vars);
        if ($transition) {
            $vars = $this->question->graph->assign($transition, $vars);
        }
        $this->state->history[] = (object)[
            'key' => $stage->key,
            'title' => $stage->title,
            'slot' => $slot,
            'shadow' => (int)$quba->get_id(),
            'fraction' => $fraction,
            'raw' => $result['raw'],
            'clean' => $result['clean'],
            'tries' => (int)$active->tries,
            'weight' => (float)$stage->weight,
            'penalty' => $transition ? (float)$transition->penalty : 0.0,
            'vars' => $active->vars,
        ];
        $this->state->vars = $vars;
        $this->state->active = null;
        if ($transition && $transition->to !== null) {
            $this->start_stage($quba, $transition->to, $vars);
            $outcome = 'next';
        } else {
            $outcome = 'end';
        }
        $this->save_shadow($quba);
        return $outcome;
    }

    /**
     * Reopen a locked stage. Later stages are dropped; the earlier answer is kept for editing.
     *
     * @param string $key stage key
     */
    public function reopen(string $key): void {
        if ($this->question->options->navmode === 'strict') {
            throw new \moodle_exception('errstrictnav', 'qtype_multistage');
        }
        $index = $this->state->history_index($key);
        if ($index === null) {
            throw new \moodle_exception('errnotlocked', 'qtype_multistage');
        }
        $quba = $this->ensure() ?? $this->load($this->state->shadow);
        if (!$quba) {
            $quba = $this->new_shadow();
        }
        $entry = $this->state->history[$index];
        $oldquba = $this->load((int)$entry->shadow);
        $old = ($oldquba && in_array((int)$entry->slot, $oldquba->get_slots()))
            ? $oldquba->get_question_attempt((int)$entry->slot) : null;
        $this->state->history = array_slice($this->state->history, 0, $index);
        $this->state->vars = $entry->vars;
        $this->state->backtracks++;
        $this->state->rev++;
        $this->start_stage($quba, $key, $entry->vars, $old);
        $this->save_shadow($quba);
    }

    /**
     * Score of the unlocked answer in the active stage, used when an attempt ends without locking it.
     *
     * The answer itself is only in the stage usage. An attempt from a backup does not have it and uses the score
     * stored when the attempt was submitted.
     *
     * @return float|null
     */
    public function active_fraction(): ?float {
        if (!$this->state->active) {
            return null;
        }
        try {
            $quba = $this->load($this->state->shadow);
            if (!$quba || !in_array((int)$this->state->active->slot, $quba->get_slots())) {
                return $this->stored_fraction();
            }
            $qa = $quba->get_question_attempt((int)$this->state->active->slot);
            $question = $qa->get_question();
            $response = $qa->get_last_qt_data();
            if (
                !($question instanceof \question_automatically_gradable) || !$response ||
                    !$question->is_gradable_response($response)
            ) {
                return null;
            }
            [$fraction] = $question->grade_response($response);
            return $fraction === null ? null : (float)$fraction;
        } catch (\Throwable $e) {
            // A broken stage must never stop the quiz from finishing; it counts as unanswered.
            debugging('Multistage: could not grade the active stage: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return null;
        }
    }

    /**
     * Score of the active stage stored in the state.
     *
     * @return float|null null when no score is stored
     */
    private function stored_fraction(): ?float {
        $fraction = $this->state->active->fraction ?? null;
        return is_numeric($fraction) ? max(0.0, min(1.0, (float)$fraction)) : null;
    }

    /**
     * Store the score of the active stage in the parent attempt, so that it is part of a backup.
     *
     * The stored state is changed in place. A new step would raise the sequence check of the quiz page, and Moodle would
     * refuse the page of a student who has it open.
     *
     * @param question_attempt $qa parent attempt, saved
     * @return bool whether the stored score changed
     */
    public static function store_active_fraction(question_attempt $qa): bool {
        global $DB;
        $engine = self::for_attempt($qa);
        $fraction = $engine->active_fraction();
        if (!$engine->state->active || $fraction === $engine->stored_fraction()) {
            return false;
        }
        $engine->state->active->fraction = $fraction;
        foreach ([state::VAR, state::START_VAR] as $name) {
            foreach ($qa->get_reverse_step_iterator() as $step) {
                if ($step->has_qt_var($name)) {
                    return $DB->set_field(
                        'question_attempt_step_data',
                        'value',
                        $engine->state->encode(),
                        ['attemptstepid' => $step->get_id(), 'name' => $name]
                    );
                }
            }
        }
        return false;
    }

    /**
     * Store the score of the active stage for every multistage question of a usage.
     *
     * @param int $qubaid usage id
     * @return int number of attempts that changed
     */
    public static function store_active_fractions(int $qubaid): int {
        global $DB;
        $slots = $DB->get_fieldset_sql("
                SELECT qa.slot
                  FROM {question_attempts} qa
                  JOIN {question} q ON q.id = qa.questionid
                 WHERE qa.questionusageid = ? AND q.qtype = ?", [$qubaid, 'multistage']);
        if (!$slots) {
            return 0;
        }
        $quba = question_engine::load_questions_usage_by_activity($qubaid);
        $changed = 0;
        foreach ($slots as $slot) {
            $changed += (int)self::store_active_fraction($quba->get_question_attempt((int)$slot));
        }
        return $changed;
    }

    /**
     * Does the active stage hold an answer?
     *
     * @return bool
     */
    public function active_has_answer(): bool {
        if (!$this->state->active) {
            return false;
        }
        $quba = $this->load($this->state->shadow);
        if (!$quba || !in_array((int)$this->state->active->slot, $quba->get_slots())) {
            return $this->stored_fraction() !== null;
        }
        $qa = $quba->get_question_attempt((int)$this->state->active->slot);
        return $qa->get_question()->is_gradable_response($qa->get_last_qt_data());
    }

    /**
     * Delete shadow usages, their registry rows and the steps in them.
     *
     * @param int[] $usageids usage ids
     */
    public static function delete_shadows(array $usageids): void {
        global $DB;
        $usageids = array_values(array_filter(array_map('intval', $usageids)));
        if (!$usageids) {
            return;
        }
        foreach (array_chunk($usageids, 500) as $chunk) {
            question_engine::delete_questions_usage_by_activities(new \qubaid_list($chunk));
            [$in, $params] = $DB->get_in_or_equal($chunk);
            $DB->delete_records_select('qtype_multistage_shadows', "questionusageid $in", $params);
            foreach ($chunk as $id) {
                unset(self::$loaded[$id]);
            }
        }
    }
}

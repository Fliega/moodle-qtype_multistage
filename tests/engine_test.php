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

namespace qtype_multistage;

use qtype_multistage\local\engine;
use qtype_multistage\local\state;
use question_engine;

/**
 * Attempts at multistage questions through the question engine.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_multistage_renderer
 * @covers     \qtype_multistage\local\engine
 * @covers     \qtype_multistage_question
 * @covers     \qtype_multistage
 */
final class engine_test extends \advanced_testcase {
    /** @var \question_usage_by_activity parent usage */
    private $quba;

    /** @var int parent slot */
    private $slot;

    /**
     * Create the question and start an attempt.
     *
     * @param array $overrides question overrides
     * @return array child ids
     */
    private function start(array $overrides = []): array {
        global $CFG;
        require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
        require_once(__DIR__ . '/helper.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        engine::reset_cache();
        $course = $this->getDataGenerator()->create_course();
        $qbank = $this->getDataGenerator()->create_module('qbank', ['course' => $course->id]);
        $category = question_get_default_category(\context_module::instance($qbank->cmid)->id, true);
        [$question, $children] = \qtype_multistage_test_helper::create_branching($category, $overrides);
        $this->quba = question_engine::make_questions_usage_by_activity('unit_test', \context_system::instance());
        $this->quba->set_preferred_behaviour('interactive');
        $this->slot = $this->quba->add_question(\question_bank::load_question($question->id), 10);
        $this->quba->start_all_questions();
        question_engine::save_questions_usage_by_activity($this->quba);
        return $children;
    }

    /**
     * Engine for the parent attempt.
     *
     * @return engine
     */
    private function engine(): engine {
        return engine::for_attempt($this->quba->get_question_attempt($this->slot));
    }

    /**
     * Store the engine state in the parent attempt, as the web service does.
     *
     * @param engine $engine engine
     */
    private function persist(engine $engine): void {
        $this->quba->process_action($this->slot, [state::VAR => $engine->state->encode()]);
        question_engine::save_questions_usage_by_activity($this->quba);
    }

    /**
     * Answer the active stage.
     *
     * @param engine $engine engine
     * @param string $answer answer
     * @return string outcome
     */
    private function answer(engine $engine, string $answer): string {
        $shadow = $engine->ensure();
        $prefix = $shadow->get_field_prefix((int)$engine->state->active->slot);
        $outcome = $engine->commit([$prefix . 'answer' => $answer]);
        $this->persist($engine);
        return $outcome;
    }

    /**
     * Right path with error carried forward: a wrong lag of 40 still gets full marks for 40 * 1200.
     */
    public function test_error_carried_forward(): void {
        $this->start();
        $qa = $this->quba->get_question_attempt($this->slot);
        $this->assertSame('deferredfeedback', $qa->get_behaviour_name());
        $engine = $this->engine();
        $this->assertSame('s1', $engine->state->active->key);
        $this->assertSame('next', $this->answer($engine, '45'));
        $this->assertSame('s2', $engine->state->active->key);
        $this->assertEquals(1800, $engine->state->vars['budget_left']);
        $this->assertSame('end', $this->answer($engine, '54000'));
        $this->assertTrue($engine->state->is_terminal());
        $this->quba->finish_all_questions();
        $this->assertEqualsWithDelta(1.0, $this->quba->get_question_fraction($this->slot), 1e-7);
    }

    /**
     * A half-right lag of 40 leads on, and stage 2 then expects 40 * 1200 instead of 54000.
     */
    public function test_error_carried_forward_from_wrong_answer(): void {
        $this->start();
        $engine = $this->engine();
        $this->answer($engine, '40');
        $this->assertSame('s2', $engine->state->active->key);
        $this->answer($engine, '48000');
        $this->quba->finish_all_questions();
        $this->assertEqualsWithDelta((0.5 * 1 + 1 * 2) / 3, $this->quba->get_question_fraction($this->slot), 1e-7);
    }

    /**
     * Whoever leaves stage 1 empty does not get marks for a 0 in stage 2: the answer of the teacher counts there.
     */
    public function test_nothing_to_carry_forward(): void {
        foreach (['0' => 0.0, '54000' => 2 / 3] as $answer => $expected) {
            $this->start();
            $engine = $this->engine();
            $engine->question->graph->stage('s1')->transitions[0]->value = '0';
            $this->answer($engine, '');
            $this->assertSame('s2', $engine->state->active->key);
            $this->answer($engine, (string)$answer);
            $this->quba->finish_all_questions();
            $this->assertEqualsWithDelta($expected, $this->quba->get_question_fraction($this->slot), 1e-7);
        }
    }

    /**
     * In strict mode the stored answer counts, so 48000 is wrong.
     */
    public function test_strict_ecf(): void {
        $this->start(['ecfmode' => 'strict']);
        $engine = $this->engine();
        $this->answer($engine, '40');
        $this->answer($engine, '48000');
        $this->quba->finish_all_questions();
        $this->assertEqualsWithDelta(0.5 / 3, $this->quba->get_question_fraction($this->slot), 1e-7);
    }

    /**
     * A wrong first answer follows the other branch and its penalty.
     */
    public function test_branch_and_penalty(): void {
        $this->start();
        $engine = $this->engine();
        $this->answer($engine, '30');
        $this->assertSame('s2b', $engine->state->active->key);
        $this->answer($engine, '1');
        $this->quba->finish_all_questions();
        // Weighted mean minus the penalty: (0 * 1 + 1 * 2) / 3 - 0.1.
        $this->assertEqualsWithDelta(2 / 3 - 0.1, $this->quba->get_question_fraction($this->slot), 1e-7);
    }

    /**
     * The unlocked answer of the active stage counts when the attempt ends, and form posts change nothing.
     */
    public function test_draft_counts_at_finish_and_posts_are_ignored(): void {
        $this->start();
        $engine = $this->engine();
        $shadow = $engine->ensure();
        $prefix = $shadow->get_field_prefix((int)$engine->state->active->slot);
        $engine->save_draft([$prefix . 'answer' => '45']);
        // The browser stores the new usage in the state right after the page loads (action sync).
        $this->persist($engine);
        $qa = $this->quba->get_question_attempt($this->slot);
        $before = $qa->get_num_steps();
        // A browser post can only carry expected data, which is empty: a forged state is ignored.
        $parent = $this->quba->get_field_prefix($this->slot);
        $this->quba->process_all_actions(null, [
            'slots' => (string)$this->slot,
            $parent . ':sequencecheck' => $qa->get_sequence_check_count(),
            $parent . '_state' => '{"history":[{"key":"s1","fraction":1}],"active":null}',
            $parent . 'state' => '{"history":[{"key":"s1","fraction":1}],"active":null}',
        ]);
        $this->assertSame($before, $this->quba->get_question_attempt($this->slot)->get_num_steps());
        question_engine::save_questions_usage_by_activity($this->quba);
        engine::reset_cache();
        $this->quba = question_engine::load_questions_usage_by_activity($this->quba->get_id());
        $this->quba->finish_all_questions();
        // Only stage 1 answered: 1 / (1 + max(2, 2)).
        $this->assertEqualsWithDelta(1 / 3, $this->quba->get_question_fraction($this->slot), 1e-7);
    }

    /**
     * Submitting the attempt with stages left: locked stages count, the rest count as zero, nothing fails.
     */
    public function test_finish_with_stages_left(): void {
        $this->start();
        $engine = $this->engine();
        $this->answer($engine, '45');
        $this->assertSame(\question_state::$invalid, $this->quba->get_question_attempt($this->slot)->get_state());
        $this->quba->finish_all_questions();
        // Stage 1 right (weight 1) of 1 + 2 still possible.
        $this->assertEqualsWithDelta(1 / 3, $this->quba->get_question_fraction($this->slot), 1e-7);
        $this->assertTrue($this->quba->get_question_attempt($this->slot)->get_state()->is_finished());
    }

    /**
     * Submitting without opening or answering the question: not answered, no error.
     */
    public function test_finish_untouched(): void {
        $this->start();
        $this->quba->finish_all_questions();
        $this->assertSame(\question_state::$gaveup, $this->quba->get_question_attempt($this->slot)->get_state());
        $this->assertNull($this->quba->get_question_fraction($this->slot));
    }

    /**
     * Reopening an earlier stage drops later ones and costs the penalty.
     */
    public function test_reopen(): void {
        $this->start();
        $engine = $this->engine();
        $this->answer($engine, '30');
        $engine->reopen('s1');
        $this->persist($engine);
        $this->assertSame('s1', $engine->state->active->key);
        $this->assertSame([], $engine->state->history);
        $this->assertSame(1, $engine->state->backtracks);
        $this->answer($engine, '45');
        $this->answer($engine, '54000');
        $this->quba->finish_all_questions();
        $this->assertEqualsWithDelta(0.9, $this->quba->get_question_fraction($this->slot), 1e-7);
    }

    /**
     * Strict navigation refuses reopening.
     */
    public function test_strict_refuses_reopen(): void {
        $this->start(['navmode' => 'strict']);
        $engine = $this->engine();
        $this->answer($engine, '45');
        $this->expectException(\moodle_exception::class);
        $engine->reopen('s1');
    }

    /**
     * Regrading repeats the stored path and uses the stored stage scores.
     */
    public function test_regrade_is_stable(): void {
        $this->start();
        $engine = $this->engine();
        $this->answer($engine, '45');
        $this->answer($engine, '54000');
        $this->quba->finish_all_questions();
        question_engine::save_questions_usage_by_activity($this->quba);
        engine::reset_cache();
        $quba = question_engine::load_questions_usage_by_activity($this->quba->get_id());
        $quba->regrade_all_questions(true);
        $this->assertEqualsWithDelta(1.0, $quba->get_question_fraction($this->slot), 1e-7);
    }

    /**
     * Attempts from version 1.0.9 or earlier keep their path in a regrade after the update.
     */
    public function test_regrade_of_older_attempt(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/question/type/multistage/db/upgrade.php');
        $this->start();
        $engine = $this->engine();
        $this->answer($engine, '45');
        $this->answer($engine, '54000');
        $this->quba->finish_all_questions();
        question_engine::save_questions_usage_by_activity($this->quba);
        $DB->set_field('question_attempt_step_data', 'name', '_state', ['name' => 'state']);
        set_config('version', 2026122300, 'qtype_multistage');
        $this->assertTrue(xmldb_qtype_multistage_upgrade(2026122300));
        $this->assertSame(1, $DB->count_records('question_attempt_step_data', ['name' => '_state']));

        engine::reset_cache();
        $quba = question_engine::load_questions_usage_by_activity($this->quba->get_id());
        $this->assertEqualsWithDelta(1.0, $quba->get_question_fraction($this->slot), 1e-7);
        $quba->regrade_all_questions(true);
        $this->assertEqualsWithDelta(1.0, $quba->get_question_fraction($this->slot), 1e-7);
    }

    /**
     * Stage questions are in use, and deleting the parent keeps bank questions.
     */
    public function test_in_use_and_delete(): void {
        global $DB;
        $children = $this->start();
        $this->assertTrue(qtype_multistage_questions_in_use([$children['s1']]));
        $parentid = $DB->get_field('qtype_multistage_stages', 'questionid', ['stagekey' => 's1']);
        question_engine::delete_questions_usage_by_activity($this->quba->get_id());
        question_delete_question($parentid);
        $this->assertFalse($DB->record_exists('qtype_multistage_stages', ['questionid' => $parentid]));
        $this->assertTrue($DB->record_exists('question', ['id' => $children['s1']]));
    }

    /**
     * Starting a question writes nothing: core starts questions in temporary usages, for example on the quiz editing page.
     */
    public function test_start_writes_nothing(): void {
        global $DB;
        $this->start();
        $before = $DB->count_records('question_usages');
        $temp = question_engine::make_questions_usage_by_activity('unit_test', \context_system::instance());
        $temp->set_preferred_behaviour('deferredfeedback');
        $temp->add_question($this->quba->get_question($this->slot, false));
        $temp->start_all_questions();
        $this->assertSame($before, $DB->count_records('question_usages'));
        $this->assertSame(0, $DB->count_records('qtype_multistage_shadows'));
        // Opening the question creates the stage usage once; opening it again reuses it.
        $this->engine()->ensure();
        engine::reset_cache();
        $this->engine()->ensure();
        $this->assertSame(1, $DB->count_records('qtype_multistage_shadows'));
    }

    /**
     * A fresh install has the complete structure, and the repair finds nothing to do.
     */
    public function test_fresh_install_structure(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/question/type/multistage/db/upgradelib.php');
        $xmldb = new \xmldb_file($CFG->dirroot . '/question/type/multistage/db/install.xml');
        $xmldb->loadXMLStructure();
        foreach ($xmldb->getStructure()->getTables() as $table) {
            $expected = array_map(fn($field) => $field->getName(), $table->getFields());
            $this->assertEqualsCanonicalizing(
                $expected,
                array_keys($DB->get_columns($table->getName(), false)),
                $table->getName()
            );
        }
        $this->assertSame([], qtype_multistage_repair_schema());
    }

    /**
     * Tables left from an earlier, different schema are renamed and recreated.
     */
    public function test_repair_schema(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/question/type/multistage/db/upgradelib.php');
        $this->resetAfterTest();
        $dbman = $DB->get_manager();
        $dbman->drop_table(new \xmldb_table('qtype_multistage_options'));
        $old = new \xmldb_table('qtype_multistage_options');
        $old->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $old->add_field('questionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $old->add_field('correctfeedback', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL);
        $old->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $dbman->create_table($old);
        $DB->insert_record('qtype_multistage_options', ['questionid' => 5, 'correctfeedback' => 'kept']);

        qtype_multistage_repair_schema();

        $this->assertTrue($dbman->table_exists('qtype_msold_options'));
        $this->assertSame('kept', $DB->get_field('qtype_msold_options', 'correctfeedback', ['questionid' => 5]));
        $this->assertArrayHasKey('navmode', $DB->get_columns('qtype_multistage_options', false));
        $DB->insert_record('qtype_multistage_options', ['questionid' => 6]);
        $this->assertSame([], qtype_multistage_repair_schema());
        // Leave the test database as it was.
        $dbman->drop_table(new \xmldb_table('qtype_msold_options'));
    }

    /**
     * The cleanup task removes stage usages of deleted attempts.
     */
    public function test_cleanup(): void {
        global $DB;
        $this->start();
        $this->engine()->ensure();
        $shadow = $DB->get_field('qtype_multistage_shadows', 'questionusageid', []);
        question_engine::delete_questions_usage_by_activity($this->quba->get_id());
        $sink = $this->redirectEvents();
        ob_start();
        (new task\cleanup())->execute();
        ob_end_clean();
        $this->assertFalse($DB->record_exists('question_usages', ['id' => $shadow]));
        $this->assertFalse($DB->record_exists('qtype_multistage_shadows', []));
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof event\shadows_cleaned);
        $this->assertCount(1, $events);
        $this->assertSame(0, (int)reset($events)->userid);
    }

    /**
     * A stage that a person marks waits for the mark of the question, and says so afterwards.
     */
    public function test_marked_by_hand(): void {
        global $PAGE;
        $renderer = $PAGE->get_renderer('qtype_multistage');
        $label = new \ReflectionMethod($renderer, 'ungraded');
        $states = [
            'requiresgrading' => [\question_state::$needsgrading, null, 'question'],
            'stagemarkedwhole' => [\question_state::$mangrpartial, 0.5, 'qtype_multistage'],
        ];
        foreach ($states as $string => [$state, $fraction, $component]) {
            $qa = $this->createMock(\question_attempt::class);
            $qa->method('get_state')->willReturn($state);
            $qa->method('get_fraction')->willReturn($fraction);
            $this->assertSame(get_string($string, $component), $label->invoke($renderer, $qa));
        }
    }
}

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

/**
 * Backup and restore of multistage questions.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_qtype_multistage_plugin
 * @covers     \restore_qtype_multistage_plugin
 */
final class backup_test extends \advanced_testcase {
    /**
     * Back up a course with a quiz and restore it as a new course: stages point at the restored questions.
     */
    public function test_backup_restore(): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        require_once(__DIR__ . '/helper.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->backup_file_logger_level = \backup::LOG_NONE;

        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $context = \context_module::instance($quiz->cmid);
        $category = question_get_default_category($context->id, true);
        [$question, $children] = \qtype_multistage_test_helper::create_branching($category);
        quiz_add_quiz_question($question->id, $quiz, 0, 10);

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();

        $newcourseid = \restore_dbops::create_new_course('Restored', 'R1', $course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $rc->execute_precheck();
        $rc->execute_plan();
        $rc->destroy();

        $newquiz = $DB->get_record('quiz', ['course' => $newcourseid], '*', MUST_EXIST);
        $newcontext = \context_module::instance(get_coursemodule_from_instance('quiz', $newquiz->id)->id);
        $newquestions = $DB->get_records_sql("SELECT q.id, q.qtype, q.name
                                                FROM {question} q
                                                JOIN {question_versions} qv ON qv.questionid = q.id
                                                JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                                                JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                                               WHERE qc.contextid = ?", [$newcontext->id]);
        $newparent = array_values(array_filter($newquestions, fn($q) => $q->qtype === 'multistage'))[0];
        $stages = $DB->get_records('qtype_multistage_stages', ['questionid' => $newparent->id], '', 'stagekey, childquestionid');
        $this->assertCount(3, $stages);
        foreach ($stages as $stage) {
            $this->assertArrayHasKey($stage->childquestionid, $newquestions, $stage->stagekey);
            $this->assertNotContains((int)$stage->childquestionid, $children);
        }
        $loaded = \question_bank::load_question($newparent->id);
        $this->assertSame([], $loaded->graph->validate());
        $this->assertSame('s2', $loaded->graph->stage('s1')->transitions[0]->to);
    }

    /**
     * Back up a course to a file, change the unpacked backup and restore it as a new course.
     *
     * @param int $courseid course
     * @param array $changes file name => [pattern => replacement]
     * @param \stdClass|null $teacher teacher of the new course who restores it; the administrator if missing
     * @return int id of the new course
     */
    private function copy_course(int $courseid, array $changes = [], ?\stdClass $teacher = null): int {
        global $CFG, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $courseid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value(false);
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $bc->destroy();
        $folder = 'multistage' . $courseid;
        $path = make_backup_temp_directory($folder);
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), $path);
        foreach ($changes as $name => $replacements) {
            $xml = file_get_contents("$path/$name");
            foreach ($replacements as $pattern => $replacement) {
                $xml = preg_replace($pattern, $replacement, $xml, -1, $count);
                $this->assertSame(1, $count, $pattern);
            }
            file_put_contents("$path/$name", $xml);
        }

        $newcourseid = \restore_dbops::create_new_course('Restored', 'R1', get_course($courseid)->category);
        if ($teacher) {
            // The new course has no enrolment methods yet.
            $context = \context_course::instance($newcourseid);
            $this->getDataGenerator()->role_assign('editingteacher', $teacher->id, $context->id);
            $this->setUser($teacher);
        }
        $rc = new \restore_controller(
            $folder,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $rc->execute_precheck();
        $this->assertArrayNotHasKey('errors', $rc->get_precheck_results());
        $rc->execute_plan();
        $rc->destroy();
        return $newcourseid;
    }

    /**
     * Course with a quiz that has a branching multistage question.
     *
     * @return array [course, multistage question, stage question ids by key]
     */
    private function course(): array {
        global $CFG;
        require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        require_once(__DIR__ . '/helper.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $category = question_get_default_category(\context_module::instance($quiz->cmid)->id, true);
        [$question, $children] = \qtype_multistage_test_helper::create_branching($category);
        quiz_add_quiz_question($question->id, $quiz, 0, 10);
        return [$course, $question, $children];
    }

    /**
     * The multistage question in the quiz of a restored course.
     *
     * @param int $courseid course
     * @return \qtype_multistage_question
     */
    private function restored_question(int $courseid): \qtype_multistage_question {
        global $DB;
        $quiz = $DB->get_record('quiz', ['course' => $courseid], '*', MUST_EXIST);
        $structure = \mod_quiz\quiz_settings::create($quiz->id)->get_structure();
        return \question_bank::load_question($structure->get_question_in_slot(1)->questionid);
    }

    /**
     * A backup file can be restored, and the copy has its own stages that can be answered.
     */
    public function test_restore_from_a_file(): void {
        [$course, $question, $children] = $this->course();
        $restored = $this->restored_question($this->copy_course((int)$course->id));
        $this->assertNotEquals($question->id, $restored->id);
        $this->assertSame([], $restored->graph->validate());
        $this->assertSame(['s1', 's2', 's2b'], array_keys($restored->graph->stages));
        $this->assertSame('s2', $restored->graph->stage('s1')->transitions[0]->to);
        $this->assertSame('s2b', $restored->graph->stage('s1')->transitions[1]->to);
        foreach ($restored->graph->stages as $key => $stage) {
            $this->assertNotEquals($children[$key], $stage->childquestionid);
        }

        engine::reset_cache();
        $quba = \question_engine::make_questions_usage_by_activity('unit_test', \context_system::instance());
        $quba->set_preferred_behaviour('deferredfeedback');
        $slot = $quba->add_question($restored, 10);
        $quba->start_question($slot);
        \question_engine::save_questions_usage_by_activity($quba);
        $engine = engine::for_attempt($quba->get_question_attempt($slot));
        $shadow = $engine->ensure();
        $prefix = $shadow->get_field_prefix((int)$engine->state->active->slot);
        $this->assertSame('next', $engine->commit([$prefix . 'answer' => '45']));
        $this->assertSame('s2', $engine->state->active->key);
    }

    /**
     * A question that is not in the backup becomes a stage only if the restoring user may use it on this site.
     *
     * @dataProvider other_question_provider
     * @param string $which "foreign" for a question of another course, "own" for the multistage question itself
     * @param bool $asteacher restored by a teacher of the new course, not by the administrator
     * @param bool $othersite the backup comes from another site
     * @param bool $kept whether the stage keeps the question
     */
    public function test_questions_outside_the_backup(string $which, bool $asteacher, bool $othersite, bool $kept): void {
        [$course, $question, $children] = $this->course();
        $generator = $this->getDataGenerator();
        $qbank = $generator->create_module('qbank', ['course' => $generator->create_course()->id]);
        $category = question_get_default_category(\context_module::instance($qbank->cmid)->id, true);
        $foreign = $generator->get_plugin_generator('core_question')
            ->create_question('truefalse', 'true', ['category' => $category->id]);
        $id = (int)($which === 'own' ? $question->id : $foreign->id);
        $changes = ['questions.xml' => [
            "~<childquestionid>{$children['s1']}</childquestionid>~" => "<childquestionid>$id</childquestionid>",
        ]];
        if ($othersite) {
            $changes['moodle_backup.xml'] = [
                '~(<original_site_identifier_hash>)[^<]*~' => '${1}' . md5('another site'),
            ];
        }
        $courseid = $this->copy_course((int)$course->id, $changes, $asteacher ? $generator->create_user() : null);
        $restored = $this->restored_question($courseid);
        $this->assertSame($kept ? $id : 0, (int)$restored->graph->stage('s1')->childquestionid);
        // Everything else is restored.
        $this->assertSame('s2', $restored->graph->stage('s1')->transitions[0]->to);
        $this->assertNotEmpty($restored->graph->stage('s2')->childquestionid);
    }

    /**
     * Cases for questions outside the backup.
     *
     * @return array
     */
    public static function other_question_provider(): array {
        return [
            'teacher without access to the question' => ['foreign', true, false, false],
            'administrator' => ['foreign', false, false, true],
            'same id on another site' => ['foreign', false, true, false],
            'question type that cannot be a stage' => ['own', false, false, false],
        ];
    }
}

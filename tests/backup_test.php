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

        $bc = new \backup_controller(\backup::TYPE_1COURSE, $course->id, \backup::FORMAT_MOODLE, \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT, $USER->id);
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();

        $newcourseid = \restore_dbops::create_new_course('Restored', 'R1', $course->category);
        $rc = new \restore_controller($backupid, $newcourseid, \backup::INTERACTIVE_NO, \backup::MODE_IMPORT, $USER->id,
            \backup::TARGET_NEW_COURSE);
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
}

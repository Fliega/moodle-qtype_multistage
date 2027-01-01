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

use core_question\local\bank\question_version_status;
use qtype_multistage\local\children;

/**
 * Moodle XML between two question banks: stages are linked only when the question is certain.
 *
 * @package    qtype_multistage
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_multistage
 * @covers     \qtype_multistage\local\children
 */
final class xml_import_test extends \advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/question/format/xml/format.php');
        require_once(__DIR__ . '/helper.php');
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * A question bank in a course of its own.
     *
     * @return \stdClass default category, with the course id
     */
    private function bank(): \stdClass {
        $course = $this->getDataGenerator()->create_course();
        $qbank = $this->getDataGenerator()->create_module('qbank', ['course' => $course->id]);
        $category = question_get_default_category(\context_module::instance($qbank->cmid)->id, true);
        $category->courseid = $course->id;
        return $category;
    }

    /**
     * A scenario whose stage questions have the ID numbers n-s1, n-s2 and so on.
     *
     * @return array [question, stage key => question id, category]
     */
    private function scenario(): array {
        global $DB;
        $category = $this->bank();
        [$question, $children] = \qtype_multistage_test_helper::create_branching($category);
        foreach ($children as $key => $id) {
            $DB->set_field('question_bank_entries', 'idnumber', "n-$key", ['id' => get_question_bank_entry($id)->id]);
        }
        \question_bank::notify_question_edited($question->id);
        return [$question, $children, $category];
    }

    /**
     * Export one question and import the file into a category, as the import page does.
     *
     * @param int $questionid question
     * @param \stdClass $category target
     * @param array $changes text in the file => replacement
     * @return array [data of the imported question, printed messages]
     */
    private function transfer(int $questionid, \stdClass $category, array $changes = []): array {
        $export = new \qformat_xml();
        $xml = '<?xml version="1.0" encoding="UTF-8"?><quiz>' .
            $export->writequestion(\question_bank::load_question_data($questionid)) . '</quiz>';
        $file = make_request_directory() . '/questions.xml';
        file_put_contents($file, strtr($xml, $changes));

        $format = new \qformat_xml();
        $format->setCategory($category);
        $format->setContexts([\context::instance_by_id($category->contextid)]);
        $format->setCourse(get_course($category->courseid));
        $format->setFilename($file);
        $format->setRealfilename('questions.xml');
        $format->setMatchgrades('error');
        $format->setCatfromfile(false);
        $format->setContextfromfile(false);
        $format->setStoponerror(true);
        $format->set_display_progress(false);
        ob_start();
        $done = $format->importpreprocess() && $format->importprocess();
        $output = ob_get_clean();
        $this->assertTrue($done, $output);
        $this->assertCount(1, $format->questionids);
        return [\question_bank::load_question_data(reset($format->questionids)), $output];
    }

    /**
     * Stage questions of imported data.
     *
     * @param \stdClass $data question data
     * @return array stage key => question id
     */
    private function stages(\stdClass $data): array {
        return array_map('intval', array_column($data->options->stages, 'childquestionid', 'stagekey'));
    }

    /**
     * In the same bank the copy is complete and ready.
     */
    public function test_same_bank(): void {
        [$question, $children, $category] = $this->scenario();
        [$data, $output] = $this->transfer((int)$question->id, $category);
        $this->assertSame('', $output);
        $this->assertEquals($children, $this->stages($data));
        $this->assertSame(question_version_status::QUESTION_STATUS_READY, $data->status);
    }

    /**
     * In another course the structure arrives as a draft. No stage points to the first course.
     */
    public function test_other_course_keeps_the_structure(): void {
        global $DB;
        [$question, $children] = $this->scenario();
        $questions = $DB->count_records('question');
        [$data, $output] = $this->transfer((int)$question->id, $this->bank());

        $this->assertSame(array_fill_keys(array_keys($children), 0), $this->stages($data));
        $this->assertSame(question_version_status::QUESTION_STATUS_DRAFT, $data->status);
        $this->assertStringContainsString('was imported as a draft', $output);
        $this->assertSame($questions + 1, $DB->count_records('question'));

        $old = \question_bank::load_question($question->id)->graph;
        $new = \question_bank::load_question($data->id)->graph;
        foreach ($old->stages as $key => $stage) {
            $copy = clone $new->stage($key);
            $copy->id = $stage->id;
            $copy->childquestionid = $stage->childquestionid;
            $this->assertEquals($stage, $copy);
        }
        // Questions are missing, nothing else. The form refuses to save it like this.
        $this->assertSame(['errnochild'], array_values(array_unique(array_column($new->validate(), 1))));
    }

    /**
     * Deleting an imported draft leaves nothing behind and takes no question of somebody else along.
     */
    public function test_delete_imported_draft(): void {
        global $DB;
        [$question] = $this->scenario();
        $tables = ['question', 'question_bank_entries', 'question_versions', 'qtype_multistage_options',
            'qtype_multistage_stages', 'qtype_multistage_transitions'];
        $target = $this->bank();
        $count = fn(): array => array_map(fn($table) => $DB->count_records($table), $tables);
        $before = $count();
        [$data] = $this->transfer((int)$question->id, $target);
        $this->assertNotSame($before, $count());
        question_delete_question($data->id);
        $this->assertSame($before, $count());
    }

    /**
     * A draft becomes a normal question when its stages have questions.
     */
    public function test_complete_an_imported_draft(): void {
        [$question, $children] = $this->scenario();
        [$data] = $this->transfer((int)$question->id, $this->bank());
        $graph = json_decode(local\graph::from_records($data->options->stages)->to_json());
        foreach ($graph->stages as $stage) {
            $stage->childquestionid = $children[$stage->key];
        }
        $form = (object)(['id' => $data->id, 'definition' => json_encode($graph)] + (array)$data->options);
        \question_bank::get_qtype('multistage')->save_question_options($form);
        \question_bank::notify_question_edited($data->id);
        $this->assertSame([], \question_bank::load_question($data->id)->graph->validate());
    }

    /**
     * One doubtful stage stays empty, the others are linked.
     *
     * @dataProvider doubtful_provider
     * @param string $case what is doubtful about the question of stage s1
     */
    public function test_doubtful_question_is_not_linked(string $case): void {
        global $DB;
        [$question, $children, $category] = $this->scenario();
        $entry = get_question_bank_entry($children['s1']);
        $changes = [];
        if ($case === 'twice') {
            $other = $this->getDataGenerator()->get_plugin_generator('core_question')
                ->create_question_category(['contextid' => $category->contextid]);
            $this->getDataGenerator()->get_plugin_generator('core_question')
                ->create_question('numerical', null, ['category' => $other->id, 'idnumber' => 'n-s1']);
        } else if ($case === 'type') {
            $DB->set_field('question', 'qtype', 'description', ['id' => $children['s1']]);
            $qtype = \question_bank::load_question_data($children['s2'])->qtype;
            $changes = ['"qtype":"description"' => '"qtype":"' . $qtype . '"',
                '&quot;qtype&quot;:&quot;description&quot;' => '&quot;qtype&quot;:&quot;' . $qtype . '&quot;'];
        } else if ($case === 'draft') {
            $DB->set_field('question_versions', 'status', question_version_status::QUESTION_STATUS_DRAFT, [
                'questionbankentryid' => $entry->id,
            ]);
        } else if ($case === 'nested') {
            $DB->set_field('question_bank_entries', 'idnumber', null, ['id' => $entry->id]);
            $DB->set_field('question_bank_entries', 'idnumber', 'n-s1', ['id' => get_question_bank_entry($question->id)->id]);
            $changes = ['{"idnumber":null' => '{"idnumber":"n-s1"', '{&quot;idnumber&quot;:null' =>
                '{&quot;idnumber&quot;:&quot;n-s1&quot;'];
        }
        \question_bank::notify_question_edited($children['s1']);
        \question_bank::notify_question_edited($question->id);
        [$data, $output] = $this->transfer((int)$question->id, $category, $changes);
        $this->assertEquals(['s1' => 0] + $children, $this->stages($data));
        $this->assertSame(question_version_status::QUESTION_STATUS_DRAFT, $data->status);
        $this->assertNotSame('', $output);
    }

    /**
     * Doubtful questions.
     *
     * @return array
     */
    public static function doubtful_provider(): array {
        return [
            'two questions with the same ID number' => ['twice'],
            'another question type' => ['type'],
            'only a draft' => ['draft'],
            'a question that cannot be a stage' => ['nested'],
        ];
    }

    /**
     * Whoever may add questions, but not use those of others, gets no link to them.
     */
    public function test_question_the_person_may_not_use(): void {
        [$question, $children, $category] = $this->scenario();
        $user = $this->getDataGenerator()->create_user();
        $role = $this->getDataGenerator()->create_role();
        $context = \context::instance_by_id($category->contextid);
        assign_capability('moodle/question:add', CAP_ALLOW, $role, $context->id);
        assign_capability('moodle/question:usemine', CAP_ALLOW, $role, $context->id);
        role_assign($role, $user->id, $context->id);
        $this->setUser($user);
        [$data] = $this->transfer((int)$question->id, $category);
        $this->assertSame(array_fill_keys(array_keys($children), 0), $this->stages($data));
    }

    /**
     * A reference in a file changed by hand.
     */
    public function test_odd_references(): void {
        [, , $category] = $this->scenario();
        $qtype = 'numerical';
        foreach (
            [null, 'n-s1', (object)[], (object)['idnumber' => ['n-s1'], 'qtype' => $qtype],
                (object)['idnumber' => '', 'qtype' => $qtype], (object)['idnumber' => 'n-s1']] as $reference
        ) {
            $this->assertSame(0, children::find_for_import($reference, (int)$category->contextid));
        }
        $this->assertSame(0, children::find_for_import((object)['idnumber' => 'n-s1', 'qtype' => $qtype], 0));
    }
}

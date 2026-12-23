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

use qtype_multistage\local\adapters;
use qtype_multistage\local\piping;

/**
 * Answers of students in the texts of later stages.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_multistage\local\piping
 * @covers     \qtype_multistage\local\adapter\generic
 * @covers     \qtype_multistage\local\adapter\multichoice
 */
final class piping_test extends \advanced_testcase {
    /**
     * Text a reader sees.
     *
     * @param string $html HTML
     * @return string
     */
    private function visible(string $html): string {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * Values are shown as typed, but have no meaning for question types, Markdown or HTML.
     */
    public function test_values_are_inert(): void {
        $typed = '{ta} {@ta@} [[input:ans1]] {#x#} <b>&#123;</b> & \'"';
        $html = piping::apply('<p>{{x}}</p>', ['x' => $typed]);
        $this->assertSame($typed, $this->visible($html));
        $this->assertDoesNotMatchRegularExpression('~[{}\[\]@]|<b>~', $html);
        $this->assertSame($typed, piping::apply('{{x}}', ['x' => $typed], false));
    }

    /**
     * Values become part of the text after its format has been applied.
     *
     * @dataProvider format_provider
     * @param int $format text format
     * @param string $text text of the author
     * @param string $expected HTML that must appear
     */
    public function test_formats(int $format, string $text, string $expected): void {
        $vars = ['x' => '[click](javascript:alert(1)) *a* <i>', 'a_b' => 6, 'c_d' => 7];
        [$html, $newformat] = piping::apply_formatted($text, $format, $vars);
        $this->assertEquals(FORMAT_HTML, $newformat);
        $this->assertStringContainsString($expected, $html);
        $this->assertStringContainsString('[click](javascript:alert(1)) *a* <i>', $this->visible($html));
        $this->assertStringNotContainsString('<a', $html);
        $this->assertStringNotContainsString('<i>', $html);
    }

    /**
     * Formats.
     *
     * @return array
     */
    public static function format_provider(): array {
        return [
            'Markdown' => [(int)FORMAT_MARKDOWN, '**You** wrote: {{x}}', '<strong>You</strong>'],
            'Markdown with a calculation' => [(int)FORMAT_MARKDOWN, '{{= a_b * c_d * 2}} and *{{x}}*', '84'],
            'Markdown with a wildcard' => [(int)FORMAT_MARKDOWN, '{=a*b*c} {{x}}', '{=a*b*c}'],
            'Markdown code' => [(int)FORMAT_MARKDOWN, chr(96) . '{{x}}' . chr(96), '<code>'],
            'HTML' => [(int)FORMAT_HTML, '<em>You</em> wrote: {{x}}', '<em>You</em>'],
            'plain text' => [(int)FORMAT_PLAIN, '1 < 2: {{x}}', '1 &lt; 2'],
            'automatic format' => [(int)FORMAT_MOODLE, "One\ntwo {{x}}", '<br'],
        ];
    }

    /**
     * Texts without placeholders keep their format.
     */
    public function test_other_texts_stay_as_they_are(): void {
        $this->assertSame(['*a* {b}', 4], piping::apply_formatted('*a* {b}', 4, ['b' => 1]));
    }

    /**
     * An answer can be a web address in a link, but not a script.
     */
    public function test_addresses(): void {
        $link = '<a class="b" href="{{x}}">Link</a>';
        $script = 'javascript:alert(1)';
        $this->assertSame('<a class="b" href="…">Link</a>', piping::apply($link, ['x' => $script]));
        $this->assertStringContainsString('href="…"', piping::apply($link, ['x' => "java\tscript:alert(1)"]));
        $address = 'https://example.com/a?b=c:d';
        $this->assertStringContainsString("href=\"$address\"", piping::apply($link, ['x' => $address]));
        $this->assertStringContainsString('href="page.php?a=b:c"', piping::apply($link, ['x' => 'page.php?a=b:c']));
        [$html] = piping::apply_formatted('[Link]({{x}})', (int)FORMAT_MARKDOWN, ['x' => $script]);
        $this->assertStringContainsString('<a', $html);
        $this->assertStringNotContainsString('javascript', $html);
        // Outside of addresses, a colon is only a colon.
        $this->assertSame('y = ratio: 3', piping::apply('y = {{x}}', ['x' => 'ratio: 3']));
        $this->assertSame('<img alt="ratio: 3">', piping::apply('<img alt="{{x}}">', ['x' => 'ratio: 3']));
    }

    /**
     * Show a question with variables, as the engine does.
     *
     * @param \question_definition $question question
     * @param array $vars variables
     * @return string HTML
     */
    private function show(\question_definition $question, array $vars): string {
        $this->resetAfterTest();
        $this->setAdminUser();
        $quba = \question_engine::make_questions_usage_by_activity('unit_test', \context_system::instance());
        $quba->set_preferred_behaviour('deferredfeedback');
        $slot = $quba->add_question($question, 1);
        adapters::for_qtype($question->get_type_name())->prepare($question, $vars, null);
        $quba->start_question($slot);
        return $quba->render_question($slot, new \question_display_options());
    }

    /**
     * A wildcard in an answer is not replaced by its value in a calculated stage.
     */
    public function test_calculated_stage(): void {
        global $CFG;
        require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
        $question = \test_question_maker::make_question('calculated');
        $question->questiontext = 'You typed "{{x}}". What is {a} + {b}?';
        $html = $this->show($question, ['x' => '{a} {={a}+1}']);
        $this->assertStringContainsString('You typed "{a} {={a}+1}".', $this->visible($html));
        $this->assertStringNotContainsString('What is {a}', $this->visible($html));
    }

    /**
     * Question text and choices in Markdown.
     */
    public function test_markdown_stage(): void {
        global $CFG;
        require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
        $question = \test_question_maker::make_a_multichoice_single_question();
        $question->questiontext = 'You **typed** {{x}}.';
        $question->questiontextformat = FORMAT_MARKDOWN;
        foreach ($question->answers as $answer) {
            $answer->answer = 'Choice {{x}}';
            $answer->answerformat = FORMAT_MARKDOWN;
        }
        $html = $this->show($question, ['x' => '[click](javascript:alert(1))']);
        $this->assertStringContainsString('<strong>typed</strong>', $html);
        $this->assertStringContainsString('typed [click](javascript:alert(1)).', $this->visible($html));
        $this->assertStringContainsString('Choice [click](javascript:alert(1))', $this->visible($html));
        $this->assertStringNotContainsString('href="javascript', $html);
    }
}

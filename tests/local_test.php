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

use qtype_multistage\local\expression;
use qtype_multistage\local\expression_error;
use qtype_multistage\local\grader;
use qtype_multistage\local\graph;
use qtype_multistage\local\piping;
use qtype_multistage\local\state;

/**
 * Unit tests of the expression language, piping, the stage graph and grading.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_multistage\local\expression
 * @covers     \qtype_multistage\local\piping
 * @covers     \qtype_multistage\local\graph
 * @covers     \qtype_multistage\local\grader
 * @covers     \qtype_multistage\local\state
 * @covers     \qtype_multistage\local\plain_text
 */
final class local_test extends \basic_testcase {
    /**
     * Expressions and their values.
     *
     * @return array
     */
    public static function expression_provider(): array {
        return [
            'precedence' => ['2 + 3 * 4', [], 14.0],
            'power is right associative' => ['2 ^ 3 ^ 2', [], 512.0],
            'unary minus binds weaker than power' => ['-2 ^ 2', [], -4.0],
            'dotted variables' => ['lag_sec * 1200', ['lag_sec' => '45'], 54000.0],
            'comparison' => ['s1.fraction >= 0.8', ['s1.fraction' => 0.9], true],
            'case-insensitive text' => ["s1.clean == 'option b'", ['s1.clean' => 'Option B'], true],
            'word operators' => ['1 < 2 and not (3 < 2)', [], true],
            'functions' => ['round(max(1, 2.345, 2), 1)', [], 2.3],
            'if' => ["if(x > 1, 'big', 'small')", ['x' => 5], 'big'],
            'numbers from text' => ["num('4,000 U') + 1", [], 4001.0],
            'too large for a number' => ["num('1e999') + 1", [], 1.0],
            'contains' => ["contains(s1.clean, 'aspirin')", ['s1.clean' => 'Administer Aspirin'], true],
        ];
    }

    /**
     * Evaluate expressions.
     *
     * @dataProvider expression_provider
     * @param string $source expression
     * @param array $vars variables
     * @param mixed $expected value
     */
    public function test_expression(string $source, array $vars, $expected): void {
        $value = expression::evaluate($source, $vars);
        if (is_float($expected)) {
            $this->assertEqualsWithDelta($expected, $value, 1e-9);
        } else {
            $this->assertSame($expected, $value);
        }
    }

    /**
     * Anything that is not an expression is rejected, nothing is executed.
     */
    public function test_invalid_expressions(): void {
        foreach (['', '2 +', 'foo(1)', '(1', '1 2', 'system("ls")', '$x', 'x = 1', '1 ; 2', str_repeat('1+', 600) . '1'] as $bad) {
            $this->assertNotNull(expression::check($bad), $bad);
        }
        $this->expectException(expression_error::class);
        expression::evaluate('1 / 0', []);
    }

    /**
     * Results that are no finite number are refused, because they cannot be stored with the attempt.
     *
     * @dataProvider infinite_provider
     * @param string $source expression
     */
    public function test_infinite_results(string $source): void {
        $this->expectException(expression_error::class);
        expression::evaluate($source, ['x' => '1e300']);
    }

    /**
     * Expressions whose result is infinite or undefined for x = 1e300.
     *
     * @return array
     */
    public static function infinite_provider(): array {
        return [['x * x'], ['-(x * x)'], ['1e999'], ['x * x - x * x'], ['x * 1e10 + 1'], ['pow(x, 2)']];
    }

    /**
     * A state that cannot be written is an error. An empty state would erase the stages of the student.
     */
    public function test_state_that_cannot_be_stored(): void {
        $state = new state();
        $state->vars = ['dose' => INF];
        $this->expectException(\JsonException::class);
        $state->encode();
    }

    /**
     * Titles keep signs such as "<", but no tags.
     */
    public function test_titles_with_signs(): void {
        $titles = ['Dose for n<30 & "A"', 'p<0.05', 'pH < 7', 'x<y <b>bold</b>'];
        $graph = graph::from_json(json_encode(['stages' => array_map(
            fn(int $i): array => ['key' => 's' . $i, 'title' => $titles[$i]],
            array_keys($titles)
        )]));
        $this->assertSame(
            ['Dose for n<30 & "A"', 'p<0.05', 'pH < 7', 'x<y bold'],
            array_column(array_values($graph->stages), 'title')
        );
    }

    /**
     * Variables are escaped and calculated.
     */
    public function test_piping(): void {
        $vars = ['s1.clean' => 'Fail<over>', 'lag_sec' => 45];
        $this->assertSame('You chose Fail&lt;over&gt;.', piping::apply('You chose {{s1.clean}}.', $vars));
        $this->assertSame('54000 tx', piping::apply('{{= lag_sec * 1200 }} tx', $vars));
        $this->assertSame('…', piping::apply('{{unknown}}', $vars));
        $this->assertSame('0.333333', piping::apply('{{= 1/3}}', []));
    }

    /**
     * The sample scenario: branching by answer pattern, variables, weights.
     *
     * @return graph
     */
    private function outage(): graph {
        return graph::from_json(json_encode(['stages' => [
            ['key' => 's1', 'title' => 'Triage', 'childquestionid' => 11, 'initial' => 1, 'weight' => 1,
                'transitions' => [
                    ['to' => 's2a', 'type' => 'response_regex', 'value' => 'failover',
                        'setvars' => [['name' => 'lag_sec', 'expr' => '45']]],
                    ['to' => 's2b', 'type' => 'always', 'penalty' => 0.1]]],
            ['key' => 's2a', 'title' => 'Recovery', 'childquestionid' => 12, 'weight' => 2,
                'transitions' => [['to' => 's3', 'type' => 'always']]],
            ['key' => 's2b', 'title' => 'Crash', 'childquestionid' => 13, 'weight' => 1,
                'transitions' => [['to' => 's3', 'type' => 'always']]],
            ['key' => 's3', 'title' => 'Post-mortem', 'childquestionid' => 14, 'weight' => 2],
        ]]));
    }

    /**
     * Rules and validation.
     */
    public function test_graph(): void {
        $graph = $this->outage();
        $this->assertSame([], $graph->validate());
        $this->assertSame('s1', $graph->initial_key());
        $this->assertEqualsWithDelta(4.0, $graph->max_remaining_weight('s1'), 1e-9);
        $rule = $graph->choose($graph->stage('s1'), 1.0, 'Failover to replica', []);
        $this->assertSame('s2a', $rule->to);
        $this->assertEquals(['lag_sec' => 45.0], $graph->assign($rule, []));
        $this->assertSame('s2b', $graph->choose($graph->stage('s1'), 1.0, 'Flush the cache', [])->to);

        $loop = graph::from_json(json_encode(['stages' => [
            ['key' => 'a', 'title' => 'A', 'childquestionid' => 1, 'initial' => 1, 'transitions' => [['to' => 'b']]],
            ['key' => 'b', 'title' => 'B', 'childquestionid' => 1, 'transitions' => [['to' => 'a']]],
            ['key' => 'c', 'title' => 'C', 'childquestionid' => 1],
        ]]));
        $codes = array_column($loop->validate(), 1);
        $this->assertContains('errcycle', $codes);
        $this->assertContains('errunreachable', $codes);
    }

    /**
     * Empty and duplicated entries get their own, clear errors.
     */
    public function test_validation_messages(): void {
        $graph = graph::from_json(json_encode(['stages' => [
            ['key' => 'a', 'title' => ' ', 'childquestionid' => 1, 'initial' => 1, 'weight' => 0,
                'exports' => [['name' => 'x', 'source' => 'raw'], ['name' => 'x', 'source' => 'clean'],
                    ['name' => '', 'source' => 'raw']],
                'transitions' => [['to' => 'b', 'type' => 'always'], ['to' => 'b', 'type' => 'fraction_gte', 'value' => ''],
                    ['to' => null, 'type' => 'var_expr', 'value' => 'x > 1', 'setvars' => [['name' => 'y', 'expr' => '1'],
                        ['name' => 'y', 'expr' => '2'], ['name' => 'z', 'expr' => '']]]]],
            ['key' => '', 'title' => 'B', 'childquestionid' => 1, 'weight' => 0],
            ['key' => 'b', 'title' => 'C', 'childquestionid' => 1, 'weight' => 0],
        ]]));
        $codes = array_column($graph->validate(), 1);
        foreach (
            ['errtitleempty', 'errduplicatevar', 'errvarnameempty', 'errruleunreachable', 'errconditionempty',
                'errkeyempty', 'errnoweight', 'errexprempty'] as $code
        ) {
            $this->assertContains($code, $codes);
        }
        $nostart = graph::from_json(json_encode(['stages' => [['key' => 'a', 'title' => 'A', 'childquestionid' => 1]]]));
        $this->assertContains('errnoinitial', array_column($nostart->validate(), 1));
    }

    /**
     * Grading: weights, unreached stages, retries, penalties, methods.
     */
    public function test_grading(): void {
        $graph = $this->outage();
        $options = (object)['grademethod' => 'weighted', 'navmode' => 'strict', 'backtrackpenalty' => 0.1,
            'retrypenalty' => 0.1, 'pathmultiplier' => 1.1];
        $grader = new grader($graph, $options);
        $state = new state();
        $state->active = (object)['key' => 's1', 'slot' => 1, 'tries' => 0, 'vars' => []];
        // Stopping after a perfect first stage is measured against the heaviest path: 1 / 5.
        $this->assertEqualsWithDelta(0.2, $grader->grade($state, 1.0)[0], 1e-9);

        $state->active = null;
        $state->history = [
            (object)['key' => 's1', 'fraction' => 1.0, 'tries' => 0, 'weight' => 1, 'penalty' => 0.0],
            (object)['key' => 's2a', 'fraction' => 0.5, 'tries' => 1, 'weight' => 2, 'penalty' => 0.0],
            (object)['key' => 's3', 'fraction' => 1.0, 'tries' => 0, 'weight' => 2, 'penalty' => 0.0],
        ];
        $this->assertEqualsWithDelta(0.76, $grader->grade($state)[0], 1e-9);
        $this->assertEqualsWithDelta(0.76, $grader->grade(state::decode($state->encode()))[0], 1e-9);
        $options->grademethod = 'terminal';
        $this->assertEqualsWithDelta(1.0, $grader->grade($state)[0], 1e-9);
        $options->grademethod = 'weighted';
        $options->navmode = 'backtrack';
        $state->backtracks = 2;
        $this->assertEqualsWithDelta(0.56, $grader->grade($state)[0], 1e-9);
        $state->history[1]->fraction = null;
        $this->assertTrue($grader->grade($state)[1]);
    }
}

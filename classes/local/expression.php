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

/**
 * A small, safe expression language for conditions, variables and error carried forward.
 *
 * Supports numbers, 'strings', variables (s1.raw, budget_left), + - * / % ^, comparisons,
 * && || !, and the functions listed in FUNCTIONS. Nothing is passed to eval().
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class expression {
    /** @var array<string,int> Function name => number of arguments (-1 any, at least one). */
    public const FUNCTIONS = [
        'abs' => 1, 'ceil' => 1, 'floor' => 1, 'sqrt' => 1, 'ln' => 1, 'log10' => 1,
        'round' => -1, 'min' => -1, 'max' => -1, 'pow' => 2, 'if' => 3,
        'contains' => 2, 'lower' => 1, 'len' => 1, 'num' => 1,
    ];

    /** @var int Longest expression accepted, to keep evaluation cheap. */
    public const MAXLENGTH = 1000;

    /** @var array AST of the expression. */
    private array $ast;

    /** @var array tokens while parsing. */
    private array $tokens = [];

    /** @var int parser position. */
    private int $pos = 0;

    /**
     * Parse an expression.
     *
     * @param string $source the expression
     * @throws expression_error if it cannot be parsed
     */
    public function __construct(string $source) {
        $source = trim($source);
        if ($source === '') {
            throw new expression_error('exprempty');
        }
        if (\core_text::strlen($source) > self::MAXLENGTH) {
            throw new expression_error('exprtoolong');
        }
        $this->tokens = self::tokenise($source);
        $this->pos = 0;
        $this->ast = $this->parse_binary(0);
        if ($this->pos < count($this->tokens)) {
            throw new expression_error('exprunexpected', $this->tokens[$this->pos][1]);
        }
    }

    /**
     * Check an expression and return the error key, or null when it is fine.
     *
     * @param string $source expression
     * @return expression_error|null
     */
    public static function check(string $source): ?expression_error {
        try {
            new self($source);
            return null;
        } catch (expression_error $e) {
            return $e;
        }
    }

    /**
     * Evaluate an expression with variables.
     *
     * @param string $source expression
     * @param array $vars name => value
     * @return float|string|bool
     */
    public static function evaluate(string $source, array $vars) {
        return (new self($source))->value($vars);
    }

    /**
     * The variable names the expression reads.
     *
     * @return string[]
     */
    public function variables(): array {
        $names = [];
        $walk = function (array $node) use (&$walk, &$names) {
            if ($node[0] === 'var') {
                $names[$node[1]] = true;
            }
            foreach (array_slice($node, 1) as $child) {
                if (is_array($child)) {
                    if (isset($child[0]) && is_string($child[0])) {
                        $walk($child);
                    } else {
                        foreach ($child as $arg) {
                            $walk($arg);
                        }
                    }
                }
            }
        };
        $walk($this->ast);
        return array_keys($names);
    }

    /**
     * Evaluate the parsed expression.
     *
     * @param array $vars name => value; unknown names evaluate to an empty string
     * @return float|string|bool
     */
    public function value(array $vars) {
        return $this->run($this->ast, $vars);
    }

    /**
     * Split the source into tokens.
     *
     * @param string $source expression
     * @return array list of [type, text]
     */
    private static function tokenise(string $source): array {
        $tokens = [];
        $pattern = '~\s*(?:(\d+(?:\.\d+)?(?:[eE][+-]?\d+)?|\.\d+)|(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")'
            . '|([A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)*)|(==|!=|<=|>=|&&|\|\||[-+*/%^<>!(),]))~A';
        $offset = 0;
        $length = strlen($source);
        while ($offset < $length) {
            if (!preg_match($pattern, $source, $m, 0, $offset)) {
                if (trim(substr($source, $offset)) === '') {
                    break;
                }
                throw new expression_error('exprunexpected', substr($source, $offset, 10));
            }
            $offset += strlen($m[0]);
            if (isset($m[1]) && $m[1] !== '') {
                $tokens[] = ['num', $m[1]];
            } else if (isset($m[2]) && $m[2] !== '') {
                $tokens[] = ['str', stripcslashes(substr($m[2], 1, -1))];
            } else if (isset($m[3]) && $m[3] !== '') {
                $lower = strtolower($m[3]);
                if ($lower === 'true' || $lower === 'false') {
                    $tokens[] = ['bool', $lower];
                } else if ($lower === 'and' || $lower === 'or' || $lower === 'not') {
                    $tokens[] = ['op', ['and' => '&&', 'or' => '||', 'not' => '!'][$lower]];
                } else {
                    $tokens[] = ['name', $m[3]];
                }
            } else if (isset($m[4]) && $m[4] !== '') {
                $tokens[] = ['op', $m[4]];
            } else {
                break;
            }
        }
        return $tokens;
    }

    /** @var array<string,int> Binary operator precedence. */
    private const PRECEDENCE = [
        '||' => 1, '&&' => 2, '==' => 3, '!=' => 3, '<' => 4, '<=' => 4, '>' => 4, '>=' => 4,
        '+' => 5, '-' => 5, '*' => 6, '/' => 6, '%' => 6, '^' => 8,
    ];

    /**
     * Precedence-climbing parser for binary operators.
     *
     * @param int $minprec lowest precedence accepted
     * @return array AST node
     */
    private function parse_binary(int $minprec): array {
        $left = $this->parse_unary();
        while (true) {
            $token = $this->tokens[$this->pos] ?? null;
            if (!$token || $token[0] !== 'op' || !isset(self::PRECEDENCE[$token[1]])) {
                return $left;
            }
            $prec = self::PRECEDENCE[$token[1]];
            if ($prec < $minprec) {
                return $left;
            }
            $this->pos++;
            // The power operator is right-associative, everything else left-associative.
            $right = $this->parse_binary($token[1] === '^' ? $prec : $prec + 1);
            $left = ['bin', $token[1], $left, $right];
        }
    }

    /**
     * Parse unary minus and not.
     *
     * @return array AST node
     */
    private function parse_unary(): array {
        $token = $this->tokens[$this->pos] ?? null;
        if ($token && $token[0] === 'op' && ($token[1] === '-' || $token[1] === '!' || $token[1] === '+')) {
            $this->pos++;
            // Unary minus binds weaker than ^ so -2^2 is -4, as in mathematics.
            $operand = $token[1] === '!' ? $this->parse_unary() : $this->parse_binary(7);
            return ['un', $token[1], $operand];
        }
        return $this->parse_primary();
    }

    /**
     * Parse numbers, strings, names, calls and brackets.
     *
     * @return array AST node
     */
    private function parse_primary(): array {
        $token = $this->tokens[$this->pos] ?? null;
        if (!$token) {
            throw new expression_error('exprincomplete');
        }
        $this->pos++;
        switch ($token[0]) {
            case 'num':
                return ['lit', (float)$token[1]];
            case 'str':
                return ['lit', $token[1]];
            case 'bool':
                return ['lit', $token[1] === 'true'];
            case 'name':
                $next = $this->tokens[$this->pos] ?? null;
                if ($next && $next[0] === 'op' && $next[1] === '(') {
                    $name = strtolower($token[1]);
                    if (!array_key_exists($name, self::FUNCTIONS)) {
                        throw new expression_error('exprunknownfunction', $token[1]);
                    }
                    $this->pos++;
                    $args = [];
                    if (!$this->accept(')')) {
                        do {
                            $args[] = $this->parse_binary(0);
                        } while ($this->accept(','));
                        $this->expect(')');
                    }
                    $want = self::FUNCTIONS[$name];
                    if (($want >= 0 && count($args) !== $want) || ($want < 0 && !$args)) {
                        throw new expression_error('exprargs', $name);
                    }
                    return ['call', $name, $args];
                }
                return ['var', $token[1]];
            case 'op':
                if ($token[1] === '(') {
                    $inner = $this->parse_binary(0);
                    $this->expect(')');
                    return $inner;
                }
        }
        throw new expression_error('exprunexpected', is_string($token[1]) ? $token[1] : '');
    }

    /**
     * Consume an operator if it is next.
     *
     * @param string $op operator
     * @return bool
     */
    private function accept(string $op): bool {
        $token = $this->tokens[$this->pos] ?? null;
        if ($token && $token[0] === 'op' && $token[1] === $op) {
            $this->pos++;
            return true;
        }
        return false;
    }

    /**
     * Require an operator.
     *
     * @param string $op operator
     */
    private function expect(string $op): void {
        if (!$this->accept($op)) {
            throw new expression_error('exprexpected', $op);
        }
    }

    /**
     * Number value of anything. A number too large to calculate with, such as 1e999, counts as no number.
     *
     * @param mixed $value value
     * @return float
     */
    public static function to_number($value): float {
        $number = self::parse_number($value);
        return is_finite($number) ? $number : 0.0;
    }

    /**
     * Number in a value.
     *
     * @param mixed $value value
     * @return float
     */
    private static function parse_number($value): float {
        if (is_bool($value)) {
            return $value ? 1.0 : 0.0;
        }
        if (is_numeric($value)) {
            return (float)$value;
        }
        if (is_string($value)) {
            // Accept "4,000 U" or "42,5" as typed by students: keep the first number.
            $clean = str_replace([' ', "\u{00a0}", "\u{2009}", "\u{202f}", "'", "\u{2019}"], '', $value);
            $clean = str_replace("\u{2212}", '-', $clean);
            // The numerical question takes 3x10^4 and 3*10**4 for 3e4, and so does a calculation with its answer.
            $clean = preg_replace('~(?<=\d)(?:x|\*|×)10(?:\^|\*\*)(?=[+-]?\d)~u', 'e', $clean) ?? $clean;
            // A group of thousands never starts with a zero: 0,125 is an eighth.
            if (preg_match('~^-?[1-9]\d{0,2}(,\d{3})+(?!\d)(\.\d+)?~', $clean, $m)) {
                return (float)str_replace(',', '', $m[0]);
            }
            if (preg_match('~^-?[1-9]\d{0,2}(\.\d{3})+,\d+~', $clean, $m)) {
                return (float)str_replace(['.', ','], ['', '.'], $m[0]);
            }
            if (preg_match('~-?(?:\d+(?:[.,]\d+)?|[.,]\d+)(?:[eE][+-]?\d+)?~', $clean, $m)) {
                return (float)str_replace(',', '.', $m[0]);
            }
        }
        return 0.0;
    }

    /**
     * Truth value of anything.
     *
     * @param mixed $value value
     * @return bool
     */
    public static function to_bool($value): bool {
        if (is_string($value)) {
            return $value !== '' && $value !== '0';
        }
        return (bool)$value;
    }

    /**
     * Evaluate a node. A result that is not a finite number is refused: it could not be stored with the attempt.
     *
     * @param array $node AST node
     * @param array $vars variables
     * @return float|string|bool
     */
    private function run(array $node, array $vars) {
        $value = $this->run_node($node, $vars);
        if (is_float($value) && !is_finite($value)) {
            throw new expression_error('exprrange');
        }
        return $value;
    }

    /**
     * Evaluate a node without looking at the result.
     *
     * @param array $node AST node
     * @param array $vars variables
     * @return float|string|bool
     */
    private function run_node(array $node, array $vars) {
        switch ($node[0]) {
            case 'lit':
                return $node[1];
            case 'var':
                return $vars[$node[1]] ?? '';
            case 'un':
                $value = $this->run($node[2], $vars);
                if ($node[1] === '!') {
                    return !self::to_bool($value);
                }
                return $node[1] === '-' ? -self::to_number($value) : self::to_number($value);
            case 'bin':
                return $this->binary($node[1], $node[2], $node[3], $vars);
            case 'call':
                return $this->call($node[1], $node[2], $vars);
        }
        throw new expression_error('exprunexpected', '');
    }

    /**
     * Evaluate a binary operation.
     *
     * @param string $op operator
     * @param array $left left node
     * @param array $right right node
     * @param array $vars variables
     * @return float|string|bool
     */
    private function binary(string $op, array $left, array $right, array $vars) {
        if ($op === '&&') {
            return self::to_bool($this->run($left, $vars)) && self::to_bool($this->run($right, $vars));
        }
        if ($op === '||') {
            return self::to_bool($this->run($left, $vars)) || self::to_bool($this->run($right, $vars));
        }
        $a = $this->run($left, $vars);
        $b = $this->run($right, $vars);
        if ($op === '==' || $op === '!=') {
            $same = (is_numeric($a) || is_bool($a)) && (is_numeric($b) || is_bool($b))
                ? abs(self::to_number($a) - self::to_number($b)) < 1e-9
                : \core_text::strtolower(trim((string)$a)) === \core_text::strtolower(trim((string)$b));
            return $op === '==' ? $same : !$same;
        }
        if (
            $op === '+' && is_string($a) && !is_numeric($a) && $a !== '' ||
                $op === '+' && is_string($b) && !is_numeric($b) && $b !== ''
        ) {
            return $a . $b;
        }
        $x = self::to_number($a);
        $y = self::to_number($b);
        switch ($op) {
            case '<':
                return $x < $y;
            case '<=':
                return $x <= $y;
            case '>':
                return $x > $y;
            case '>=':
                return $x >= $y;
            case '+':
                return $x + $y;
            case '-':
                return $x - $y;
            case '*':
                return $x * $y;
            case '/':
                if ($y == 0.0) {
                    throw new expression_error('exprdivzero');
                }
                return $x / $y;
            case '%':
                if ($y == 0.0) {
                    throw new expression_error('exprdivzero');
                }
                return fmod($x, $y);
            case '^':
                $result = $x ** $y;
                if (!is_finite($result)) {
                    throw new expression_error('exprrange');
                }
                return $result;
        }
        throw new expression_error('exprunexpected', $op);
    }

    /**
     * Evaluate a function call.
     *
     * @param string $name function
     * @param array $args argument nodes
     * @param array $vars variables
     * @return float|string|bool
     */
    private function call(string $name, array $args, array $vars) {
        if ($name === 'if') {
            return self::to_bool($this->run($args[0], $vars)) ? $this->run($args[1], $vars) : $this->run($args[2], $vars);
        }
        $values = array_map(fn($arg) => $this->run($arg, $vars), $args);
        switch ($name) {
            case 'contains':
                return \core_text::strpos(
                    \core_text::strtolower((string)$values[0]),
                    \core_text::strtolower((string)$values[1])
                ) !== false;
            case 'lower':
                return \core_text::strtolower((string)$values[0]);
            case 'len':
                return (float)\core_text::strlen((string)$values[0]);
        }
        $numbers = array_map([self::class, 'to_number'], $values);
        switch ($name) {
            case 'num':
                return $numbers[0];
            case 'abs':
                return abs($numbers[0]);
            case 'ceil':
                return ceil($numbers[0]);
            case 'floor':
                return floor($numbers[0]);
            case 'sqrt':
                if ($numbers[0] < 0) {
                    throw new expression_error('exprrange');
                }
                return sqrt($numbers[0]);
            case 'ln':
            case 'log10':
                if ($numbers[0] <= 0) {
                    throw new expression_error('exprrange');
                }
                return $name === 'ln' ? log($numbers[0]) : log10($numbers[0]);
            case 'round':
                return round($numbers[0], (int)($numbers[1] ?? 0));
            case 'min':
                return min($numbers);
            case 'max':
                return max($numbers);
            case 'pow':
                $result = $numbers[0] ** $numbers[1];
                if (!is_finite($result)) {
                    throw new expression_error('exprrange');
                }
                return $result;
        }
        throw new expression_error('exprunknownfunction', $name);
    }
}

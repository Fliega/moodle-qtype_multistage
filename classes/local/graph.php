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
 * The stages of a multistage question and the rules between them.
 *
 * One class serves the edit form (JSON from the builder), the question definition
 * (records from the database) and validation, so all three agree on the rules.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class graph {
    /** @var int Most stages one question may have. */
    public const MAXSTAGES = 50;

    /** @var string[] Condition types. */
    public const CONDITIONS = ['always', 'fraction_gte', 'fraction_lt', 'response_regex', 'var_expr'];

    /** @var array<string,\stdClass> Stages by key, in builder order. */
    public array $stages = [];

    /**
     * Build from the database records loaded by the question type.
     *
     * @param array $stages stage records, each with ->transitions
     * @return self
     */
    public static function from_records(array $stages): self {
        $graph = new self();
        $keys = [];
        foreach ($stages as $record) {
            $keys[$record->id] = $record->stagekey;
        }
        usort($stages, fn($a, $b) => [$a->sortorder, $a->id] <=> [$b->sortorder, $b->id]);
        foreach ($stages as $record) {
            $stage = (object)[
                'id' => (int)$record->id,
                'key' => $record->stagekey,
                'title' => $record->title,
                'childquestionid' => (int)$record->childquestionid,
                'alwayslatest' => (int)$record->alwayslatest,
                'intro' => (string)$record->contextintro,
                'introformat' => (int)$record->contextintroformat,
                'weight' => (float)$record->weight,
                'initial' => (int)$record->isinitial,
                'maxretries' => (int)$record->maxretries,
                'ecf' => (string)$record->ecfexpr,
                'exports' => self::decode_list($record->exportsjson ?? null),
                'optimal' => (int)$record->isoptimal,
                'transitions' => [],
            ];
            $transitions = $record->transitions ?? [];
            usort($transitions, fn($a, $b) => [$a->sortorder, $a->id] <=> [$b->sortorder, $b->id]);
            foreach ($transitions as $t) {
                $stage->transitions[] = (object)[
                    'to' => $t->tostageid ? ($keys[$t->tostageid] ?? null) : null,
                    'type' => $t->conditiontype,
                    'value' => (string)$t->conditionvalue,
                    'setvars' => self::decode_list($t->setvarsjson ?? null),
                    'penalty' => (float)$t->pathpenalty,
                ];
            }
            $graph->stages[$stage->key] = $stage;
        }
        return $graph;
    }

    /**
     * Build from the builder's JSON.
     *
     * @param string $json JSON
     * @return self
     */
    public static function from_json(string $json): self {
        $graph = new self();
        $data = json_decode($json, false);
        if (!is_object($data) || !isset($data->stages) || !is_array($data->stages)) {
            return $graph;
        }
        foreach (array_slice($data->stages, 0, self::MAXSTAGES + 1) as $i => $in) {
            if (!is_object($in)) {
                continue;
            }
            $key = clean_param((string)($in->key ?? ''), PARAM_ALPHANUMEXT);
            $stage = (object)[
                'id' => 0,
                'key' => $key,
                'title' => clean_param((string)($in->title ?? ''), PARAM_TEXT),
                'childquestionid' => (int)($in->childquestionid ?? 0),
                'alwayslatest' => empty($in->alwayslatest) ? 0 : 1,
                'intro' => (string)($in->intro ?? ''),
                'introformat' => FORMAT_MARKDOWN,
                'weight' => (float)($in->weight ?? 1),
                'initial' => empty($in->initial) ? 0 : 1,
                'maxretries' => (int)($in->maxretries ?? 0),
                'ecf' => trim((string)($in->ecf ?? '')),
                'exports' => self::clean_pairs($in->exports ?? [], 'source'),
                'optimal' => empty($in->optimal) ? 0 : 1,
                'transitions' => [],
            ];
            foreach ((array)($in->transitions ?? []) as $t) {
                if (!is_object($t)) {
                    continue;
                }
                $to = isset($t->to) && $t->to !== '' && $t->to !== null ? clean_param((string)$t->to, PARAM_ALPHANUMEXT) : null;
                $stage->transitions[] = (object)[
                    'to' => $to,
                    'type' => (string)($t->type ?? 'always'),
                    'value' => trim((string)($t->value ?? '')),
                    'setvars' => self::clean_pairs($t->setvars ?? [], 'expr'),
                    'penalty' => (float)($t->penalty ?? 0),
                ];
            }
            // Duplicate keys are kept apart so validation can report them.
            $graph->stages[isset($graph->stages[$key]) ? $key . '#' . $i : $key] = $stage;
        }
        return $graph;
    }

    /**
     * Encode for the builder.
     *
     * @param array $children childquestionid => [name, qtype, qtypename] for labels
     * @return string JSON
     */
    public function to_json(array $children = []): string {
        $out = ['stages' => []];
        foreach ($this->stages as $stage) {
            $item = (array)$stage;
            unset($item['id'], $item['introformat']);
            $item['child'] = $children[$stage->childquestionid] ?? null;
            $out['stages'][] = $item;
        }
        return json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Decode a JSON list column.
     *
     * @param string|null $json JSON
     * @return array list of objects
     */
    private static function decode_list(?string $json): array {
        if ($json === null || $json === '') {
            return [];
        }
        $list = json_decode($json, false);
        return is_array($list) ? array_values(array_filter($list, 'is_object')) : [];
    }

    /**
     * Clean name/value pairs from the builder.
     *
     * @param mixed $pairs input
     * @param string $field name of the value field
     * @return array
     */
    private static function clean_pairs($pairs, string $field): array {
        $out = [];
        foreach ((array)$pairs as $pair) {
            if (!is_object($pair)) {
                continue;
            }
            $name = trim((string)($pair->name ?? ''));
            $value = trim((string)($pair->$field ?? ''));
            if ($name === '' && $value === '') {
                continue;
            }
            $out[] = (object)['name' => $name, $field => $value];
        }
        return $out;
    }

    /**
     * Key of the start stage.
     *
     * @return string|null
     */
    public function initial_key(): ?string {
        foreach ($this->stages as $key => $stage) {
            if ($stage->initial) {
                return $key;
            }
        }
        return array_key_first($this->stages);
    }

    /**
     * Get a stage.
     *
     * @param string $key stage key
     * @return \stdClass|null
     */
    public function stage(string $key): ?\stdClass {
        return $this->stages[$key] ?? null;
    }

    /**
     * Turn a teacher's pattern into a PCRE pattern.
     *
     * @param string $pattern pattern without delimiters
     * @return string
     */
    public static function regex(string $pattern): string {
        return '~' . str_replace('~', '\~', $pattern) . '~iu';
    }

    /**
     * Check a teacher's pattern.
     *
     * @param string $pattern pattern
     * @return bool
     */
    public static function valid_regex(string $pattern): bool {
        if ($pattern === '') {
            return false;
        }
        // The @ is deliberate: preg_match warns for invalid patterns and we report it ourselves.
        return @preg_match(self::regex($pattern), '') !== false;
    }

    /**
     * Variables a stage exports after it is locked.
     *
     * @param \stdClass $stage stage
     * @param array $result ['raw', 'clean', 'fraction']
     * @param array $vars variables before this stage
     * @return array name => value of the new variables, including built-in ones
     */
    public function exports(\stdClass $stage, array $result, array $vars): array {
        $fraction = $result['fraction'];
        $new = [
            $stage->key . '.raw' => (string)$result['raw'],
            $stage->key . '.clean' => (string)$result['clean'],
            $stage->key . '.fraction' => $fraction === null ? '' : round((float)$fraction, 7),
        ];
        $scope = $vars + $new + ['raw' => $result['raw'], 'clean' => $result['clean'], 'fraction' => (float)$fraction];
        foreach ($stage->exports as $export) {
            $source = $export->source;
            $value = '';
            if ($source === 'raw' || $source === 'clean' || $source === 'fraction') {
                $value = $scope[$source];
            } else if (strpos($source, 'regex:') === 0) {
                $pattern = substr($source, 6);
                if (self::valid_regex($pattern) && preg_match(self::regex($pattern), (string)$result['clean'], $m)) {
                    $value = $m[1] ?? $m[0];
                } else if (self::valid_regex($pattern) && preg_match(self::regex($pattern), (string)$result['raw'], $m)) {
                    $value = $m[1] ?? $m[0];
                }
            } else if (strpos($source, 'expr:') === 0) {
                try {
                    $value = expression::evaluate(substr($source, 5), $scope);
                } catch (expression_error $e) {
                    $value = '';
                }
            }
            $new[$export->name] = $value;
            $scope[$export->name] = $value;
        }
        return $new;
    }

    /**
     * Choose the rule to follow after a stage is locked.
     *
     * @param \stdClass $stage the stage
     * @param float|null $fraction its score, null while it needs manual grading
     * @param string $clean response summary
     * @param array $vars variables, including this stage's exports
     * @return \stdClass|null the transition, or null when no rule matches (the question ends)
     */
    public function choose(\stdClass $stage, ?float $fraction, string $clean, array $vars): ?\stdClass {
        $scope = $vars + ['fraction' => (float)$fraction, 'clean' => $clean];
        foreach ($stage->transitions as $t) {
            $value = $t->value;
            switch ($t->type) {
                case 'always':
                    return $t;
                case 'fraction_gte':
                    if ($fraction !== null && $fraction + 1e-9 >= (float)$value) {
                        return $t;
                    }
                    break;
                case 'fraction_lt':
                    if ($fraction !== null && $fraction < (float)$value - 1e-9) {
                        return $t;
                    }
                    break;
                case 'response_regex':
                    if (self::valid_regex($value) && preg_match(self::regex($value), $clean)) {
                        return $t;
                    }
                    break;
                case 'var_expr':
                    try {
                        if (expression::to_bool(expression::evaluate($value, $scope))) {
                            return $t;
                        }
                    } catch (expression_error $e) {
                        // A rule that cannot be evaluated does not match.
                        continue 2;
                    }
                    break;
            }
        }
        return null;
    }

    /**
     * Apply the variable assignments of a rule.
     *
     * @param \stdClass $transition rule
     * @param array $vars variables
     * @return array updated variables
     */
    public function assign(\stdClass $transition, array $vars): array {
        foreach ($transition->setvars as $set) {
            try {
                $vars[$set->name] = expression::evaluate($set->expr, $vars);
            } catch (expression_error $e) {
                $vars[$set->name] = '';
            }
        }
        return $vars;
    }

    /**
     * Largest total weight of the stages that can still follow a stage, not counting it.
     *
     * @param string $key stage key
     * @return float
     */
    public function max_remaining_weight(string $key): float {
        $memo = [];
        $best = function (string $k, int $depth) use (&$best, &$memo): float {
            if (isset($memo[$k])) {
                return $memo[$k];
            }
            $max = 0.0;
            if ($depth < self::MAXSTAGES) {
                foreach ($this->stages[$k]->transitions ?? [] as $t) {
                    if ($t->to !== null && isset($this->stages[$t->to])) {
                        $max = max($max, $this->stages[$t->to]->weight + $best($t->to, $depth + 1));
                    }
                }
            }
            return $memo[$k] = $max;
        };
        return isset($this->stages[$key]) ? $best($key, 0) : 0.0;
    }

    /**
     * Longest number of stages that can still follow a stage.
     *
     * @param string $key stage key
     * @return int
     */
    public function max_remaining_steps(string $key): int {
        $memo = [];
        $best = function (string $k, int $depth) use (&$best, &$memo): int {
            if (isset($memo[$k])) {
                return $memo[$k];
            }
            $max = 0;
            if ($depth < self::MAXSTAGES) {
                foreach ($this->stages[$k]->transitions ?? [] as $t) {
                    if ($t->to !== null && isset($this->stages[$t->to])) {
                        $max = max($max, 1 + $best($t->to, $depth + 1));
                    }
                }
            }
            return $memo[$k] = $max;
        };
        return isset($this->stages[$key]) ? $best($key, 0) : 0;
    }

    /**
     * Validate the graph.
     *
     * @return array list of [stagekey or '', string key, detail]
     */
    public function validate(): array {
        $errors = [];
        if (!$this->stages) {
            return [['', 'errnostages', '']];
        }
        if (count($this->stages) > self::MAXSTAGES) {
            $errors[] = ['', 'errtoomanystages', self::MAXSTAGES];
        }
        $initial = 0;
        $builtins = [];
        foreach ($this->stages as $index => $stage) {
            $key = $stage->key;
            if ($key === '') {
                $errors[] = [$key, 'errkeyempty', ''];
            } else if (!preg_match(piping::NAMEPATTERN, $key)) {
                $errors[] = [$key, 'errkey', $key];
            } else if ($index !== $key) {
                $errors[] = [$key, 'errduplicatekey', $key];
            }
            $builtins[$key] = true;
            if (trim($stage->title) === '') {
                $errors[] = [$key, 'errtitleempty', ''];
            } else if (\core_text::strlen($stage->title) > 255) {
                $errors[] = [$key, 'errtitle', ''];
            }
            if ($stage->childquestionid <= 0) {
                $errors[] = [$key, 'errnochild', ''];
            }
            if ($stage->weight < 0 || $stage->weight > 1000) {
                $errors[] = [$key, 'errweight', ''];
            }
            if ($stage->maxretries < 0 || $stage->maxretries > 10) {
                $errors[] = [$key, 'errretries', ''];
            }
            $initial += $stage->initial;
            if ($stage->ecf !== '' && ($e = expression::check($stage->ecf))) {
                $errors[] = [$key, 'errecf', $e->getMessage()];
            }
            foreach (piping::placeholders($stage->intro) as [$calculated, $source]) {
                if ($calculated && ($e = expression::check(html_entity_decode(strip_tags($source))))) {
                    $errors[] = [$key, 'errplaceholder', $source];
                }
            }
            $names = [];
            foreach ($stage->exports as $export) {
                if ($export->name === '') {
                    $errors[] = [$key, 'errvarnameempty', ''];
                } else if (!preg_match(piping::NAMEPATTERN, $export->name)) {
                    $errors[] = [$key, 'errvarname', $export->name];
                } else if (isset($names[$export->name])) {
                    $errors[] = [$key, 'errduplicatevar', $export->name];
                }
                $names[$export->name] = true;
                $source = $export->source;
                if (in_array($source, ['raw', 'clean', 'fraction'], true)) {
                    continue;
                } else if (strpos($source, 'regex:') === 0 && self::valid_regex(substr($source, 6))) {
                    continue;
                } else if (strpos($source, 'expr:') === 0 && !expression::check(substr($source, 5))) {
                    continue;
                }
                $errors[] = [$key, 'errexportsource', $export->name];
            }
            $afteralways = false;
            foreach ($stage->transitions as $i => $t) {
                if ($afteralways) {
                    $errors[] = [$key, 'errruleunreachable', $i + 1];
                }
                if ($t->type === 'always') {
                    $afteralways = true;
                } else if ($t->value === '' && in_array($t->type, self::CONDITIONS, true)) {
                    $errors[] = [$key, 'errconditionempty', $i + 1];
                    continue;
                }
                if (!in_array($t->type, self::CONDITIONS, true)) {
                    $errors[] = [$key, 'errcondition', $t->type];
                    continue;
                }
                if ($t->to !== null && !isset($this->stages[$t->to])) {
                    $errors[] = [$key, 'errtarget', $t->to];
                }
                if ($t->to === $key) {
                    $errors[] = [$key, 'errselfloop', ''];
                }
                if (
                    ($t->type === 'fraction_gte' || $t->type === 'fraction_lt') &&
                        (!is_numeric($t->value) || $t->value < 0 || $t->value > 1)
                ) {
                    $errors[] = [$key, 'errfractionvalue', $t->value];
                }
                if ($t->type === 'response_regex' && !self::valid_regex($t->value)) {
                    $errors[] = [$key, 'errregex', $t->value];
                }
                if ($t->type === 'var_expr' && ($e = expression::check($t->value))) {
                    $errors[] = [$key, 'errexpr', $e->getMessage()];
                }
                if ($t->penalty < 0 || $t->penalty > 1) {
                    $errors[] = [$key, 'errpenalty', ''];
                }
                $setnames = [];
                foreach ($t->setvars as $set) {
                    if ($set->name === '') {
                        $errors[] = [$key, 'errvarnameempty', ''];
                    } else if (!preg_match(piping::NAMEPATTERN, $set->name) || isset($this->stages[$set->name])) {
                        $errors[] = [$key, 'errvarname', $set->name];
                    } else if (isset($setnames[$set->name])) {
                        $errors[] = [$key, 'errduplicatevar', $set->name];
                    } else if (trim($set->expr) === '') {
                        $errors[] = [$key, 'errexprempty', $set->name];
                    } else if ($e = expression::check($set->expr)) {
                        $errors[] = [$key, 'errexpr', $e->getMessage()];
                    }
                    $setnames[$set->name] = true;
                }
            }
        }
        foreach ($this->stages as $stage) {
            foreach ($stage->exports as $export) {
                if (isset($builtins[$export->name])) {
                    $errors[] = [$stage->key, 'errvarname', $export->name];
                }
            }
        }
        if ($initial !== 1) {
            $errors[] = ['', $initial === 0 ? 'errnoinitial' : 'errinitial', ''];
        }
        if (array_sum(array_map(fn($s) => (float)$s->weight, $this->stages)) <= 0) {
            $errors[] = ['', 'errnoweight', ''];
        }
        if (!$errors) {
            $errors = array_merge($errors, $this->validate_structure());
        }
        return $errors;
    }

    /**
     * Check that the rules form no loop and that every stage can be reached.
     *
     * @return array errors
     */
    private function validate_structure(): array {
        $errors = [];
        $colour = [];
        $cycle = null;
        $visit = function (string $key) use (&$visit, &$colour, &$cycle) {
            $colour[$key] = 1;
            foreach ($this->stages[$key]->transitions as $t) {
                if ($t->to === null || $cycle) {
                    continue;
                }
                if (($colour[$t->to] ?? 0) === 1) {
                    $cycle = $t->to;
                    return;
                }
                if (!isset($colour[$t->to])) {
                    $visit($t->to);
                }
            }
            $colour[$key] = 2;
        };
        $start = $this->initial_key();
        $visit($start);
        if ($cycle) {
            $errors[] = [$cycle, 'errcycle', $cycle];
        }
        foreach ($this->stages as $key => $stage) {
            if (!isset($colour[$key])) {
                $errors[] = [$key, 'errunreachable', $key];
            }
        }
        return $errors;
    }

    /**
     * Variable names available when a stage starts, for the builder and validation messages.
     *
     * @return string[]
     */
    public function all_variable_names(): array {
        $names = [];
        foreach ($this->stages as $stage) {
            foreach (['raw', 'clean', 'fraction'] as $part) {
                $names[] = $stage->key . '.' . $part;
            }
            foreach ($stage->exports as $export) {
                $names[] = $export->name;
            }
            foreach ($stage->transitions as $t) {
                foreach ($t->setvars as $set) {
                    $names[] = $set->name;
                }
            }
        }
        return array_values(array_unique($names));
    }
}

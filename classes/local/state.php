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
 * Where a student is in a multistage question: locked stages, the active stage and the variables.
 *
 * Stored as JSON in the question attempt step variables _state (first step) and state (later steps, because a
 * regrade leaves out later variables whose name starts with an underscore). Only server code writes it;
 * it is not part of the expected data, so a browser cannot submit it.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class state {
    /** @var string Name of the step variable. */
    public const VAR = 'state';

    /** @var string Step variable of the first step. Moodle allows only names with an underscore there. */
    public const START_VAR = '_state';

    /** @var int Format version. */
    public const VERSION = 1;

    /** @var int Usage holding the stage questions. */
    public int $shadow = 0;

    /** @var \stdClass|null Active stage: key, slot, tries, vars and, once submitted, fraction. Null when the question has ended. */
    public ?\stdClass $active = null;

    /** @var \stdClass[] Locked stages, in order. */
    public array $history = [];

    /** @var array Variables collected so far. */
    public array $vars = [];

    /** @var int Number of times an earlier stage was reopened. */
    public int $backtracks = 0;

    /** @var int Revision, raised on every change. */
    public int $rev = 0;

    /**
     * State in the question data of a step.
     *
     * @param array $response variables of the step
     * @return string|null JSON, null when the step has no state
     */
    public static function find(array $response): ?string {
        return $response[self::VAR] ?? $response[self::START_VAR] ?? null;
    }

    /**
     * Read from JSON.
     *
     * @param string|null $json JSON, or null for an empty state
     * @return self
     */
    public static function decode(?string $json): self {
        $state = new self();
        if ($json === null || $json === '') {
            return $state;
        }
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return $state;
        }
        $state->shadow = (int)($data['shadow'] ?? 0);
        $state->active = isset($data['active']) && is_array($data['active']) ? (object)($data['active'] + [
            'key' => '', 'slot' => 0, 'tries' => 0, 'vars' => [],
        ]) : null;
        if ($state->active) {
            $state->active->vars = (array)$state->active->vars;
        }
        foreach ((array)($data['history'] ?? []) as $entry) {
            if (is_array($entry)) {
                $entry += ['key' => '', 'title' => '', 'slot' => 0, 'shadow' => 0, 'fraction' => null, 'raw' => '',
                    'clean' => '', 'tries' => 0, 'weight' => 1.0, 'penalty' => 0.0, 'vars' => []];
                $entry['vars'] = (array)$entry['vars'];
                $state->history[] = (object)$entry;
            }
        }
        $state->vars = (array)($data['vars'] ?? []);
        $state->backtracks = (int)($data['backtracks'] ?? 0);
        $state->rev = (int)($data['rev'] ?? 0);
        return $state;
    }

    /**
     * Write as JSON.
     *
     * @return string
     */
    public function encode(): string {
        return json_encode([
            'v' => self::VERSION,
            'shadow' => $this->shadow,
            'active' => $this->active,
            'history' => $this->history,
            'vars' => (object)$this->vars,
            'backtracks' => $this->backtracks,
            'rev' => $this->rev,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * Has the question reached its end?
     *
     * @return bool
     */
    public function is_terminal(): bool {
        return $this->active === null && $this->history !== [];
    }

    /**
     * Find a locked stage.
     *
     * @param string $key stage key
     * @return int|null index in history
     */
    public function history_index(string $key): ?int {
        foreach ($this->history as $i => $entry) {
            if ($entry->key === $key) {
                return $i;
            }
        }
        return null;
    }
}

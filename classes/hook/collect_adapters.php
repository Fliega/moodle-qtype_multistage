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

namespace qtype_multistage\hook;

use qtype_multistage\local\adapter\adapter;

/**
 * Lets other plugins add variable and error carried forward support for their question types.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Add adapters that put multistage variables into a question type.')]
#[\core\attribute\tags('question')]
final class collect_adapters {

    /**
     * Constructor.
     *
     * @param adapter[] $adapters adapters so far
     */
    public function __construct(
        /** @var adapter[] adapters */
        private array $adapters,
    ) {
    }

    /**
     * Add an adapter. A later adapter for the same question type wins.
     *
     * @param adapter $adapter adapter
     */
    public function add(adapter $adapter): void {
        $this->adapters[] = $adapter;
    }

    /**
     * All adapters.
     *
     * @return adapter[]
     */
    public function get_adapters(): array {
        return $this->adapters;
    }
}

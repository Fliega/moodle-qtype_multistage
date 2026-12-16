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
 * An expression could not be parsed or evaluated.
 *
 * The message is a language string key, so callers can show a translated error.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class expression_error extends \Exception {

    /** @var string string key */
    public string $key;

    /** @var string detail inserted in the string */
    public string $detail;

    /**
     * Constructor.
     *
     * @param string $key language string key
     * @param string $detail optional detail, such as the unexpected text
     */
    public function __construct(string $key, string $detail = '') {
        $this->key = $key;
        $this->detail = $detail;
        parent::__construct($key . ($detail !== '' ? ': ' . $detail : ''));
    }

    /**
     * Translated message.
     *
     * @return string
     */
    public function describe(): string {
        return get_string($this->key, 'qtype_multistage', s($this->detail));
    }
}

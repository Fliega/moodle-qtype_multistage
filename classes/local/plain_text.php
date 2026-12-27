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
 * Short texts of the author without markup.
 *
 * Both functions remove tags like PARAM_TEXT and format_string(), but keep the rest of a text such as "p<0.05".
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class plain_text {
    /** Stands for a "<" that does not start a tag. */
    private const LESS_THAN = "\x02";

    /**
     * Cleans a typed or imported text.
     *
     * @param string $text Text.
     * @return string
     */
    public static function clean(string $text): string {
        return self::restore(clean_param(self::protect($text), PARAM_TEXT));
    }

    /**
     * Filtered text that still has to be escaped.
     *
     * @param string $text Text.
     * @param array $options Options of format_string().
     * @return string
     */
    public static function format(string $text, array $options = []): string {
        return self::restore(format_string(self::protect($text), true, ['escape' => false] + $options));
    }

    /**
     * Hides every "<" that does not start a complete tag.
     *
     * @param string $text Text.
     * @return string
     */
    private static function protect(string $text): string {
        return preg_replace('~<(?![a-z/!][^<>]*>)~i', self::LESS_THAN, str_replace(self::LESS_THAN, '', $text));
    }

    /**
     * Brings the hidden characters back.
     *
     * @param string $text Text.
     * @return string
     */
    private static function restore(string $text): string {
        return str_replace(self::LESS_THAN, '<', $text);
    }
}

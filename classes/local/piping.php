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
 * Puts variable values into texts: {{s1.clean}} inserts a value, {{= lag_sec * 1200}} a calculated one.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class piping {

    /** @var string Pattern of a placeholder. */
    public const PATTERN = '~\{\{\s*(=)?\s*(.*?)\s*\}\}~s';

    /** @var string Pattern of a variable name a teacher may define. */
    public const NAMEPATTERN = '~^[a-z][a-z0-9_]{0,39}$~';

    /**
     * Replace placeholders.
     *
     * @param string $text the text
     * @param array $vars variables
     * @param bool $html escape values for HTML
     * @return string
     */
    public static function apply(string $text, array $vars, bool $html = true): string {
        if (strpos($text, '{{') === false) {
            return $text;
        }
        return preg_replace_callback(self::PATTERN, function(array $m) use ($vars, $html) {
            $source = $html ? html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8') : $m[2];
            try {
                $value = $m[1] === '=' ? expression::evaluate($source, $vars) : ($vars[trim($source)] ?? null);
            } catch (expression_error $e) {
                $value = null;
            }
            if ($value === null) {
                // Unknown variable: show a neutral placeholder rather than the raw syntax.
                $value = '…';
            }
            $value = self::format($value);
            return $html ? s($value) : $value;
        }, $text);
    }

    /**
     * Format a value for display.
     *
     * @param mixed $value value
     * @return string
     */
    public static function format($value): string {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_float($value) || is_int($value)) {
            if (floor((float)$value) == $value && abs((float)$value) < 1e15) {
                return (string)(int)$value;
            }
            return rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');
        }
        return (string)$value;
    }

    /**
     * Placeholders used in a text, for validation.
     *
     * @param string $text text
     * @return array list of [iscalculated, source]
     */
    public static function placeholders(string $text): array {
        preg_match_all(self::PATTERN, $text, $all, PREG_SET_ORDER);
        return array_map(fn($m) => [$m[1] === '=', $m[2]], $all);
    }
}

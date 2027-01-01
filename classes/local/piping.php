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
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class piping {
    /** @var string Pattern of a placeholder. */
    public const PATTERN = '~\{\{\s*(=)?\s*(.*?)\s*\}\}~s';

    /** @var string Pattern of the HTML before a value that starts an address, as in <a href=". */
    private const ADDRESS = '~<[^<>]*[\s:"\'](?:href|src|action|formaction|data)\s*=\s*["\']?\s*$~i';

    /** @var string[] Characters with a meaning for question types and Markdown, and the entities shown instead. */
    private const INERT = ['{' => '&#123;', '}' => '&#125;', '[' => '&#91;', ']' => '&#93;', '@' => '&#64;'];

    /** @var string Pattern of a variable name a teacher may define. */
    public const NAMEPATTERN = '~^[a-z][a-z0-9_]{0,39}$~';

    /**
     * Replace placeholders in a text of any format.
     *
     * The text of the author becomes HTML first. Otherwise Markdown in an answer of a student would become
     * part of the text, for example as a link.
     *
     * @param string $text the text
     * @param int $format format of the text
     * @param array $vars variables
     * @return array [text, format]; unchanged when there is nothing to replace
     */
    public static function apply_formatted(string $text, int $format, array $vars): array {
        if (strpos($text, '{{') === false) {
            return [$text, $format];
        }
        return [self::apply(self::to_html($text, $format), $vars), (int)FORMAT_HTML];
    }

    /**
     * Convert a text to HTML and keep everything in braces as it is.
     *
     * @param string $text the text
     * @param int $format format of the text
     * @return string
     */
    private static function to_html(string $text, int $format): string {
        if ($format === (int)FORMAT_HTML) {
            return $text;
        }
        // Expressions can contain characters that Markdown would take for formatting, such as * and _.
        $kept = [];
        $mark = 'qms' . random_string(10);
        $text = preg_replace_callback('~\{\{.*?\}\}|\{(?![#.:])[^{}]*\}~s', function (array $m) use (&$kept, $mark) {
            $kept[] = s($m[0]);
            return $mark . 'n' . (count($kept) - 1) . 'e';
        }, $text);
        $html = format_text($text, $format, ['noclean' => true, 'para' => false, 'filter' => false,
            'context' => \context_system::instance()]);
        return preg_replace_callback('~' . $mark . 'n(\d+)e~', fn(array $m) => $kept[(int)$m[1]], $html);
    }

    /**
     * Replace placeholders in HTML or, without escaping, in plain text.
     *
     * Values can be typed by students. In HTML they are shown exactly as typed: nothing in them is taken for
     * HTML or for a placeholder of the question type, and they cannot turn an address into a script.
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
        return preg_replace_callback(self::PATTERN, function (array $match) use ($vars, $html, $text) {
            [, $calculated, $source] = array_column($match, 0);
            $source = $html ? html_entity_decode(strip_tags($source), ENT_QUOTES | ENT_HTML5, 'UTF-8') : $source;
            try {
                $value = $calculated === '=' ? expression::evaluate($source, $vars) : ($vars[trim($source)] ?? null);
            } catch (expression_error $e) {
                $value = null;
            }
            if ($value === null) {
                // Unknown variable: show a neutral placeholder rather than the raw syntax.
                $value = '…';
            }
            $value = self::format($value);
            if (!$html) {
                return $value;
            }
            if (
                preg_match(self::ADDRESS, substr($text, 0, $match[0][1])) && preg_match('~^[^/?#]*:~', $value) &&
                    !preg_match('~^https?://~i', $value)
            ) {
                // Only web addresses may bring their own scheme.
                $value = '…';
            }
            return self::inert(htmlspecialchars($value, ENT_QUOTES | ENT_HTML401 | ENT_SUBSTITUTE));
        }, $text, -1, $count, PREG_OFFSET_CAPTURE);
    }

    /**
     * Write characters as entities that question types or Markdown would take for syntax.
     *
     * @param string $html escaped text
     * @return string
     */
    private static function inert(string $html): string {
        // The # of entities stays.
        return preg_replace('~(?<!&)#~', '&#35;', strtr($html, self::INERT));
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
            $size = abs((float)$value);
            if ($size < 1e-6 || $size >= 1e21) {
                // For example 1.5e-7, which can be typed into a question like this.
                return preg_replace('~\.?0*e\+?~', 'e', sprintf('%.5e', $value));
            }
            if ($size < 1e-3) {
                return rtrim(sprintf('%.11F', $value), '0');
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

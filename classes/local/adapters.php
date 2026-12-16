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

use qtype_multistage\local\adapter\adapter as adapter_interface;

defined('MOODLE_INTERNAL') || die();

// The question engine is not autoloaded: web service and cron requests do not load it on their own.
global $CFG;
require_once($CFG->libdir . '/questionlib.php');

/**
 * Finds the adapter for a question type.
 *
 * Every question type works as a stage: types without an adapter of their own get the generic
 * one, which puts variables into the question text and feedback. Adapters only add error
 * carried forward and better raw values.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class adapters {

    /** @var adapter_interface[]|null qtype => adapter, filled on first use */
    private static ?array $map = null;

    /**
     * All adapters by question type.
     *
     * @return adapter_interface[]
     */
    private static function map(): array {
        if (self::$map !== null) {
            return self::$map;
        }
        $all = [
            new \qtype_multistage\local\adapter\numerical(),
            new \qtype_multistage\local\adapter\shortanswer(),
            new \qtype_multistage\local\adapter\calculated(),
            new \qtype_multistage\local\adapter\multichoice(),
            new \qtype_multistage\local\adapter\stack(),
        ];
        try {
            $hook = new \qtype_multistage\hook\collect_adapters($all);
            \core\di::get(\core\hook\manager::class)->dispatch($hook);
            $all = $hook->get_adapters();
        } catch (\Throwable $e) {
            // A broken adapter of another plugin must not stop quizzes: keep the built-in ones and say which.
            debugging('qtype_multistage: an adapter added through the collect_adapters hook failed and was ignored: ' .
                $e->getMessage(), DEBUG_DEVELOPER);
        }
        self::$map = [];
        foreach ($all as $item) {
            if (!$item instanceof adapter_interface) {
                debugging('qtype_multistage: ignored adapter ' . get_debug_type($item) . ', it does not implement ' .
                    adapter_interface::class . '.', DEBUG_DEVELOPER);
                continue;
            }
            foreach ($item->qtypes() as $name) {
                self::$map[$name] = $item;
            }
        }
        return self::$map;
    }

    /**
     * Adapter for a question type; the generic adapter when the type has none.
     *
     * @param string $qtype question type name
     * @return adapter_interface
     */
    public static function for_qtype(string $qtype): adapter_interface {
        return self::map()[$qtype] ?? new \qtype_multistage\local\adapter\generic();
    }

    /**
     * Question types whose correct answer can follow earlier stages (error carried forward).
     *
     * @return string[]
     */
    public static function ecf_qtypes(): array {
        return array_keys(array_filter(self::map(), fn(adapter_interface $a) => $a->supports_ecf()));
    }

    /**
     * Forget the adapters, for tests.
     */
    public static function reset(): void {
        self::$map = null;
    }
}

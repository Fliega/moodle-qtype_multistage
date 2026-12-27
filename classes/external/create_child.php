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

namespace qtype_multistage\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use qtype_multistage\local\children;

defined('MOODLE_INTERNAL') || die();

// The question engine is not autoloaded: web service and cron requests do not load it on their own.
global $CFG;
require_once($CFG->libdir . '/questionlib.php');

/**
 * Create a stage question from a blueprint (presets and pasted JSON blueprints).
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_child extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Context of the multistage question'),
            'blueprint' => new external_value(PARAM_RAW, 'JSON blueprint of the question'),
        ]);
    }

    /**
     * Create.
     *
     * @param int $contextid context
     * @param string $blueprint JSON
     * @return array
     */
    public static function execute(int $contextid, string $blueprint): array {
        $params = self::validate_parameters(self::execute_parameters(), compact('contextid', 'blueprint'));
        $context = \context::instance_by_id($params['contextid']);
        self::validate_context($context);
        require_capability('moodle/question:add', $context);
        $data = json_decode($params['blueprint'], false);
        if (!is_object($data)) {
            throw new \invalid_parameter_exception('The blueprint is not valid JSON');
        }
        $id = children::create_from_blueprint($context->id, $data);
        $info = children::describe([$id])[$id];
        return ['id' => $id, 'name' => $info['name'], 'qtype' => $info['qtype'], 'qtypename' => $info['qtypename']];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'New question id'),
            'name' => new external_value(PARAM_RAW, 'Name as plain text'),
            'qtype' => new external_value(PARAM_PLUGIN, 'Question type'),
            'qtypename' => new external_value(PARAM_TEXT, 'Question type name'),
        ]);
    }
}

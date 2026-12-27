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
use qtype_multistage\local\access;
use qtype_multistage\local\engine;
use qtype_multistage\local\state;

defined('MOODLE_INTERNAL') || die();

// The question engine is not autoloaded: web service and cron requests do not load it on their own.
global $CFG;
require_once($CFG->libdir . '/questionlib.php');

/**
 * Save, lock or reopen a stage during an attempt.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class advance_stage extends external_api {
    /** @var string[] Accepted actions. */
    public const ACTIONS = ['sync', 'draft', 'commit', 'reopen'];

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'qubaid' => new external_value(PARAM_INT, 'Usage of the quiz attempt or preview'),
            'slot' => new external_value(PARAM_INT, 'Slot of the multistage question'),
            'action' => new external_value(PARAM_ALPHA, 'sync, draft, commit or reopen'),
            'stagekey' => new external_value(PARAM_ALPHANUMEXT, 'Stage to reopen', VALUE_DEFAULT, ''),
            'formdata' => new external_value(PARAM_RAW, 'URL-encoded fields of the active stage', VALUE_DEFAULT, ''),
            'rev' => new external_value(PARAM_INT, 'Revision of the state the page shows, 0 to skip the check', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Do it.
     *
     * @param int $qubaid usage id
     * @param int $slot slot
     * @param string $action action
     * @param string $stagekey stage key for reopen
     * @param string $formdata form fields
     * @param int $rev revision of the state the page shows
     * @return array
     */
    public static function execute(
        int $qubaid,
        int $slot,
        string $action,
        string $stagekey = '',
        string $formdata = '',
        int $rev = 0
    ): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), compact(
            'qubaid',
            'slot',
            'action',
            'stagekey',
            'formdata',
            'rev'
        ));
        if (!in_array($params['action'], self::ACTIONS, true)) {
            throw new \invalid_parameter_exception('Unknown action');
        }
        $access = access::for_answering($params['qubaid'], $params['slot']);
        self::validate_context($access->context);

        $qa = $access->quba->get_question_attempt($params['slot']);
        if (!$qa->get_state()->is_active()) {
            throw new \moodle_exception('errnotactive', 'qtype_multistage');
        }
        $engine = engine::for_attempt($qa);
        if ($params['action'] !== 'sync' && $params['rev'] && $params['rev'] !== $engine->state->rev) {
            // A second window, or a request sent again after its answer was lost: it must not lock the next, unread stage.
            throw new \moodle_exception('erroutofdate', 'qtype_multistage');
        }
        $post = [];
        if ($params['formdata'] !== '') {
            parse_str($params['formdata'], $post);
        }
        $before = $engine->state->active->key ?? null;
        $outcome = $params['action'];
        $saved = false;

        $transaction = $DB->start_delegated_transaction();
        switch ($params['action']) {
            case 'sync':
                $engine->ensure();
                break;
            case 'draft':
                $saved = $engine->save_draft($post);
                break;
            case 'commit':
                $outcome = $engine->commit($post);
                break;
            case 'reopen':
                $engine->reopen($params['stagekey']);
                break;
        }
        if ($engine->changed) {
            $step = [state::VAR => $engine->state->encode()];
            $certainty = $qa->get_last_behaviour_var('certainty');
            if ($certainty !== null) {
                // Certainty-based marking takes the certainty of the last step.
                $step['-certainty'] = $certainty;
            }
            $access->quba->process_action($params['slot'], $step);
            \question_engine::save_questions_usage_by_activity($access->quba);
            if ($access->quizattempt) {
                $DB->set_field('quiz_attempts', 'timemodified', time(), ['id' => $access->quizattempt->id]);
            }
            $engine->changed = false;
        }
        $transaction->allow_commit();

        $eventdata = ['context' => $access->context, 'objectid' => (int)$qa->get_database_id(),
            'other' => ['qubaid' => $params['qubaid'], 'slot' => $params['slot'], 'questionid' => (int)$qa->get_question_id()]];
        if ($params['action'] === 'commit') {
            $last = end($engine->state->history);
            $eventdata['other'] += ['stagekey' => $outcome === 'retry' ? $before : ($last->key ?? $before),
                'outcome' => $outcome];
            \qtype_multistage\event\stage_committed::create($eventdata)->trigger();
        } else if ($params['action'] === 'reopen') {
            $eventdata['other'] += ['stagekey' => $params['stagekey']];
            \qtype_multistage\event\stage_reopened::create($eventdata)->trigger();
        }

        $message = '';
        if ($params['action'] === 'commit') {
            $message = get_string('outcome_' . $outcome, 'qtype_multistage');
        } else if ($params['action'] === 'reopen') {
            $message = get_string('outcome_reopen', 'qtype_multistage');
        } else if ($saved) {
            $message = get_string('outcome_draft', 'qtype_multistage');
        }
        // No HTML is returned: the page reloads after a change, so every question's JavaScript starts once on a
        // fresh page, as in core. Replacing questions in place can make question type scripts run twice.
        return [
            'sequencecheck' => (int)$qa->get_sequence_check_count(),
            'outcome' => $outcome,
            'message' => $message,
            'terminal' => $engine->state->is_terminal(),
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'sequencecheck' => new external_value(PARAM_INT, 'New sequence check value of the parent question'),
            'outcome' => new external_value(PARAM_ALPHA, 'sync, draft, retry, next, end or reopen'),
            'message' => new external_value(PARAM_TEXT, 'Message to announce'),
            'terminal' => new external_value(PARAM_BOOL, 'The question has ended'),
        ]);
    }
}

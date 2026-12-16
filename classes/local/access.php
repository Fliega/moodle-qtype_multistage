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

use question_display_options;
use question_engine;

defined('MOODLE_INTERNAL') || die();

// The question engine is not autoloaded: web service and cron requests do not load it on their own.
global $CFG;
require_once($CFG->libdir . '/questionlib.php');

/**
 * Checks that the current user may work on a multistage question in a usage, and how to show it.
 *
 * Question usages carry no owner, so the activity that owns the usage decides. Quiz attempts
 * and question bank previews are supported; other activities are refused.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class access {

    /**
     * Constructor.
     *
     * @param \question_usage_by_activity $quba the parent usage
     * @param \context $context context of the activity
     * @param question_display_options $options how to show the question during the attempt
     * @param \stdClass|null $quizattempt quiz attempt record, when the usage belongs to a quiz
     */
    public function __construct(
        /** @var \question_usage_by_activity parent usage */
        public readonly \question_usage_by_activity $quba,
        /** @var \context activity context */
        public readonly \context $context,
        /** @var question_display_options display options */
        public readonly question_display_options $options,
        /** @var \stdClass|null quiz attempt */
        public readonly ?\stdClass $quizattempt = null,
    ) {
    }

    /**
     * Check access to a usage for answering.
     *
     * @param int $qubaid usage id
     * @param int $slot slot of the multistage question
     * @return self
     */
    public static function for_answering(int $qubaid, int $slot): self {
        global $CFG, $DB, $USER;
        $component = $DB->get_field('question_usages', 'component', ['id' => $qubaid]);
        if ($component === 'mod_quiz') {
            require_once($CFG->dirroot . '/mod/quiz/locallib.php');
            $attemptobj = \mod_quiz\quiz_attempt::create_from_usage_id($qubaid);
            require_login($attemptobj->get_course(), false, $attemptobj->get_cm());
            if (!$attemptobj->is_own_attempt()) {
                throw new \moodle_exception('notyourattempt', 'quiz');
            }
            if ($attemptobj->get_state() !== \mod_quiz\quiz_attempt::IN_PROGRESS) {
                throw new \moodle_exception('attemptalreadyclosed', 'quiz');
            }
            $due = $attemptobj->get_due_date();
            if ($due && time() > $due) {
                throw new \moodle_exception('errtimeup', 'qtype_multistage');
            }
            $quba = question_engine::load_questions_usage_by_activity($qubaid);
            $access = new self($quba, $attemptobj->get_quizobj()->get_context(),
                $attemptobj->get_display_options(false), $attemptobj->get_attempt());
        } else if ($component === 'core_question_preview') {
            $quba = question_engine::load_questions_usage_by_activity($qubaid);
            $context = $quba->get_owning_context();
            if ($context->contextlevel != CONTEXT_USER || (int)$context->instanceid !== (int)$USER->id) {
                throw new \moodle_exception('notyourpreview', 'question');
            }
            require_login();
            $options = new question_display_options();
            $options->marks = question_display_options::MARK_AND_MAX;
            $options->context = $context;
            $access = new self($quba, $context, $options);
        } else {
            throw new \moodle_exception('errunsupportedusage', 'qtype_multistage');
        }
        if (!in_array($slot, $access->quba->get_slots())) {
            throw new \moodle_exception('errnotmultistage', 'qtype_multistage');
        }
        $question = $access->quba->get_question_attempt($slot)->get_question(false);
        if (!($question instanceof \qtype_multistage_question)) {
            throw new \moodle_exception('errnotmultistage', 'qtype_multistage');
        }
        return $access;
    }

    /**
     * Can the current user see the stage files of a shadow usage?
     *
     * The owning multistage attempt decides: the student during the attempt, and anyone who may
     * review it afterwards.
     *
     * @param int $shadowid shadow usage id
     * @return array [parent usage, parent slot, display options] or null when not allowed
     */
    public static function for_files(int $shadowid): ?array {
        global $CFG, $DB, $USER;
        $owner = $DB->get_record_sql("SELECT qa.questionusageid, qa.slot, qu.component
                                        FROM {qtype_multistage_shadows} s
                                        JOIN {question_attempts} qa ON qa.id = s.questionattemptid
                                        JOIN {question_usages} qu ON qu.id = qa.questionusageid
                                       WHERE s.questionusageid = ?", [$shadowid]);
        if (!$owner) {
            return null;
        }
        if ($owner->component === 'mod_quiz') {
            require_once($CFG->dirroot . '/mod/quiz/locallib.php');
            $attemptobj = \mod_quiz\quiz_attempt::create_from_usage_id((int)$owner->questionusageid);
            require_login($attemptobj->get_course(), false, $attemptobj->get_cm());
            if ($attemptobj->is_own_attempt() && !$attemptobj->is_finished()) {
                return [$owner->questionusageid, $owner->slot, $attemptobj->get_display_options(false)];
            }
            if ($attemptobj->is_own_attempt() || $attemptobj->has_capability('mod/quiz:viewreports')) {
                return [$owner->questionusageid, $owner->slot, $attemptobj->get_display_options(true)];
            }
            return null;
        }
        if ($owner->component === 'core_question_preview') {
            $context = $DB->get_field('question_usages', 'contextid', ['id' => $owner->questionusageid]);
            $context = \context::instance_by_id($context, IGNORE_MISSING);
            if ($context && $context->contextlevel == CONTEXT_USER && (int)$context->instanceid === (int)$USER->id) {
                $options = new question_display_options();
                return [$owner->questionusageid, $owner->slot, $options];
            }
        }
        return null;
    }
}

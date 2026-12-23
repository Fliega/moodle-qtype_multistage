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

namespace qtype_multistage\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use qtype_multistage\local\access;
use qtype_multistage\local\engine;

defined('MOODLE_INTERNAL') || die();

// The question engine is not autoloaded: web service and cron requests do not load it on their own.
global $CFG;
require_once($CFG->libdir . '/questionlib.php');

/**
 * Privacy provider: answers to the stages and the default settings of a teacher.
 *
 * Stage answers are stored as question attempts in hidden usages owned by this plugin.
 * They are exported and deleted here; the parent attempt is handled by the activity (quiz).
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {
    /** @var string[] User preferences for defaults of new questions. */
    public const PREFERENCES = ['navmode', 'feedbackmode', 'grademethod', 'ecfmode', 'showtimeline', 'defaultmark',
        'penalty'];

    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_subsystem_link('core_question', [], 'privacy:metadata:core_question');
        $collection->add_database_table('qtype_multistage_shadows', [
            'questionusageid' => 'privacy:metadata:shadows:questionusageid',
            'questionattemptid' => 'privacy:metadata:shadows:questionattemptid',
            'timecreated' => 'privacy:metadata:shadows:timecreated',
        ], 'privacy:metadata:shadows');
        foreach (self::PREFERENCES as $name) {
            $collection->add_user_preference('qtype_multistage_' . $name, 'privacy:preference:' . $name);
        }
        return $collection;
    }

    /**
     * SQL selecting shadow usages with steps of a user.
     *
     * @return string
     */
    private static function user_usages_sql(): string {
        return "SELECT DISTINCT qu.id
                  FROM {question_usages} qu
                  JOIN {question_attempts} qa ON qa.questionusageid = qu.id
                  JOIN {question_attempt_steps} qas ON qas.questionattemptid = qa.id
                 WHERE qu.component = :component AND qas.userid = :userid";
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $contextlist->add_from_sql(
            "SELECT qu.contextid
                                      FROM {question_usages} qu
                                     WHERE qu.id IN (" . self::user_usages_sql() . ")",
            ['component' => engine::COMPONENT, 'userid' => $userid]
        );
        return $contextlist;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist) {
        $userlist->add_from_sql(
            'userid',
            "SELECT qas.userid
                                             FROM {question_usages} qu
                                             JOIN {question_attempts} qa ON qa.questionusageid = qu.id
                                             JOIN {question_attempt_steps} qas ON qas.questionattemptid = qa.id
                                            WHERE qu.component = :component AND qu.contextid = :contextid",
            ['component' => engine::COMPONENT, 'contextid' => $userlist->get_context()->id]
        );
    }

    /**
     * Shadow usages of a user in a context.
     *
     * @param int $userid user
     * @param int $contextid context
     * @return int[]
     */
    private static function usages(int $userid, int $contextid): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_sql(
            "SELECT id FROM {question_usages}
                                                           WHERE contextid = :contextid
                                                             AND id IN (" . self::user_usages_sql() . ")",
            ['component' => engine::COMPONENT, 'userid' => $userid, 'contextid' => $contextid]
        ));
    }

    /**
     * What the export may show of a stage usage: what the user can also see in the activity.
     *
     * @param int $usageid stage usage
     * @return \question_display_options
     */
    private static function export_options(int $usageid): \question_display_options {
        global $CFG, $DB;
        $options = new \question_display_options();
        $owner = access::owner($usageid);
        if ($owner && $owner->component === 'core_question_preview') {
            return $options;
        }
        if (
            $owner && $owner->component === 'mod_quiz' &&
                $DB->record_exists('quiz_attempts', ['uniqueid' => $owner->questionusageid])
        ) {
            require_once($CFG->dirroot . '/mod/quiz/locallib.php');
            $attemptobj = \mod_quiz\quiz_attempt::create_from_usage_id((int)$owner->questionusageid);
            $qa = \question_engine::load_questions_usage_by_activity((int)$owner->questionusageid)
                ->get_question_attempt((int)$owner->slot);
            return access::stage_options($qa, quiz_get_review_options(
                $attemptobj->get_quiz(),
                $attemptobj->get_attempt(),
                $attemptobj->get_quizobj()->get_context()
            ), true);
        }
        // Nobody can say what may be shown: the answers only.
        $options->hide_all_feedback();
        $options->marks = \question_display_options::HIDDEN;
        return $options;
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist) {
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            foreach (self::usages($userid, (int)$context->id) as $usageid) {
                $path = [get_string('pluginname', 'qtype_multistage'), get_string(
                    'privacy:stageanswers',
                    'qtype_multistage',
                    $usageid
                )];
                $options = self::export_options($usageid);
                $options->context = $context;
                \core_question\privacy\provider::export_question_usage($userid, $context, $path, $usageid, $options, true);
            }
        }
    }

    #[\Override]
    public static function export_user_preferences(int $userid) {
        foreach (self::PREFERENCES as $name) {
            $value = get_user_preferences('qtype_multistage_' . $name, null, $userid);
            if ($value !== null) {
                writer::export_user_preference(
                    'qtype_multistage',
                    'qtype_multistage_' . $name,
                    transform::to_string($value),
                    get_string('privacy:preference:' . $name, 'qtype_multistage')
                );
            }
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        engine::delete_shadows($DB->get_fieldset_select(
            'question_usages',
            'id',
            'contextid = ? AND component = ?',
            [$context->id, engine::COMPONENT]
        ));
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            engine::delete_shadows(self::usages($userid, (int)$context->id));
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist) {
        foreach ($userlist->get_userids() as $userid) {
            engine::delete_shadows(self::usages((int)$userid, (int)$userlist->get_context()->id));
        }
    }
}

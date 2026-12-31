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

/**
 * Multistage question renderer.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use qtype_multistage\local\access;
use qtype_multistage\local\engine;
use qtype_multistage\local\grader;
use qtype_multistage\local\piping;
use qtype_multistage\local\plain_text;

/**
 * Shows the timeline, the locked stages and the active stage of a multistage question.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_multistage_renderer extends qtype_renderer {
    #[\Override]
    public function formulation_and_controls(question_attempt $qa, question_display_options $options) {
        $question = $qa->get_question();
        $html = html_writer::div($question->format_questiontext($qa), 'qtext');
        if (!$question->graph->stages) {
            return $html . $this->notification(get_string('nostages', 'qtype_multistage'), 'warning', false);
        }
        try {
            $html .= $this->stages($qa, $options);
        } catch (moodle_exception $e) {
            // A stage that cannot be shown (missing question or question type) explains itself instead of breaking the page.
            $html .= $this->notification($e->getMessage(), 'error', false);
        }
        return $html;
    }

    /**
     * Can the student work on the question now?
     *
     * @param question_attempt $qa attempt
     * @param question_display_options $options options
     * @return bool
     */
    public static function is_editable(question_attempt $qa, question_display_options $options): bool {
        return !$options->readonly && $qa->get_state()->is_active();
    }

    /**
     * What stands in place of the score of a stage that is marked by a person. The mark belongs to the whole question,
     * so the stage itself never gets one.
     *
     * @param question_attempt $qa parent attempt
     * @return string
     */
    private function ungraded(question_attempt $qa): string {
        return $qa->get_state()->is_commented() && $qa->get_fraction() !== null
            ? get_string('stagemarkedwhole', 'qtype_multistage') : get_string('requiresgrading', 'question');
    }

    /**
     * The stage area, also returned by the web service after each action.
     *
     * @param question_attempt $qa parent attempt
     * @param question_display_options $options options
     * @param engine|null $engine engine already used in this request
     * @return string HTML
     */
    public function stages(question_attempt $qa, question_display_options $options, ?engine $engine = null): string {
        /** @var qtype_multistage_question $question */
        $question = $qa->get_question();
        $engine = $engine ?? engine::for_attempt($qa);
        $editable = self::is_editable($qa, $options);
        $shadow = $editable ? $engine->ensure() : $engine->load($engine->state->shadow);
        $state = $engine->state;
        $grader = new grader($question->graph, $question->options);
        $maxmark = (float)$qa->get_max_mark();
        $reviewing = !$qa->get_state()->is_active();
        $showscores = $reviewing ? $options->marks >= question_display_options::MARK_AND_MAX
            : $question->options->feedbackmode === 'immediate';
        $canreopen = $editable && $question->options->navmode !== 'strict';

        $context = [
            'uniqid' => $qa->get_outer_question_div_unique_id() . '-ms',
            'qubaid' => (int)$qa->get_usage_id(),
            'slot' => (int)$qa->get_slot(),
            'editable' => $editable,
            'showtimeline' => (bool)$question->options->showtimeline,
            'timeline' => [],
            'stages' => [],
            'terminal' => $state->is_terminal(),
        ];

        $number = 0;
        foreach ($state->history as $entry) {
            $number++;
            $stage = $question->graph->stage($entry->key);
            $quba = $engine->load((int)$entry->shadow);
            $stagemax = $question->stage_max_mark($state, $maxmark, $entry->key, (float)$entry->weight);
            $fraction = $grader->stage_fraction($entry);
            $item = [
                'number' => $number,
                'key' => $entry->key,
                'title' => $this->title($entry->title),
                'locked' => true,
                'intro' => $stage ? $this->intro($stage, $entry->vars, $qa) : '',
                'content' => $this->child($quba, (int)$entry->slot, $options, true, $qa),
                'summary' => $quba && in_array((int)$entry->slot, $quba->get_slots()) ? '' : $entry->clean,
                'showscore' => $showscores,
                'score' => $fraction === null ? $this->ungraded($qa)
                    : format_float($stagemax * $fraction, 2) . ' / ' . format_float($stagemax, 2),
                'needsgrading' => $fraction === null,
                'tries' => (int)$entry->tries,
                'canreopen' => $canreopen,
                'reopenlabel' => get_string('reopenstage', 'qtype_multistage', $this->title($entry->title)),
            ];
            $context['stages'][] = $item;
            $context['timeline'][] = ['number' => $number, 'title' => $item['title'], 'done' => true,
                'statuslabel' => get_string('stagelocked', 'qtype_multistage')];
        }

        if ($state->active) {
            $number++;
            $stage = $question->graph->stage($state->active->key);
            $stagemax = $question->stage_max_mark($state, $maxmark, $state->active->key, $stage ? $stage->weight : 1);
            $maxretries = $stage ? (int)$stage->maxretries : 0;
            $item = [
                'number' => $number,
                'key' => $state->active->key,
                'title' => $stage ? $this->title($stage->title) : $state->active->key,
                'active' => true,
                'intro' => $stage ? $this->intro($stage, $state->active->vars, $qa) : '',
                'content' => $this->child($shadow, (int)$state->active->slot, $options, !$editable, $qa),
                'previous' => !empty($state->active->prevslot) && !$reviewing
                    ? $this->previous_try($shadow, (int)$state->active->prevslot, $options) : '',
                'worth' => get_string('stageworth', 'qtype_multistage', format_float($stagemax, 2)),
                'retryinfo' => $state->active->tries > 0
                    ? get_string('triesleft', 'qtype_multistage', $maxretries - (int)$state->active->tries) : '',
                'editable' => $editable,
                'commitlabel' => get_string('lockandcontinue', 'qtype_multistage'),
                'draftlabel' => get_string('savedraft', 'qtype_multistage'),
            ];
            $context['stages'][] = $item;
            $context['timeline'][] = ['number' => $number, 'title' => $item['title'], 'current' => true,
                'statuslabel' => get_string('stageactive', 'qtype_multistage')];
            $remaining = $question->graph->max_remaining_steps($state->active->key);
            if ($remaining > 0) {
                $context['timeline'][] = ['number' => $number + 1, 'upcoming' => true,
                    'title' => get_string('morestages', 'qtype_multistage', $remaining),
                    'statuslabel' => get_string('stagelockedfuture', 'qtype_multistage')];
            }
        }

        $html = $this->render_from_template('qtype_multistage/attempt', $context);
        if ($editable) {
            $this->page->requires->js_call_amd('qtype_multistage/runtime', 'init', [[
                'id' => $context['uniqid'],
                'qubaid' => $context['qubaid'],
                'slot' => $context['slot'],
                'needsync' => $engine->changed,
                'rev' => $state->rev,
            ]]);
        }
        return $html;
    }

    /**
     * Title of a stage as plain text, which the template escapes.
     *
     * @param string $title title
     * @return string
     */
    private function title(string $title): string {
        return plain_text::format($title);
    }

    /**
     * Narrative above a stage, with variables.
     *
     * @param stdClass $stage stage
     * @param array $vars variables when the stage started
     * @param question_attempt $qa parent attempt
     * @return string HTML
     */
    private function intro(stdClass $stage, array $vars, question_attempt $qa): string {
        if (trim($stage->intro) === '') {
            return '';
        }
        // Values are inserted after Markdown has run, and format_text cleans the result.
        [$text, $format] = piping::apply_formatted($stage->intro, (int)($stage->introformat ?: FORMAT_MARKDOWN), $vars);
        return format_text(
            $text,
            $format,
            ['context' => context::instance_by_id($qa->get_question()->contextid, IGNORE_MISSING) ?: null]
        );
    }

    /**
     * The previous try of a stage: answer, result and feedback, without rendering the question a second time.
     *
     * The same question is active below it, and a second full copy on the page could clash with question type
     * scripts that keep their state per question.
     *
     * @param question_usage_by_activity|null $quba shadow usage
     * @param int $slot slot of the previous try
     * @param question_display_options $parent options of the parent question
     * @return string HTML
     */
    private function previous_try(?question_usage_by_activity $quba, int $slot, question_display_options $parent): string {
        if (!$quba || !in_array($slot, $quba->get_slots())) {
            return '';
        }
        $qa = $quba->get_question_attempt($slot);
        $options = clone $parent;
        $options->readonly = true;
        $options->correctness = question_display_options::VISIBLE;
        $options->feedback = question_display_options::VISIBLE;
        $options->rightanswer = question_display_options::HIDDEN;
        $options->generalfeedback = question_display_options::HIDDEN;
        $html = html_writer::tag('p', html_writer::tag('strong', get_string('yourresponse', 'qtype_multistage')) . ' ' .
            s((string)$qa->get_response_summary()), ['class' => 'mb-1']);
        $html .= html_writer::tag('p', $qa->get_state()->default_string(true), ['class' => 'mb-1 fw-bold']);
        try {
            $html .= $qa->get_question()->get_renderer($this->page)->feedback($qa, $options);
        } catch (\Throwable $e) {
            // Feedback is a courtesy here; the answer and result above are enough.
            debugging('Multistage: feedback of the previous try could not be shown: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        return html_writer::div($html, 'qms-previous-body');
    }

    /**
     * Render a stage question.
     *
     * @param question_usage_by_activity|null $quba shadow usage
     * @param int $slot slot
     * @param question_display_options $parent options of the parent question
     * @param bool $locked show read-only
     * @param question_attempt $qa parent attempt
     * @return string HTML
     */
    private function child(
        ?question_usage_by_activity $quba,
        int $slot,
        question_display_options $parent,
        bool $locked,
        question_attempt $qa
    ): string {
        if (!$quba || !in_array($slot, $quba->get_slots())) {
            return '';
        }
        $options = access::stage_options($qa, $parent, $locked);
        $options->flags = question_display_options::HIDDEN;
        $options->history = question_display_options::HIDDEN;
        $options->manualcomment = question_display_options::HIDDEN;
        $options->editquestionparams = [];
        $options->readonly = $parent->readonly || $locked;
        return $quba->render_question($slot, $options);
    }
}

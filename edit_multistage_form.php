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
 * Editing form for multistage questions.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use qtype_multistage\local\children;
use qtype_multistage\local\graph;

/**
 * Editing form: question settings plus the stage builder.
 *
 * The builder (amd/src/builder.js) edits one JSON field, "definition". Without JavaScript the
 * JSON can be edited directly; the server validates it the same way in both cases.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_multistage_edit_form extends question_edit_form {
    #[\Override]
    public function qtype() {
        return 'multistage';
    }

    #[\Override]
    protected function definition_inner($mform) {
        global $PAGE, $OUTPUT;
        $qtype = 'qtype_multistage';

        $mform->addElement('header', 'stagesheader', get_string('stages', $qtype));
        $mform->setExpanded('stagesheader');
        // Settings go in a data attribute: js_call_amd() arguments must stay short.
        $mform->addElement('static', 'builderhost', '', $OUTPUT->render_from_template('qtype_multistage/builder', [
            'uniqid' => 'qms-builder-' . uniqid(),
            'config' => json_encode($this->builder_config(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]));
        $mform->addElement(
            'textarea',
            'definition',
            get_string('definitionjson', $qtype),
            ['rows' => 12, 'class' => 'qms-definition font-monospace', 'data-qms-definition' => 1]
        );
        $mform->setType('definition', PARAM_RAW);
        $mform->addHelpButton('definition', 'definitionjson', $qtype);

        $mform->addElement('header', 'navigationheader', get_string('navigationheader', $qtype));
        $mform->addElement('select', 'navmode', get_string('navmode', $qtype), [
            'strict' => get_string('navmode_strict', $qtype),
            'backtrack' => get_string('navmode_backtrack', $qtype),
            'free' => get_string('navmode_free', $qtype),
        ]);
        $mform->addHelpButton('navmode', 'navmode', $qtype);
        $mform->setDefault('navmode', $this->get_default_value('navmode', get_config($qtype, 'navmode') ?: 'strict'));
        $mform->addElement('select', 'backtrackpenalty', get_string('backtrackpenalty', $qtype), $this->penalties());
        $mform->addHelpButton('backtrackpenalty', 'backtrackpenalty', $qtype);
        $mform->setDefault('backtrackpenalty', '0.1');
        $mform->hideIf('backtrackpenalty', 'navmode', 'neq', 'backtrack');

        $mform->addElement('select', 'feedbackmode', get_string('feedbackmode', $qtype), [
            'immediate' => get_string('feedbackmode_immediate', $qtype),
            'silent' => get_string('feedbackmode_silent', $qtype),
        ]);
        $mform->addHelpButton('feedbackmode', 'feedbackmode', $qtype);
        $mform->setDefault(
            'feedbackmode',
            $this->get_default_value('feedbackmode', get_config($qtype, 'feedbackmode') ?: 'immediate')
        );
        $mform->addElement('select', 'retrypenalty', get_string('retrypenalty', $qtype), $this->penalties());
        $mform->addHelpButton('retrypenalty', 'retrypenalty', $qtype);
        $mform->setDefault('retrypenalty', '0.1');
        $mform->hideIf('retrypenalty', 'feedbackmode', 'neq', 'immediate');
        $mform->addElement('selectyesno', 'showtimeline', get_string('showtimeline', $qtype));
        $mform->addHelpButton('showtimeline', 'showtimeline', $qtype);
        $mform->setDefault('showtimeline', $this->get_default_value('showtimeline', 1));

        $mform->addElement('header', 'gradingheader', get_string('gradingheader', $qtype));
        $mform->addElement('select', 'grademethod', get_string('grademethod', $qtype), [
            'weighted' => get_string('grademethod_weighted', $qtype),
            'terminal' => get_string('grademethod_terminal', $qtype),
            'pathbonus' => get_string('grademethod_pathbonus', $qtype),
        ]);
        $mform->addHelpButton('grademethod', 'grademethod', $qtype);
        $mform->setDefault(
            'grademethod',
            $this->get_default_value('grademethod', get_config($qtype, 'grademethod') ?: 'weighted')
        );
        $mform->addElement('text', 'pathmultiplier', get_string('pathmultiplier', $qtype), ['size' => 5]);
        $mform->setType('pathmultiplier', PARAM_FLOAT);
        $mform->setDefault('pathmultiplier', 1.1);
        $mform->addHelpButton('pathmultiplier', 'pathmultiplier', $qtype);
        $mform->hideIf('pathmultiplier', 'grademethod', 'neq', 'pathbonus');
        $mform->addElement('select', 'ecfmode', get_string('ecfmode', $qtype), [
            'dynamic' => get_string('ecfmode_dynamic', $qtype),
            'strict' => get_string('ecfmode_strict', $qtype),
        ]);
        $mform->addHelpButton('ecfmode', 'ecfmode', $qtype);
        $mform->setDefault('ecfmode', $this->get_default_value('ecfmode', get_config($qtype, 'ecfmode') ?: 'dynamic'));

        $PAGE->requires->js_call_amd('qtype_multistage/builder', 'init');
    }

    /**
     * Penalty choices from 0 to 100 %.
     *
     * @return array
     */
    private function penalties(): array {
        $out = [];
        foreach ([0, 0.05, 0.1, 0.15, 0.2, 0.25, 0.3333333, 0.5, 1] as $value) {
            $out[(string)$value] = format_float($value * 100, $value == 0.3333333 ? 1 : 0) . ' %';
        }
        return $out;
    }

    /**
     * Settings the builder needs.
     *
     * @return array
     */
    private function builder_config(): array {
        $context = $this->context;
        $cmid = $context->contextlevel == CONTEXT_MODULE ? (int)$context->instanceid : 0;
        $category = $cmid ? children::category($context->id) : null;
        return [
            'contextid' => (int)$context->id,
            'cmid' => $cmid,
            'childcategory' => $category ? (int)$category->id : 0,
            'qtypes' => children::available_qtypes(),
            'returnurl' => children::return_url(),
            'ecfqtypes' => \qtype_multistage\local\adapters::ecf_qtypes(),
            'maxstages' => graph::MAXSTAGES,
        ];
    }

    #[\Override]
    protected function data_preprocessing($question) {
        $question = parent::data_preprocessing($question);
        if (!empty($question->options)) {
            foreach (qtype_multistage::OPTIONFIELDS as $field) {
                if (isset($question->options->$field)) {
                    $question->$field = $question->options->$field;
                }
            }
            $graph = graph::from_records($question->options->stages ?? []);
            $ids = array_map(fn($stage) => $stage->childquestionid, $graph->stages);
            $question->definition = $graph->to_json(children::describe($ids));
        } else {
            $question->definition = json_encode(['stages' => []]);
        }
        return $question;
    }

    #[\Override]
    public function validation($fromform, $files) {
        $errors = parent::validation($fromform, $files);
        $graph = graph::from_json((string)($fromform['definition'] ?? ''));
        $messages = [];
        $name = function (string $key) use ($graph): array {
            $stage = $graph->stages[$key] ?? null;
            $title = $stage && trim($stage->title) !== '' ? $stage->title : $key;
            return ['stage' => s($key !== '' ? $key : '?'), 'title' => s($title)];
        };
        foreach ($graph->validate() as [$key, $string, $detail]) {
            $text = get_string($string, 'qtype_multistage', s((string)$detail));
            $messages[] = $key !== '' || $string === 'errkeyempty'
                ? get_string('stageerror', 'qtype_multistage', $name($key) + ['error' => $text]) : $text;
        }
        foreach ($graph->stages as $key => $stage) {
            if ($stage->childquestionid > 0 && ($problem = children::check($stage->childquestionid))) {
                $messages[] = get_string('stageerror', 'qtype_multistage', $name((string)$key) + ['error' => $problem]);
            }
        }
        if ($messages) {
            $errors['definition'] = html_writer::alist(array_unique($messages));
        }
        if (
            ($fromform['grademethod'] ?? '') === 'pathbonus' &&
                (!is_numeric($fromform['pathmultiplier']) || $fromform['pathmultiplier'] < 1 || $fromform['pathmultiplier'] > 2)
        ) {
            $errors['pathmultiplier'] = get_string('errpathmultiplier', 'qtype_multistage');
        }
        return $errors;
    }
}

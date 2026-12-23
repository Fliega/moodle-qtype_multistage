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
 * Backup of multistage questions.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Backs up the options, stages and rules of multistage questions.
 *
 * Stage questions are ordinary bank questions: they are backed up with their bank.
 * Answers to stages during attempts are summarised in the parent attempt's state, which the
 * core question attempt backup includes.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_qtype_multistage_plugin extends backup_qtype_plugin {
    /**
     * Structure of the question data.
     *
     * @return backup_plugin_element
     */
    protected function define_question_plugin_structure() {
        $plugin = $this->get_plugin_element(null, '../../qtype', 'multistage');
        $pluginwrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($pluginwrapper);

        $options = new backup_nested_element('multistage', ['id'], ['navmode', 'backtrackpenalty', 'feedbackmode',
            'grademethod', 'pathmultiplier', 'retrypenalty', 'ecfmode', 'showtimeline']);
        $stages = new backup_nested_element('stages');
        $stage = new backup_nested_element('stage', ['id'], ['stagekey', 'title', 'childquestionid', 'alwayslatest',
            'contextintro', 'contextintroformat', 'weight', 'isinitial', 'maxretries', 'ecfexpr', 'exportsjson',
            'isoptimal', 'sortorder']);
        $transitions = new backup_nested_element('transitions');
        $transition = new backup_nested_element('transition', ['id'], ['fromstageid', 'tostageid', 'sortorder',
            'conditiontype', 'conditionvalue', 'setvarsjson', 'pathpenalty']);

        $pluginwrapper->add_child($options);
        $pluginwrapper->add_child($stages);
        $stages->add_child($stage);
        $stage->add_child($transitions);
        $transitions->add_child($transition);

        $options->set_source_table('qtype_multistage_options', ['questionid' => backup::VAR_PARENTID]);
        $stage->set_source_table('qtype_multistage_stages', ['questionid' => backup::VAR_PARENTID], 'sortorder ASC');
        $transition->set_source_table(
            'qtype_multistage_transitions',
            ['fromstageid' => backup::VAR_PARENTID],
            'sortorder ASC'
        );

        return $plugin;
    }
}

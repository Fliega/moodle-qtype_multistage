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
 * Landing page after a stage question is saved in the builder's editing window.
 *
 * The question editor returns here with ?lastchanged=<id>. The page hides questions made in the
 * builder from the bank and tells the builder which question was saved.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/questionlib.php');

$questionid = optional_param('lastchanged', 0, PARAM_INT);

require_login();
$PAGE->set_url(new moodle_url('/question/type/multistage/childsaved.php', ['lastchanged' => $questionid]));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('embedded');
$PAGE->set_title(get_string('childsaved', 'qtype_multistage'));

$info = null;
if ($questionid) {
    require_sesskey();
    question_require_capability_on($questionid, 'edit');
    \qtype_multistage\local\children::hide_if_own($questionid);
    $info = \qtype_multistage\local\children::describe([$questionid])[$questionid] ?? null;
}
$PAGE->requires->js_call_amd('qtype_multistage/childsaved', 'init', [$info]);

echo $OUTPUT->header();
echo $OUTPUT->notification(
    $info ? get_string('childsaved', 'qtype_multistage') : get_string('childcancelled', 'qtype_multistage'),
    $info ? 'success' : 'info'
);
echo $OUTPUT->footer();

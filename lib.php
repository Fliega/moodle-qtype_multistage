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
 * Callbacks of the multistage question type.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Serve files of stage questions, which live in usages owned by this plugin.
 *
 * Access follows the multistage attempt that owns the usage: the student during the attempt,
 * and whoever may review the attempt afterwards.
 *
 * @param stdClass $course course
 * @param context $context context
 * @param string $component component
 * @param string $filearea file area
 * @param int $qubaid usage id
 * @param int $slot slot
 * @param array $args remaining path
 * @param bool $forcedownload force download
 * @param array $options send options
 * @return void
 */
function qtype_multistage_question_pluginfile($course, $context, $component, $filearea, $qubaid, $slot, $args,
        $forcedownload, array $options = []) {
    global $CFG;
    require_once($CFG->libdir . '/questionlib.php');
    $owner = \qtype_multistage\local\access::for_files((int)$qubaid);
    if (!$owner) {
        send_file_not_found();
    }
    [, , $displayoptions] = $owner;
    $quba = question_engine::load_questions_usage_by_activity($qubaid);
    $displayoptions->readonly = true;
    if (!$quba->check_file_access($slot, $displayoptions, $component, $filearea, $args, $forcedownload)) {
        send_file_not_found();
    }
    $fs = get_file_storage();
    $relativepath = implode('/', $args);
    $fullpath = "/{$context->id}/{$component}/{$filearea}/{$relativepath}";
    $file = $fs->get_file_by_hash(sha1($fullpath));
    if (!$file || $file->is_directory()) {
        send_file_not_found();
    }
    send_stored_file($file, 0, 0, $forcedownload, $options);
}

/**
 * Questions used as stages are in use: core hides them instead of deleting them.
 *
 * @param int[] $questionids question ids
 * @return bool
 */
function qtype_multistage_questions_in_use(array $questionids): bool {
    global $DB;
    // Only database access: no question engine needed here.
    if (!$questionids) {
        return false;
    }
    [$in, $params] = $DB->get_in_or_equal($questionids);
    return $DB->record_exists_select('qtype_multistage_stages', "childquestionid $in", $params);
}

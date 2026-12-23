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
 * Site defaults for new multistage questions.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $q = 'qtype_multistage';
    $settings->add(new admin_setting_heading(
        'qtype_multistage/defaults',
        get_string('defaultsheading', $q),
        get_string('defaultsheading_desc', $q)
    ));
    $settings->add(new admin_setting_configselect(
        'qtype_multistage/navmode',
        get_string('navmode', $q),
        get_string('navmode_desc', $q),
        'strict',
        [
            'strict' => get_string('navmode_strict', $q),
            'backtrack' => get_string('navmode_backtrack', $q),
            'free' => get_string('navmode_free', $q),
        ]
    ));
    $settings->add(new admin_setting_configselect(
        'qtype_multistage/feedbackmode',
        get_string('feedbackmode', $q),
        get_string('feedbackmode_desc', $q),
        'immediate',
        [
            'immediate' => get_string('feedbackmode_immediate', $q),
            'silent' => get_string('feedbackmode_silent', $q),
        ]
    ));
    $settings->add(new admin_setting_configselect(
        'qtype_multistage/grademethod',
        get_string('grademethod', $q),
        get_string('grademethod_desc', $q),
        'weighted',
        [
            'weighted' => get_string('grademethod_weighted', $q),
            'terminal' => get_string('grademethod_terminal', $q),
            'pathbonus' => get_string('grademethod_pathbonus', $q),
        ]
    ));
    $settings->add(new admin_setting_configselect(
        'qtype_multistage/ecfmode',
        get_string('ecfmode', $q),
        get_string('ecfmode_desc', $q),
        'dynamic',
        [
            'dynamic' => get_string('ecfmode_dynamic', $q),
            'strict' => get_string('ecfmode_strict', $q),
        ]
    ));
}

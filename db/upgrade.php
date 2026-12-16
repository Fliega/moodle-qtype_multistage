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
 * Upgrade steps for the multistage question type.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin.
 *
 * @param int $oldversion the version we are upgrading from
 * @return bool
 */
function xmldb_qtype_multistage_upgrade($oldversion): bool {
    require_once(__DIR__ . '/upgradelib.php');

    if ($oldversion < 2026121201) {
        // Sites that had an earlier, different multistage build keep its tables: bring them in line.
        foreach (qtype_multistage_repair_schema() as $message) {
            mtrace('qtype_multistage: ' . $message);
        }
        upgrade_plugin_savepoint(true, 2026121201, 'qtype', 'multistage');
    }

    return true;
}

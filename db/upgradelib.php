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
 * Upgrade helpers of the multistage question type.
 *
 * @package    qtype_multistage
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** @var string Prefix of tables kept from an earlier, different schema. */
const QTYPE_MULTISTAGE_LEGACY_PREFIX = 'qtype_msold';

/**
 * Make the plugin tables match install.xml.
 *
 * A site may already have tables with these names from an earlier, different build of a
 * "multistage" question type. Such a table is renamed (its data is kept, never deleted) and
 * the table is created again from install.xml. Missing tables are created.
 *
 * @return string[] messages about what changed
 */
function qtype_multistage_repair_schema(): array {
    global $DB;
    $dbman = $DB->get_manager();
    $file = __DIR__ . '/install.xml';
    $xmldb = new xmldb_file($file);
    if (!$xmldb->loadXMLStructure()) {
        throw new coding_exception('Cannot read ' . $file);
    }
    $messages = [];
    $recreate = [];
    foreach ($xmldb->getStructure()->getTables() as $table) {
        $name = $table->getName();
        if (!$dbman->table_exists($name)) {
            $recreate[] = $name;
            continue;
        }
        $expected = array_map(fn($field) => $field->getName(), $table->getFields());
        $actual = array_keys($DB->get_columns($name, false));
        sort($expected);
        sort($actual);
        if ($expected === $actual) {
            continue;
        }
        // Different columns: keep the old table under another name and start clean.
        $short = substr($name, strlen('qtype_multistage_'));
        $n = 0;
        do {
            $legacy = QTYPE_MULTISTAGE_LEGACY_PREFIX . ($n ?: '') . '_' . $short;
            $n++;
        } while ($dbman->table_exists($legacy));
        $dbman->rename_table(new xmldb_table($name), $legacy);
        $messages[] = "Table {$name} had a different structure; it was renamed to {$legacy}.";
        $recreate[] = $name;
    }
    foreach ($recreate as $name) {
        $dbman->install_one_table_from_xmldb_file($file, $name);
        $messages[] = "Table {$name} created.";
    }
    return $messages;
}

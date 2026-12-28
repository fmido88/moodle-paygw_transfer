<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 *
 * @package    paygw_transfer
 * @copyright  2023 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once("{$CFG->libdir}/db/upgradelib.php");

/**
 * Upgrade.
 * @param int $oldversion
 */
function xmldb_paygw_transfer_upgrade($oldversion = 0) {
    global $DB, $CFG;
    require_once(__DIR__ . "/upgradelib.php");

    $dbman = $DB->get_manager();
    if ($oldversion < 2026032002) {

        // Changing type of field message on table paygw_transfer_messages to text.
        $table = new xmldb_table('paygw_transfer_messages');
        $field = new xmldb_field('message', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null, 'subject');

        // Launch change of type for field message.
        $dbman->change_field_type($table, $field);

        // Transfer savepoint reached.
        upgrade_plugin_savepoint(true, 2026032002, 'paygw', 'transfer');
    }

    if ($oldversion < 2026122601) {
        // The identifier of the message in the other site that used it.
        $table = new xmldb_table('paygw_transfer_messages');
        $field = new xmldb_field('origin', XMLDB_TYPE_CHAR, '40', null, null, null, null, 'done');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $index = new xmldb_index('origin', XMLDB_INDEX_NOTUNIQUE, ['origin']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // One other site is now a list of sites.
        $site = trim((string)get_config('paygw_transfer', 'othersite'));
        $token = trim((string)get_config('paygw_transfer', 'othertoken'));
        if ($site !== '' && $token !== '' && !get_config('paygw_transfer', 'othersites')) {
            set_config('othersites', "$site $token", 'paygw_transfer');
        }
        unset_config('othersite', 'paygw_transfer');
        unset_config('othertoken', 'paygw_transfer');

        // Transfer savepoint reached.
        upgrade_plugin_savepoint(true, 2026122601, 'paygw', 'transfer');
    }

    if ($oldversion < 2026122700) {
        $table = new xmldb_table('paygw_transfer_messages');

        // The index exists already if this step was interrupted before, and it prevents changing the field.
        $index = new xmldb_index('sender-amount', XMLDB_INDEX_NOTUNIQUE, ['sender', 'amount']);
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }

        // Long InstaPay addresses.
        $dbman->change_field_precision($table, new xmldb_field('sender', XMLDB_TYPE_CHAR, '100', null, null, null, null, 'amount'));
        $dbman->change_field_precision(
            new xmldb_table('paygw_transfer_saved'),
            new xmldb_field('sender', XMLDB_TYPE_CHAR, '100', null, null, null, null, 'userid')
        );

        $fields = [
            new xmldb_field('reference', XMLDB_TYPE_CHAR, '64', null, null, null, null, 'sender'),
            new xmldb_field('accountid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'reference'),
            new xmldb_field('state', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'accountid'),
            new xmldb_field('timesent', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'origin'),
            new xmldb_field('timerenewed', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'timesent'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        $table = new xmldb_table('paygw_transfer_claims');
        if (!$dbman->table_exists($table)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'paygw_transfer_claims');
        }

        paygw_transfer_fill_references();

        // Transfer savepoint reached.
        upgrade_plugin_savepoint(true, 2026122700, 'paygw', 'transfer');
    }

    paygw_transfer_migrate();

    return true;
}

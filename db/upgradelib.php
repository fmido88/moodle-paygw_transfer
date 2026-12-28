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
 * Upgrade functions for Transfer to Mobile Wallet or InstaPay
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Migrate messages data from the old table vc_sms.
 * @return void
 */
function paygw_transfer_migrate() {
    global $DB;
    $dbman = $DB->get_manager();
    if ($dbman->table_exists('vc_sms')) {
        $records = $DB->get_records('vc_sms');
        foreach ($records as $record) {
            $id = $record->id;
            $record->timecreated = $record->time;
            $DB->insert_record('paygw_transfer_messages', $record);
            $DB->delete_records('vc_sms', ['id' => $id]);
        }
    }
}

/**
 * Store the operation number of the old messages in its own field.
 * The pattern is written here because an upgrade step must not depend on code that may change later.
 * @return void
 */
function paygw_transfer_fill_references() {
    global $DB;
    // Saving thousands of messages one by one takes minutes on a slow disk.
    $transaction = $DB->start_delegated_transaction();
    $records = $DB->get_recordset_select('paygw_transfer_messages', 'reference IS NULL', null, 'id', 'id, message');
    foreach ($records as $record) {
        if (preg_match('/(?:رقم العملية|\bRef(?:erence)?(?:\s+number)?)\s*:?\s*(\d{6,64})/iu', $record->message, $matches)) {
            $DB->set_field('paygw_transfer_messages', 'reference', $matches[1], ['id' => $record->id]);
        }
    }
    $records->close();
    $transaction->allow_commit();
}

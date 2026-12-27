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

namespace paygw_transfer\privacy;

use core\context\system;
use core_payment\privacy\paygw_provider;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use paygw_transfer\local\claims\claim;
use paygw_transfer\local\messages\message;
use paygw_transfer\local\webhook\webhook;

/**
 * Privacy Subsystem implementation for paygw_transfer. All the data is in the system context.
 *
 * The messages are financial records that also stop a transfer from being used twice,
 * so they are not deleted but cleared from the personal data.
 *
 * @package    paygw_transfer
 * @category   privacy
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    paygw_provider {
    /** The orders table. */
    private const ORDERS = 'paygw_transfer_orders';

    /** The tries table. */
    private const TRIES = 'paygw_transfer_tries';

    /** The fields that hold a user id, by table. */
    private const USERFIELDS = [
        message::TABLE       => ['receiverid', 'chargerid'],
        claim::TABLE         => ['userid', 'reviewerid'],
        webhook::SAVED_TABLE => ['userid'],
        self::TRIES          => ['userid'],
        self::ORDERS         => ['userid'],
    ];

    /**
     * Describe the stored data.
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $tables = [
            message::TABLE => [
                'receiverid', 'chargerid', 'sender', 'amount', 'message', 'subject', 'reference',
                'timesent', 'timecreated', 'timemodified',
            ],
            claim::TABLE => [
                'userid', 'reviewerid', 'sender', 'amount', 'day', 'status', 'reason', 'timecreated', 'timemodified',
            ],
            webhook::SAVED_TABLE => ['userid', 'sender', 'timecreated', 'timemodified'],
            self::TRIES => ['userid', 'timecreated'],
            self::ORDERS => ['userid', 'component', 'itemid', 'paymentid', 'status', 'timecreated', 'timemodified'],
        ];
        foreach ($tables as $table => $fields) {
            $strings = [];
            foreach ($fields as $field) {
                $strings[$field] = "privacy:metadata:$table:$field";
            }
            $collection->add_database_table($table, $strings, "privacy:metadata:$table");
        }

        $sent = [];
        foreach (['sender', 'amount', 'timecreated', 'subject'] as $field) {
            $sent[$field] = "privacy:metadata:othersites:$field";
        }
        $collection->add_external_location_link('othersites', $sent, 'privacy:metadata:othersites');
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:core_files');

        return $collection;
    }

    /**
     * The contexts that hold data of a user.
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $contextlist = new contextlist();

        foreach (self::USERFIELDS as $table => $fields) {
            foreach ($fields as $field) {
                if ($DB->record_exists($table, [$field => $userid])) {
                    $contextlist->add_system_context();
                    return $contextlist;
                }
            }
        }

        return $contextlist;
    }

    /**
     * The users that have data in a context.
     * @param userlist $userlist
     * @return void
     */
    public static function get_users_in_context(userlist $userlist): void {
        if ($userlist->get_context()->contextlevel != CONTEXT_SYSTEM) {
            return;
        }

        foreach (self::USERFIELDS as $table => $fields) {
            foreach ($fields as $field) {
                $userlist->add_from_sql($field, "SELECT $field FROM {{$table}} WHERE $field > 0", []);
            }
        }
    }

    /**
     * Export the data of a user.
     * @param approved_contextlist $contextlist
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        if (!\in_array(SYSCONTEXTID, $contextlist->get_contextids())) {
            return;
        }

        $userid = (int)$contextlist->get_user()->id;
        self::export_messages($userid);
        self::export_claims($userid);
        self::export_others($userid);
    }

    /**
     * Delete the data of all the users in a context.
     * @param \context $context
     * @return void
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context->contextlevel != CONTEXT_SYSTEM) {
            return;
        }

        self::clear_messages(
            'receiverid > 0 OR chargerid > 0',
            [],
            fn() => ['receiverid' => 0, 'chargerid' => 0, 'sender' => '', 'message' => '', 'subject' => '']
        );

        get_file_storage()->delete_area_files($context->id, 'paygw_transfer', claim::FILEAREA);
        foreach ([claim::TABLE, webhook::SAVED_TABLE, self::TRIES, self::ORDERS] as $table) {
            $DB->delete_records($table);
        }
    }

    /**
     * Delete the data of one user.
     * @param approved_contextlist $contextlist
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        if (!\in_array(SYSCONTEXTID, $contextlist->get_contextids())) {
            return;
        }

        self::delete_users([(int)$contextlist->get_user()->id]);
    }

    /**
     * Delete the data of some users.
     * @param approved_userlist $userlist
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        if ($userlist->get_context()->contextlevel != CONTEXT_SYSTEM) {
            return;
        }

        self::delete_users($userlist->get_userids());
    }

    /**
     * Export the data of this gateway for a payment.
     *
     * @param \context $context Context
     * @param array $subcontext The location within the current context that the payment data belongs
     * @param \stdClass $payment The payment record
     */
    public static function export_payment_data(\context $context, array $subcontext, \stdClass $payment) {
        global $DB;
        $order = $DB->get_record(self::ORDERS, ['paymentid' => $payment->id]);
        if (!$order) {
            return;
        }

        $subcontext[] = get_string('gatewayname', 'paygw_transfer');
        writer::with_context($context)->export_data($subcontext, (object)[
            'orderid' => $order->id,
            'status'  => $order->status,
        ]);
    }

    /**
     * Delete the data of this gateway for some payments.
     * The messages are cleared only when the data of their user is deleted.
     *
     * @param string $paymentsql SQL query that selects payment.id field for the payments
     * @param array $paymentparams Array of parameters for $paymentsql
     */
    public static function delete_data_for_payment_sql(string $paymentsql, array $paymentparams) {
        global $DB;
        $orderids = $DB->get_fieldset_select(self::ORDERS, 'id', "paymentid IN ({$paymentsql})", $paymentparams);
        if (!$orderids) {
            return;
        }

        [$in, $params] = $DB->get_in_or_equal($orderids, SQL_PARAMS_NAMED);
        foreach ($DB->get_records_select(claim::TABLE, "orderid $in", $params) as $record) {
            (new claim($record))->delete_proof();
        }
        $DB->delete_records_select(claim::TABLE, "orderid $in", $params);
        $DB->delete_records_list(self::ORDERS, 'id', $orderids);
    }

    /**
     * The place of the data of this plugin in the export.
     * @param string ...$path
     * @return string[]
     */
    private static function subcontext(string ...$path): array {
        return array_merge([get_string('pluginname', 'paygw_transfer')], $path);
    }

    /**
     * Export a list of records, nothing if it is empty.
     * @param string $name
     * @param array $data
     * @return void
     */
    private static function export_list(string $name, array $data): void {
        if ($data) {
            writer::with_context(system::instance())->export_data(self::subcontext($name), (object)[$name => array_values($data)]);
        }
    }

    /**
     * Change a time to be read, if set.
     * @param mixed $time
     * @return string|null
     */
    private static function time($time): ?string {
        return $time ? transform::datetime($time) : null;
    }

    /**
     * Export the messages that the user received, and those that they marked for others without the data of the others.
     * @param int $userid
     * @return void
     */
    private static function export_messages(int $userid): void {
        global $DB;
        $received = [];
        foreach ($DB->get_records(message::TABLE, ['receiverid' => $userid], 'id') as $record) {
            $received[] = [
                'sender'       => $record->sender,
                'amount'       => $record->amount,
                'message'      => $record->message,
                'subject'      => $record->subject,
                'reference'    => $record->reference,
                'done'         => transform::yesno($record->done),
                'timesent'     => self::time($record->timesent),
                'timecreated'  => self::time($record->timecreated),
                'timemodified' => self::time($record->timemodified),
            ];
        }
        self::export_list('messages', $received);

        $charged = [];
        $select = 'chargerid = :chargerid AND COALESCE(receiverid, 0) <> :receiverid';
        $records = $DB->get_records_select(message::TABLE, $select, ['chargerid' => $userid, 'receiverid' => $userid], 'id');
        foreach ($records as $record) {
            $charged[] = [
                'amount'       => $record->amount,
                'done'         => transform::yesno($record->done),
                'timecreated'  => self::time($record->timecreated),
                'timemodified' => self::time($record->timemodified),
            ];
        }
        self::export_list('markedmessages', $charged);
    }

    /**
     * Export the claims of the user with their proofs, and those that they reviewed.
     * @param int $userid
     * @return void
     */
    private static function export_claims(int $userid): void {
        global $DB;
        $writer = writer::with_context(system::instance());
        foreach ($DB->get_records(claim::TABLE, ['userid' => $userid], 'id') as $record) {
            $subcontext = self::subcontext('claims', "claim-{$record->id}");
            $writer->export_data($subcontext, (object)[
                'type'         => $record->type,
                'sender'       => $record->sender,
                'amount'       => $record->amount,
                'day'          => self::time($record->day),
                'status'       => $record->status,
                'reason'       => $record->reason,
                'timecreated'  => self::time($record->timecreated),
                'timemodified' => self::time($record->timemodified),
            ]);
            $writer->export_area_files($subcontext, 'paygw_transfer', claim::FILEAREA, $record->id);
        }

        $reviewed = [];
        $select = 'reviewerid = :reviewerid AND userid <> :userid';
        $records = $DB->get_records_select(claim::TABLE, $select, ['reviewerid' => $userid, 'userid' => $userid], 'id');
        foreach ($records as $record) {
            $reviewed[] = [
                'id'           => $record->id,
                'status'       => $record->status,
                'timemodified' => self::time($record->timemodified),
            ];
        }
        self::export_list('reviewedclaims', $reviewed);
    }

    /**
     * Export the saved senders, the tries and the orders.
     * @param int $userid
     * @return void
     */
    private static function export_others(int $userid): void {
        global $DB;
        $saved = [];
        foreach ($DB->get_records(webhook::SAVED_TABLE, ['userid' => $userid], 'id') as $record) {
            $saved[] = [
                'sender'       => $record->sender,
                'timecreated'  => self::time($record->timecreated),
                'timemodified' => self::time($record->timemodified),
            ];
        }
        self::export_list('savedsenders', $saved);

        $tries = [];
        foreach ($DB->get_records(self::TRIES, ['userid' => $userid], 'id') as $record) {
            $tries[] = ['timecreated' => self::time($record->timecreated)];
        }
        self::export_list('tries', $tries);

        $orders = [];
        foreach ($DB->get_records(self::ORDERS, ['userid' => $userid], 'id') as $record) {
            $orders[] = [
                'component'    => $record->component,
                'paymentarea'  => $record->paymentarea,
                'itemid'       => $record->itemid,
                'paymentid'    => $record->paymentid,
                'status'       => $record->status,
                'timecreated'  => self::time($record->timecreated),
                'timemodified' => self::time($record->timemodified),
            ];
        }
        self::export_list('orders', $orders);
    }

    /**
     * Delete the data of some users.
     * @param int[] $userids
     * @return void
     */
    private static function delete_users(array $userids): void {
        global $DB;
        if (!$userids) {
            return;
        }

        [$in, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);

        self::clear_messages(
            "receiverid $in",
            $params,
            fn() => ['receiverid' => 0, 'sender' => '', 'message' => '', 'subject' => '']
        );

        $names = array_map('fullname', $DB->get_records_list('user', 'id', $userids));
        self::clear_messages("chargerid $in", $params, function ($record) use ($names) {
            $changes = ['chargerid' => 0];
            if (self::has_name((string)$record->subject, $names[$record->chargerid] ?? '')) {
                $changes['subject'] = '';
            }
            return $changes;
        });

        get_file_storage()->delete_area_files_select(
            system::instance()->id,
            'paygw_transfer',
            claim::FILEAREA,
            "IN (SELECT c.id FROM {" . claim::TABLE . "} c WHERE c.userid $in)",
            $params
        );
        $DB->delete_records_select(claim::TABLE, "userid $in", $params);
        $DB->set_field_select(claim::TABLE, 'reviewerid', null, "reviewerid $in", $params);

        foreach ([webhook::SAVED_TABLE, self::TRIES, self::ORDERS] as $table) {
            $DB->delete_records_select($table, "userid $in", $params);
        }
    }

    /**
     * If the subject of a message holds the name of the user who marked it.
     * @param string $subject
     * @param string $fullname
     * @return bool
     */
    private static function has_name(string $subject, string $fullname): bool {
        // The subjects written by credit and the form of marking as done, the name in them may be changed later.
        if (str_contains($subject, 'Added by ') || str_contains($subject, 'Marked done by ')) {
            return true;
        }

        return $fullname !== '' && str_contains($subject, $fullname);
    }

    /**
     * Change the personal data of some messages.
     * The operation number is kept even if the text that holds it is deleted.
     * @param string $select
     * @param array $params
     * @param callable $changes receives the record and returns the new values.
     * @return void
     */
    private static function clear_messages(string $select, array $params, callable $changes): void {
        global $DB;
        $fields = 'id, chargerid, subject, message, reference';
        $records = $DB->get_recordset_select(message::TABLE, $select, $params, 'id', $fields);
        foreach ($records as $record) {
            $update = $changes($record);
            if (isset($update['message']) && ($reference = message::reference_of($record)) !== '') {
                $update['reference'] = $reference;
            }
            $DB->update_record(message::TABLE, (object)(['id' => $record->id] + $update));
        }
        $records->close();
    }
}

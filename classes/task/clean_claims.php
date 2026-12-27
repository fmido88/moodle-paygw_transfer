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

namespace paygw_transfer\task;

use core\context\system;
use core\task\scheduled_task;
use paygw_transfer\form\credit;
use paygw_transfer\local\claims\claim;
use paygw_transfer\local\messages\message;
use paygw_transfer\local\order\order;
use Throwable;

/**
 * Daily cleanup of the claims, their proofs and the text of old messages.
 *
 * Only counts and ids are printed, never the data of a transfer.
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class clean_claims extends scheduled_task {
    #[\Override]
    public function get_name(): string {
        return get_string('cleanclaims', 'paygw_transfer');
    }

    #[\Override]
    public function execute(): void {
        // Paid orders first, or their claims expire and the users are told that their transfer is not received.
        $this->cancel_paid();
        $this->expire_waiting();
        $this->recover_stuck();
        $this->delete_proofs();
        $this->purge_text();
    }

    /**
     * Cancel the waiting claims of the orders that are already paid.
     * @return void
     */
    private function cancel_paid(): void {
        $claims = claim::get_claims(['type' => credit::PAYMENT], [claim::WAITING]);
        $orderids = array_unique(array_map(fn(claim $claim) => (int)$claim->orderid, $claims));

        $paid = $failed = 0;
        foreach ($orderids as $orderid) {
            try {
                $success = (new order($orderid))->is_success();
            } catch (Throwable $e) {
                // The order or its item is missing, leave the claim.
                continue;
            }
            if (!$success) {
                continue;
            }
            try {
                claim::cancel_for_order($orderid);
                $paid++;
            } catch (Throwable $e) {
                $failed++;
                mtrace("Cannot cancel the claims of the order $orderid: " . get_class($e));
            }
        }

        mtrace("Cancelled the claims of $paid paid orders, $failed failed.");
    }

    /**
     * Expire the claims whose message did not come in time.
     * @return void
     */
    private function expire_waiting(): void {
        if (!$expiry = message::get_expiry()) {
            return;
        }

        $before = time() - $expiry;
        $claims = array_filter(claim::get_claims([], [claim::WAITING]), fn(claim $claim) => $claim->timecreated < $before);
        $this->for_each_claim($claims, fn(claim $claim) => $claim->expire(), 'Expired');
    }

    /**
     * Send the claims that stopped in the middle of their delivery to the staff.
     * @return void
     */
    private function recover_stuck(): void {
        $before = time() - HOURSECS;
        $claims = array_filter(claim::get_claims([], [claim::PROCESSING]), fn(claim $claim) => $claim->timemodified < $before);
        $this->for_each_claim($claims, fn(claim $claim) => $claim->recover(), 'Recovered');
    }

    /**
     * Run an action on each claim, one that fails does not stop the others.
     * @param claim[] $claims
     * @param callable $action
     * @param string $name used in the output.
     * @return void
     */
    private function for_each_claim(array $claims, callable $action, string $name): void {
        $done = $failed = 0;
        foreach ($claims as $claim) {
            try {
                $action($claim);
                $done++;
            } catch (Throwable $e) {
                $failed++;
                // The message of the exception may hold data of the transfer.
                mtrace("Failed with the claim {$claim->id}: " . get_class($e));
            }
        }

        mtrace("$name $done claims, $failed failed.");
    }

    /**
     * Delete the proofs of the claims that are finished or do not exist.
     * They are deleted when the claim is finished, this is only in case something stopped that.
     * @return void
     */
    private function delete_proofs(): void {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal(claim::OPEN, SQL_PARAMS_NAMED);
        $itemids = "NOT IN (SELECT c.id FROM {" . claim::TABLE . "} c WHERE c.status $in)";
        $contextid = system::instance()->id;

        $count = $DB->count_records_select(
            'files',
            "contextid = :contextid AND component = :component AND filearea = :filearea AND filename <> :dot
                AND itemid $itemids",
            $params + ['contextid' => $contextid, 'component' => 'paygw_transfer', 'filearea' => claim::FILEAREA, 'dot' => '.']
        );

        get_file_storage()->delete_area_files_select($contextid, 'paygw_transfer', claim::FILEAREA, $itemids, $params);

        mtrace("Deleted $count proof files that are not needed.");
    }

    /**
     * Delete the text of the old messages that cannot be used any more.
     * @return void
     */
    private function purge_text(): void {
        global $DB;
        $keep = (int)get_config('paygw_transfer', 'keeptext');
        if ($keep <= 0) {
            return;
        }

        $unusable = 'COALESCE(done, 0) = 1';
        $params = [];
        if ($expiry = message::get_expiry()) {
            $unusable .= ' OR (timecreated < :expired1 AND COALESCE(timerenewed, 0) < :expired2)';
            $params['expired1'] = $params['expired2'] = time() - $expiry;
        }
        $params['old1'] = $params['old2'] = time() - $keep;

        $select = "($unusable) AND timecreated < :old1 AND COALESCE(timemodified, 0) < :old2 AND "
            . $DB->sql_isnotempty(message::TABLE, 'message', false, true);

        $count = 0;
        $records = $DB->get_recordset_select(message::TABLE, $select, $params, 'id', 'id, message, reference');
        foreach ($records as $record) {
            // Keep the operation number, it is needed to find the duplicates and by the other sites.
            $reference = message::reference_of($record);
            $DB->update_record(message::TABLE, (object)[
                'id'        => $record->id,
                'message'   => '',
                'reference' => $reference === '' ? null : $reference,
            ]);
            $count++;
        }
        $records->close();

        mtrace("Deleted the text of $count old messages.");
    }
}

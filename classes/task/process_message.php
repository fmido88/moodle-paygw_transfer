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

use core\task\adhoc_task;
use core\task\manager;
use paygw_transfer\local\claims\claim;
use paygw_transfer\local\messages\message;
use paygw_transfer\local\webhook\webhook;

/**
 * Look for the claim that waits for a new message.
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class process_message extends adhoc_task {
    /**
     * Queue the task if the message can be used.
     * @param message $message
     * @return void
     */
    public static function queue(message $message): void {
        if ($message->is_done() || (int)$message->state !== webhook::STATE_READ) {
            return;
        }

        $task = new self();
        $task->set_component('paygw_transfer');
        $task->set_custom_data(['messageid' => (int)$message->id]);
        manager::queue_adhoc_task($task, true);
    }

    #[\Override()]
    public function get_name(): string {
        return get_string('processmessage', 'paygw_transfer');
    }

    #[\Override()]
    public function execute(): void {
        global $DB;
        $id = (int)$this->get_custom_data()->messageid;
        if (!$DB->record_exists(message::TABLE, ['id' => $id])) {
            return;
        }

        $message = new message($id);
        $conditions = ['sender' => $message->sender, 'amount' => $message->get_amount()];
        foreach (claim::get_claims($conditions, [claim::WAITING, claim::REVIEW]) as $claim) {
            $claim->process();
        }

        $message->reload();
        if ($message->is_done() || $message->is_expired() || !self::can_deliver_automatically()) {
            return;
        }

        if (claim::get_claims($conditions, claim::OPEN)) {
            // Someone already asked for it, a member of the staff will decide.
            return;
        }

        webhook::check_saved($message);
    }

    /**
     * If the orders of the saved senders are paid without asking them.
     * Never without a secret key, anyone could send a fake message.
     * @return bool
     */
    public static function can_deliver_automatically(): bool {
        return get_config('paygw_transfer', 'autodeliver') && trim((string)get_config('paygw_transfer', 'secret')) !== '';
    }
}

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

namespace paygw_transfer\local\order;

use core\exception\moodle_exception;
use paygw_transfer\local\messages\message;

/**
 * Class order
 *
 * @package    paygw_transfer
 * @copyright  2024 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class order extends base {
    /**
     * The message id used by this order.
     * @var int
     */
    protected int $messageid;

    #[\Override]
    public static function gateway(): string {
        return 'transfer';
    }

    /**
     * Setter for the message id.
     * @param int $messageid
     * @param bool $updaterecord
     * @return void
     */
    public function set_messageid(int $messageid, bool $updaterecord = true): void {
        $this->messageid = $messageid;
        if ($updaterecord) {
            $this->update_record();
        }
    }

    /**
     * Get the message id associated with this order.
     * @return int|null
     */
    public function get_messageid(): ?int {
        return $this->messageid ?? null;
    }

    #[\Override()]
    protected static function get_extra_fields(): array {
        return [
            new field('messageid', 'int', 'get_messageid', true, titleidentifier: 'messageid', setter: 'set_messageid'),
        ];
    }

    #[\Override()]
    public static function get_successful_statuses(): array {
        $statuses = parent::get_successful_statuses();
        $statuses[] = 'done';
        return array_unique($statuses);
    }
    #[\Override()]
    public function notify_success(): void {
        // Notify user.
        \core\notification::success(get_string('payment_successful', 'paygw_transfer'));
    }
    #[\Override()]
    public function payment_complete(bool $checkrecord = false, bool $checksuccess = true): bool {
        if (!parent::payment_complete($checkrecord, $checksuccess)) {
            return false;
        }

        if (!$msgid = $this->get_messageid()) {
            return true;
        }

        $message = new message($msgid);
        $message->completed($this->get_userid(), 0, "Completed by payment with id: " . $this->get_paymentid());
        return true;
    }

    /**
     * Pay this order with a transfer. If the order is already paid, the transfer stays unused.
     * @param int $messageid
     * @param bool $staff a member of the staff can use a message sent with an unknown payment account.
     * @throws moodle_exception if the transfer is used before, expired or for another account, or the order is already paid.
     * @return void
     */
    public function pay_with_message(int $messageid, bool $staff = false): void {
        message::use_once($messageid, function(message $message) use ($staff) {
            if (!$message->fits_account($this->get_account_id(), $staff)) {
                throw new moodle_exception('otheraccount', 'paygw_transfer');
            }

            $old = $this->get_messageid();
            $this->set_messageid($message->id, false);

            if (!$this->payment_complete()) {
                // Do not keep a transfer that did not pay for this order.
                unset($this->messageid);
                if ($old) {
                    $this->messageid = $old;
                }
                throw new moodle_exception('orderalreadypaid', 'paygw_transfer');
            }
        });
    }
}


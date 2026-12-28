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

namespace paygw_transfer\local\claims;

use core\context\system;
use core\exception\coding_exception;
use core\exception\moodle_exception;
use paygw_transfer\form\credit;
use paygw_transfer\local\messages\message;
use paygw_transfer\local\messages\notifier;
use paygw_transfer\local\order\order;
use paygw_transfer\local\sync\sync;
use paygw_transfer\local\webhook\webhook;
use stdClass;
use Throwable;

/**
 * The data of a transfer that a user wrote before its message is received, or that needs a review.
 *
 * A claim is completed by itself only if a single unused message fits it and nothing says that the
 * transfer may belong to someone else. In any other case a member of the staff decides.
 *
 * @property-read int $id
 * @property-read int $userid
 * @property-read string $type payment or wallet
 * @property-read ?int $orderid
 * @property-read int $category the category of the wallet.
 * @property-read int $gateway one of utils::GATEWAY_
 * @property-read string $sender
 * @property-read float $amount
 * @property-read int $day
 * @property-read string $status
 * @property-read ?string $reason one of REASONS if it needs a review, or the text of the reviewer if it is rejected.
 * @property-read ?int $messageid
 * @property-read ?int $reviewerid
 * @property-read int $timecreated
 * @property-read int $timemodified
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class claim {
    /** The database table. */
    public const TABLE = 'paygw_transfer_claims';

    /** The file area of the proofs, the item id is the claim id. */
    public const FILEAREA = 'proof';

    /** The open claims that a user can have at the same time. */
    public const MAX_OPEN = 3;

    /** Waits for the message. */
    public const WAITING = 'waiting';

    /** A message is reserved for it, and the delivery is not finished yet. */
    public const PROCESSING = 'processing';

    /** Waits for a decision of the staff. */
    public const REVIEW = 'review';

    /** Paid. */
    public const COMPLETED = 'completed';

    /** Refused by the staff. */
    public const REJECTED = 'rejected';

    /** No message is received in time. */
    public const EXPIRED = 'expired';

    /** Cancelled by the user or not needed any more. */
    public const CANCELLED = 'cancelled';

    /** All statuses. */
    public const STATUSES = [
        self::WAITING, self::PROCESSING, self::REVIEW, self::COMPLETED, self::REJECTED, self::EXPIRED, self::CANCELLED,
    ];

    /** The statuses of a claim that is not finished. */
    public const OPEN = [self::WAITING, self::PROCESSING, self::REVIEW];

    /** Why a claim needs a review, there is a string claimreason_* for each. */
    public const REASONS = ['multiple', 'disputed', 'otheruser', 'othersite', 'order', 'failed', 'proof'];

    /**
     * The database record.
     * @var stdClass
     */
    protected stdClass $record;

    /**
     * Constructor.
     * @param int|stdClass $claim the id or the whole record.
     */
    public function __construct(int|stdClass $claim) {
        global $DB;
        $this->record = \is_object($claim) ? $claim : $DB->get_record(self::TABLE, ['id' => $claim], '*', MUST_EXIST);
    }

    /**
     * Magic getter.
     * @param string $name
     * @return mixed
     */
    public function __get($name) {
        if (!property_exists($this->record, $name)) {
            throw new coding_exception("Attempt to get unknown property $name");
        }
        return $this->record->$name;
    }

    /**
     * Magic isset.
     * @param string $name
     * @return bool
     */
    public function __isset($name) {
        return isset($this->record->$name);
    }

    /**
     * Save the data that a user wrote.
     * @param stdClass $data must have: userid, type, orderid, category, gateway, sender, amount and day.
     * @param string $reason one of REASONS to send it to the staff, or empty to wait for the message.
     * @return static
     */
    public static function create(stdClass $data, string $reason = ''): static {
        global $DB;
        $record = (object)[
            'userid'       => (int)$data->userid,
            'type'         => $data->type,
            'orderid'      => $data->type === credit::PAYMENT ? (int)$data->orderid : null,
            'category'     => $data->type === credit::WALLET ? (int)($data->category ?? 0) : 0,
            'gateway'      => (int)$data->gateway,
            'sender'       => $data->sender,
            'amount'       => round((float)$data->amount, 2),
            'day'          => (int)$data->day,
            'status'       => $reason === '' ? self::WAITING : self::REVIEW,
            'reason'       => $reason === '' ? null : $reason,
            'messageid'    => null,
            'reviewerid'   => null,
            'timecreated'  => time(),
            'timemodified' => time(),
        ];
        $claim = new static((int)$DB->insert_record(self::TABLE, $record));

        if ($reason !== '') {
            notifier::claim_needs_review($claim);
        }

        return $claim;
    }

    /**
     * Create a claim to pay an order with a message of a saved sender.
     * @param order $order
     * @param message $message
     * @return static
     */
    public static function create_for_order(order $order, message $message): static {
        return static::create((object)[
            'userid'  => $order->get_userid(),
            'type'    => credit::PAYMENT,
            'orderid' => $order->get_id(),
            'gateway' => $message->get_gateway(),
            'sender'  => $message->sender,
            'amount'  => $message->get_amount(),
            'day'     => usergetmidnight($message->get_time()),
        ]);
    }

    /**
     * Get the claims of a user, the newest first.
     * @param int $userid
     * @param string[] $statuses empty for all.
     * @param array $conditions extra fields and values.
     * @return static[]
     */
    public static function get_by_user(int $userid, array $statuses = [], array $conditions = []): array {
        $claims = static::get_claims(['userid' => $userid] + $conditions, $statuses);
        return array_reverse($claims, true);
    }

    /**
     * Get claims by some of their fields, the oldest first.
     * @param array $conditions
     * @param string[] $statuses empty for all.
     * @return static[]
     */
    public static function get_claims(array $conditions, array $statuses = []): array {
        global $DB;
        $where = ['1 = 1'];
        $params = [];
        foreach ($conditions as $field => $value) {
            $where[] = "$field = :$field";
            $params[$field] = $value;
        }
        if ($statuses) {
            [$in, $inparams] = $DB->get_in_or_equal($statuses, SQL_PARAMS_NAMED);
            $where[] = "status $in";
            $params += $inparams;
        }

        $records = $DB->get_records_select(self::TABLE, implode(' AND ', $where), $params, 'timecreated, id');
        return array_map(fn($record) => new static($record), $records);
    }

    /**
     * If this sender is known for another user.
     * @param string $sender
     * @param int $userid
     * @return bool
     */
    public static function is_sender_of_others(string $sender, int $userid): bool {
        global $DB;
        $params = ['sender' => $sender, 'userid' => $userid];
        if ($DB->record_exists_select(webhook::SAVED_TABLE, 'sender = :sender AND userid <> :userid', $params)) {
            return true;
        }

        $receivers = $DB->get_records_select(
            message::TABLE,
            'sender = :sender AND receiverid > 0 AND receiverid <> :userid',
            $params,
            '',
            'id, receiverid, chargerid'
        );
        foreach ($receivers as $receiver) {
            // Before, a member of the staff who only marked a message as used was stored as its receiver too.
            if ($receiver->receiverid != $receiver->chargerid
                    || !has_capability('paygw/transfer:markdone', system::instance(), $receiver->receiverid)) {
                return true;
            }
        }
        return false;
    }

    /**
     * If this claim is not finished.
     * @return bool
     */
    public function is_open(): bool {
        return \in_array($this->record->status, self::OPEN, true);
    }

    /**
     * If the owner can cancel it or add a proof to it.
     * @return bool
     */
    public function is_editable(): bool {
        return \in_array($this->record->status, [self::WAITING, self::REVIEW], true) && empty($this->record->messageid);
    }

    /**
     * If this user can see the claim and its proof.
     * @param int $userid
     * @return bool
     */
    public function can_view(int $userid): bool {
        return ($userid > 0 && $userid === (int)$this->record->userid)
            || has_capability('paygw/transfer:markdone', system::instance(), $userid);
    }

    /**
     * Get the payment account that receives this transfer.
     * @return int 0 if the wallet has no account.
     */
    public function get_account_id(): int {
        if ($this->record->type === credit::WALLET) {
            return self::get_wallet_account_id();
        }
        return (new order((int)$this->record->orderid))->get_account_id();
    }

    /**
     * Get the payment account used to top up the wallet.
     * @return int 0 if there is none.
     */
    public static function get_wallet_account_id(): int {
        return (int)get_config('enrol_wallet', 'paymentaccount');
    }

    /**
     * Get the proof uploaded by the user.
     * @return \stored_file|null
     */
    public function get_proof(): ?\stored_file {
        $files = get_file_storage()->get_area_files(
            system::instance()->id,
            'paygw_transfer',
            self::FILEAREA,
            $this->record->id,
            'id DESC',
            false
        );
        return $files ? reset($files) : null;
    }

    /**
     * Get the link of the proof.
     * @return \core\url|null
     */
    public function get_proof_url(): ?\core\url {
        if (!$file = $this->get_proof()) {
            return null;
        }
        return \core\url::make_pluginfile_url(
            $file->get_contextid(),
            'paygw_transfer',
            self::FILEAREA,
            $file->get_itemid(),
            $file->get_filepath(),
            $file->get_filename()
        );
    }

    /**
     * The user added a proof, so the staff has to check it. The message may still complete the claim before that.
     * @return void
     */
    public function proof_added(): void {
        $first = $this->with_lock(function() {
            if (!$this->is_editable()) {
                $this->delete_proof();
                throw new moodle_exception('claimclosed', 'paygw_transfer');
            }
            if ($this->record->status === self::WAITING) {
                $this->update(self::REVIEW, 'proof');
                return true;
            }
            return false;
        });
        if ($first) {
            // The staff already knows if it is only replaced.
            notifier::claim_needs_review($this);
        }
    }

    /**
     * Cancel this claim by its owner.
     * @return void
     */
    public function cancel(): void {
        $this->with_lock(function() {
            if (!$this->is_editable()) {
                throw new moodle_exception('claimclosed', 'paygw_transfer');
            }
            $this->update(self::CANCELLED);
        });
    }

    /**
     * The message did not come in time.
     * @return void
     */
    public function expire(): void {
        $expired = $this->with_lock(function() {
            if ($this->record->status !== self::WAITING) {
                return false;
            }
            $this->update(self::EXPIRED);
            return true;
        });
        if ($expired) {
            notifier::claim_closed($this);
        }
    }

    /**
     * Refuse this claim.
     * @param int $reviewerid
     * @param string $reason shown to the user.
     * @return void
     */
    public function reject(int $reviewerid, string $reason): void {
        $this->with_lock(function() use ($reviewerid, $reason) {
            $this->require_reviewable();
            $this->record->reviewerid = $reviewerid;
            $this->update(self::REJECTED, $reason);
        });
        \paygw_transfer\event\claim_reviewed::create_from_claim($this)->trigger();
        notifier::claim_closed($this);
    }

    /**
     * Accept this claim after a review.
     * @param int $reviewerid
     * @param int $messageid the message of this transfer, or 0 if the reviewer accepts it without a message.
     * @return void
     */
    public function approve(int $reviewerid, int $messageid = 0): void {
        $this->with_lock(function() use ($reviewerid, $messageid) {
            $this->require_reviewable();
            if ($problem = $this->get_order_problem($this->get_paid_amount($messageid))) {
                throw new moodle_exception($problem, 'paygw_transfer');
            }
            if ($messageid && empty($this->record->messageid)) {
                $this->reserve($messageid, true);
            }
            $this->record->reviewerid = $reviewerid;
            $this->update(self::PROCESSING);
            $this->deliver();
        });
        \paygw_transfer\event\claim_reviewed::create_from_claim($this)->trigger();
        $this->after_delivery();
    }

    /**
     * Look for the message of this claim, and complete it if there is no doubt.
     * It is safe to call it at any time and from two requests.
     * @return void
     */
    public function process(): void {
        $reserved = $this->with_lock(function() {
            // A claim that waits for a review because of a proof is completed too if its message comes.
            $waiting = $this->record->status === self::WAITING
                || ($this->record->status === self::REVIEW && $this->record->reason === 'proof');

            return $waiting ? $this->find_and_reserve() : false;
        });

        // Only the request that reserved the message delivers. If it stops in the middle see recover().
        if ($reserved) {
            $this->deliver_reserved();
        }
    }

    /**
     * Complete this new claim with a message that is already checked, after asking the other sites.
     * @param int $messageid
     * @throws moodle_exception if the message is used before, then there is no claim.
     * @return void
     */
    public function process_with_message(int $messageid): void {
        global $DB;
        try {
            $this->with_lock(fn() => $this->reserve($messageid, false));
        } catch (moodle_exception $e) {
            $DB->delete_records(self::TABLE, ['id' => $this->record->id, 'status' => self::WAITING]);
            throw $e;
        }
        $this->deliver_reserved();
    }

    /**
     * Ask the other sites about the reserved message, then deliver if none of them used it.
     * @return void
     */
    private function deliver_reserved(): void {
        // Without any lock, two sites that ask each other must not wait for each other.
        $sites = sync::get_sites_used(new message((int)$this->record->messageid));
        $this->with_lock(function() use ($sites) {
            if ($this->record->status !== self::PROCESSING) {
                return;
            }
            if ($sites) {
                $this->send_to_review('othersite');
                return;
            }
            $this->deliver();
        });
        $this->after_delivery();
    }

    /**
     * What to do after a successful delivery. Must be called without the lock, because it changes other claims.
     * @return void
     */
    private function after_delivery(): void {
        if ($this->record->status !== self::COMPLETED) {
            return;
        }

        if ($this->record->messageid) {
            credit::save_sender($this->record->sender, (int)$this->record->userid);
        }
        if ($this->record->type === credit::PAYMENT) {
            self::cancel_for_order((int)$this->record->orderid);
        }
        notifier::claim_closed($this);
    }

    /**
     * Find the message and reserve it. Must be called while holding the lock of the claim.
     * @return bool if a message is reserved.
     */
    private function find_and_reserve(): bool {
        try {
            $accountid = $this->get_account_id();
        } catch (Throwable $e) {
            // The item of the order is deleted.
            $this->send_to_review('order');
            return false;
        }

        $messages = $this->get_matching_messages($accountid);
        if (!$messages) {
            return false;
        }

        $reason = '';
        if (\count($messages) > 1) {
            $reason = 'multiple';
        } else if (self::is_asked_by_others($this->record->sender, (float)$this->record->amount, (int)$this->record->userid)) {
            $reason = 'disputed';
        } else if (self::is_sender_of_others($this->record->sender, (int)$this->record->userid)) {
            $reason = 'otheruser';
        } else if ($this->get_order_problem((float)$this->record->amount)) {
            $reason = 'order';
        }

        if ($reason !== '') {
            $this->send_to_review($reason);
            return false;
        }

        try {
            $this->reserve((int)reset($messages)->id, false);
        } catch (moodle_exception $e) {
            if (\in_array($e->errorcode, ['usedbefore', 'messageexpired'], true)) {
                // Used just now by another request, keep waiting.
                return false;
            }
            throw $e;
        }

        return true;
    }

    /**
     * Get the unused messages that fit this claim.
     * The message may come days after the transfer, so only a message older than the day of the claim is refused.
     * @param int $accountid
     * @return stdClass[]
     */
    private function get_matching_messages(int $accountid): array {
        $messages = message::get_message_records((float)$this->record->amount, $this->record->sender, accountid: $accountid);
        return array_filter(
            $messages,
            fn($message) => (int)($message->timesent ?: $message->timecreated) >= (int)$this->record->day
        );
    }

    /**
     * If another user asked for the same transfer and is not answered yet.
     * @param string $sender
     * @param float $amount
     * @param int $userid
     * @return bool
     */
    public static function is_asked_by_others(string $sender, float $amount, int $userid): bool {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal(self::OPEN, SQL_PARAMS_NAMED);
        $params += [
            'sender' => $sender,
            'amount' => round($amount, 2),
            'userid' => $userid,
        ];
        return $DB->record_exists_select(
            self::TABLE,
            "sender = :sender AND amount = :amount AND userid <> :userid AND status $in",
            $params
        );
    }

    /**
     * Check that the order of this claim can be paid.
     * @param float $amount the amount to pay with.
     * @return string the identifier of the error string, empty if it is fine.
     */
    private function get_order_problem(float $amount): string {
        if ($this->record->type !== credit::PAYMENT) {
            return $amount > 0 && class_exists(\enrol_wallet\local\wallet\balance_op::class) ? '' : 'claimordererror';
        }

        try {
            $order = new order((int)$this->record->orderid);
        } catch (Throwable $e) {
            return 'claimordererror';
        }

        if ($order->is_success()) {
            return 'orderalreadypaid';
        }
        return $amount < $order->get_cost() - 1 ? 'claimamounterror' : '';
    }

    /**
     * Get the amount that is really paid.
     * @param int $messageid the message selected by the reviewer, if any.
     * @return float
     */
    private function get_paid_amount(int $messageid = 0): float {
        $messageid = (int)$this->record->messageid ?: $messageid;
        return $messageid ? (new message($messageid))->get_amount() : (float)$this->record->amount;
    }

    /**
     * Mark a message as used by this claim, so nothing else can use it.
     * @param int $messageid
     * @param bool $staff
     * @throws moodle_exception if the message cannot be used.
     * @return void
     */
    private function reserve(int $messageid, bool $staff): void {
        $accountid = $this->get_account_id();
        message::use_once($messageid, function(message $message) use ($accountid, $staff) {
            global $DB, $USER;
            if (!$message->fits_account($accountid, $staff)) {
                throw new moodle_exception('otheraccount', 'paygw_transfer');
            }

            $transaction = $DB->start_delegated_transaction();
            $message->completed(
                (int)$this->record->userid,
                $staff ? (int)$USER->id : (int)$this->record->userid,
                get_string('claimsubject', 'paygw_transfer', $this->record->id)
            );
            $this->record->messageid = $message->id;
            $this->update(self::PROCESSING);
            $transaction->allow_commit();
        });
    }

    /**
     * Pay the order or top up the wallet. Must be called while holding the lock of the claim, which has the status processing.
     * If it fails, a member of the staff has to check what happened, it is never repeated by itself.
     * @return void
     */
    private function deliver(): void {
        global $DB;
        $transaction = null;
        try {
            if ($this->record->type === credit::PAYMENT) {
                $order = new order((int)$this->record->orderid);
                if ($this->record->messageid) {
                    $order->set_messageid((int)$this->record->messageid, false);
                }
                if (!$order->payment_complete()) {
                    $this->send_to_review('order');
                    return;
                }
                $this->update(self::COMPLETED);
            } else {
                // Both or none, or the wallet may be charged again.
                $transaction = $DB->start_delegated_transaction();
                $this->credit_wallet();
                $this->update(self::COMPLETED);
                $transaction->allow_commit();
            }
        } catch (Throwable $e) {
            if ($transaction && !$transaction->is_disposed()) {
                try {
                    $transaction->rollback($e);
                } catch (Throwable $ignored) {
                    // The same exception is thrown again after the rollback.
                    unset($ignored);
                }
            }
            debugging("The claim {$this->record->id} is not delivered: " . $e->getMessage(), DEBUG_DEVELOPER);
            $this->send_to_review('failed');
        }
    }

    /**
     * Add the amount to the wallet of the user.
     * @return void
     */
    private function credit_wallet(): void {
        $userid = (int)$this->record->userid;
        $category = (int)$this->record->category;
        $balance = fn(): float => (float)(new \enrol_wallet\local\wallet\balance_op($userid, $category))->get_valid_balance();

        $before = $balance();
        $op = new \enrol_wallet\local\wallet\balance_op($userid, $category);
        $op->credit($this->get_paid_amount(), $op::C_VC, 0, get_string('topup_desc', 'paygw_transfer'));

        if ($balance() <= $before) {
            throw new moodle_exception('claimordererror', 'paygw_transfer');
        }
    }

    /**
     * Cancel the open claims of an order that is already paid.
     * @param int $orderid
     * @return void
     */
    public static function cancel_for_order(int $orderid): void {
        self::cancel_all(self::get_claims(['orderid' => $orderid], [self::WAITING, self::REVIEW]));
    }

    /**
     * Cancel the claims that are still open.
     * @param self[] $claims
     * @return void
     */
    public static function cancel_all(array $claims): void {
        foreach ($claims as $claim) {
            if (!$claim->is_editable()) {
                continue;
            }
            try {
                $claim->cancel();
            } catch (moodle_exception $e) {
                if ($e->errorcode !== 'claimclosed') {
                    throw $e;
                }
                // Closed just now by another request.
            }
        }
    }

    /**
     * Send a claim that stopped in the middle of its delivery to the staff.
     * @return void
     */
    public function recover(): void {
        $this->with_lock(function() {
            if ($this->record->status === self::PROCESSING) {
                $this->send_to_review('failed');
            }
        });
    }

    /**
     * Send this claim to the staff.
     * @param string $reason one of REASONS
     * @return void
     */
    private function send_to_review(string $reason): void {
        $this->update(self::REVIEW, $reason);
        notifier::claim_needs_review($this);
    }

    /**
     * Check that a member of the staff can decide.
     * @return void
     */
    private function require_reviewable(): void {
        if (!\in_array($this->record->status, [self::WAITING, self::REVIEW], true)) {
            throw new moodle_exception('claimclosed', 'paygw_transfer');
        }
    }

    /**
     * Change the status of the claim. The proof is deleted if the claim is finished.
     * @param string $status
     * @param string|null $reason
     * @return void
     */
    private function update(string $status, ?string $reason = null): void {
        global $DB;
        $this->record->status = $status;
        $this->record->reason = $reason === null ? null : \core_text::substr($reason, 0, 255);
        $this->record->timemodified = time();
        $DB->update_record(self::TABLE, $this->record);

        if (!$this->is_open()) {
            $this->delete_proof();
        }
    }

    /**
     * Delete the proof.
     * @return void
     */
    public function delete_proof(): void {
        get_file_storage()->delete_area_files(
            system::instance()->id,
            'paygw_transfer',
            self::FILEAREA,
            $this->record->id
        );
    }

    /**
     * Run a function with a fresh record while no other request changes this claim.
     * @param callable $callback
     * @return mixed
     */
    private function with_lock(callable $callback): mixed {
        return message::with_lock("claim_{$this->record->id}", function() use ($callback) {
            global $DB;
            $this->record = $DB->get_record(self::TABLE, ['id' => $this->record->id], '*', MUST_EXIST);
            return $callback();
        });
    }
}

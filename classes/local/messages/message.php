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

namespace paygw_transfer\local\messages;

use core\exception\coding_exception;
use core\exception\moodle_exception;
use core\lock\lock_config;
use paygw_transfer\local\sync\sync;
use paygw_transfer\local\utils\utils;
use paygw_transfer\local\webhook\webhook;
use stdClass;

/**
 * Class message.
 *
 * @property-read int $id
 * @property string $subject
 * @property string $message
 * @property string $sender
 * @property float  $amount
 * @property bool   $done
 * @property int    $timecreated
 * @property int    $timemodified
 * @property int    $receiverid
 * @property int    $chargerid
 * @property ?string $origin the identifier of this message in the other site that used it.
 * @property ?string $reference the operation number.
 * @property ?int    $accountid the only payment account that can use it, null for any.
 * @property int     $state one of webhook::STATE_
 * @property ?int    $timesent when the SMS is sent.
 * @property ?int    $timerenewed when it is made valid again after its expiry.
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class message {
    /**
     * Database table for messages.
     */
    public const TABLE = webhook::MESSAGES_TABLE;

    /** The same transfer without an operation number, received again within this number of seconds, is not saved twice. */
    public const DUPLICATE_PERIOD = 10;

    /**
     * The message record object.
     * @var stdClass
     */
    protected stdClass $record;

    /**
     * Constructor.
     * @param int $id
     */
    public function __construct(
        /** @var int The message id. */
        public readonly int $id
    ) {
        global $DB;
        $this->record = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Magic getter.
     * @param  string           $name
     * @throws coding_exception
     */
    public function __get($name) {
        if (property_exists($this->record, $name)) {
            return $this->record->$name;
        }

        throw new coding_exception("Attempt to get unknown property $name");
    }

    /**
     * Magic setter.
     * @param  string           $name
     * @param  mixed            $value
     * @throws coding_exception
     * @return void
     */
    public function __set($name, $value) {
        if (\in_array($name, ['id', 'timecreated', 'timerenewed', 'sender', 'amount', 'message'])) {
            throw new coding_exception("The property '\${$name}' is immutable.");
        }

        if (property_exists($this->record, $name)) {
            $this->record->$name = $value;
        } else {
            throw new coding_exception("Attempt to assign unknown property $name");
        }
    }

    /**
     * Get the rounded amount.
     * @return float
     */
    public function get_amount() {
        return round($this->record->amount, 2);
    }

    /**
     * If this message is used and done.
     * @return bool
     */
    public function is_done() {
        return (bool)$this->record->done;
    }

    /**
     * Get the time of the transfer: when the SMS is sent if known, or when it is received.
     * @return int
     */
    public function get_time(): int {
        return (int)($this->record->timesent ?: $this->record->timecreated);
    }

    /**
     * Get the gateway of this message from its sender.
     * @return int one of utils::GATEWAY_
     */
    public function get_gateway(): int {
        return utils::validate_wallet_number((string)$this->record->sender) ? utils::GATEWAY_WALLET : utils::GATEWAY_INSTAPAY;
    }

    /**
     * Get the operation number.
     * @return string empty if there is none.
     */
    public function get_reference(): string {
        return self::reference_of($this->record);
    }

    /**
     * The condition of the messages that may be the same transfer.
     * The sender is deleted with the data of its user, the operation number is still there.
     * @param string $sender
     * @param float $amount
     * @param string $reference empty if there is none.
     * @return array{0: string, 1: array} the SQL and its parameters.
     */
    public static function get_same_sql(string $sender, float $amount, string $reference): array {
        $where = 'amount = :amount AND (sender = :sender';
        $params = ['amount' => $amount, 'sender' => $sender];
        if ($reference !== '') {
            $where .= ' OR reference = :reference';
            $params['reference'] = $reference;
        }
        return ["$where)", $params];
    }

    /**
     * Get the operation number of a record.
     * @param stdClass $record must have the fields message and reference.
     * @return string
     */
    public static function reference_of(stdClass $record): string {
        return ($record->reference ?? '') ?: webhook::extract_reference($record->message);
    }

    /**
     * How long an unused message is valid.
     * @return int in seconds, 0 for ever.
     */
    public static function get_expiry(): int {
        $expiry = get_config('paygw_transfer', 'expiry');
        return $expiry === false ? WEEKSECS : max(0, (int)$expiry);
    }

    /**
     * If this message is not used in time.
     * It is calculated from the time of receiving it, because the SMS itself may be delayed.
     * @return bool
     */
    public function is_expired(): bool {
        $expiry = self::get_expiry();
        if (!$expiry || $this->is_done()) {
            return false;
        }

        return max((int)$this->record->timecreated, (int)$this->record->timerenewed) < time() - $expiry;
    }

    /**
     * Make an expired message valid again, for the same period.
     * @return void
     */
    public function unexpire(): void {
        require_capability('paygw/transfer:unexpire', \core\context\system::instance());
        if (!$this->is_expired()) {
            throw new moodle_exception('notexpired', 'paygw_transfer');
        }

        $this->record->timerenewed = time();
        $this->update();
        \paygw_transfer\event\message_unexpired::create_from_message($this)->trigger();
        \paygw_transfer\task\process_message::queue($this);
    }

    /**
     * If this message can pay to an account.
     * @param int $accountid
     * @param bool $staff a member of the staff can use a message sent with an unknown account.
     * @return bool
     */
    public function fits_account(int $accountid, bool $staff = false): bool {
        $own = $this->record->accountid;
        return $own === null || (int)$own === $accountid || ($staff && (int)$own === webhook::ACCOUNT_UNKNOWN);
    }

    /**
     * The condition of the messages that are not used and not expired.
     * @param string $alias the alias of the messages table, if any.
     * @return array{0: string, 1: array} the SQL and its parameters.
     */
    public static function get_usable_sql(string $alias = ''): array {
        $prefix = $alias === '' ? '' : "$alias.";
        $where = "COALESCE({$prefix}done, 0) = 0";
        $params = [];

        if ($expiry = self::get_expiry()) {
            $where .= " AND ({$prefix}timecreated >= :usable1 OR {$prefix}timerenewed >= :usable2)";
            $params['usable1'] = $params['usable2'] = time() - $expiry;
        }

        return [$where, $params];
    }

    /**
     * Read the message again, after changing the patterns. Only for a message that is not used and was not read before.
     * @return bool if it is read now.
     */
    public function reread(): bool {
        if ($this->is_done() || (int)$this->record->state !== webhook::STATE_UNREAD) {
            return false;
        }

        $webhook = new webhook($this->record->message, false, false);
        $this->record->message   = $webhook->get_message();
        $this->record->amount    = $webhook->get_amount();
        $this->record->sender    = $webhook->get_sender();
        $this->record->reference = $webhook->get_reference() ?: null;
        $this->record->state     = $webhook->get_state();
        $this->update();

        if ($webhook->get_state() !== webhook::STATE_READ) {
            return false;
        }

        \paygw_transfer\task\process_message::queue($this);
        return true;
    }

    /**
     * Set this message as done.
     * @param  bool $done
     * @return void
     */
    public function set_done(bool $done = true) {
        $this->record->done = (int)$done;
        if (!$done) {
            // Nobody used it.
            $this->record->origin = null;
            $this->record->receiverid = $this->record->chargerid = 0;
        }
    }

    /**
     * Mark this message as completed.
     * @param  int  $receiverid
     * @param  int  $chargerid
     * @return void
     */
    public function completed(int $receiverid = 0, int $chargerid = 0, string $subject = ''): void {
        global $USER;
        $this->receiverid = ($receiverid > 0) ? $receiverid : $USER->id;
        $this->chargerid  = ($chargerid > 0) ? $chargerid : $USER->id;
        if (!empty($subject)) {
            $this->subject = $subject;
        }
        $wasdone = $this->is_done();
        $this->set_done();
        $this->update();
        if (!$wasdone) {
            \paygw_transfer\event\message_used::create_from_message($this)->trigger();
        }
        sync::queue($this);
    }

    /**
     * Mark this message as used by a member of the staff without knowing its receiver.
     * @param string $subject
     * @return void
     */
    public function marked_by_staff(string $subject): void {
        global $USER;
        $wasdone = $this->is_done();
        if (!$wasdone) {
            // The receiver of a used message is kept.
            $this->receiverid = 0;
        }
        $this->chargerid = $USER->id;
        $this->subject   = $subject;
        $this->set_done();
        $this->update();
        if (!$wasdone) {
            \paygw_transfer\event\message_used::create_from_message($this)->trigger();
        }
        sync::queue($this);
    }

    /**
     * Mark this message as used by another site, the other sites are not told again.
     * @param  string $subject
     * @param  string $origin the identifier of the message in that site.
     * @return void
     */
    public function used_in_other_site(string $subject, string $origin = ''): void {
        $this->subject = sync::cut_subject($subject);
        $this->origin  = $origin === '' ? null : $origin;
        $this->set_done();
        $this->update();
        \paygw_transfer\event\message_used::create_from_message($this)->trigger();
    }

    /**
     * Update the database record.
     * @return bool
     */
    public function update(): bool {
        global $DB;
        $this->timemodified = time();

        return $DB->update_record(self::TABLE, $this->record);
    }

    /**
     * Reload the record from database.
     * @return void
     */
    public function reload(): void {
        global $DB;
        $this->record = $DB->get_record(self::TABLE, ['id' => $this->id], '*', MUST_EXIST);
    }

    /**
     * Delete this message.
     * @return bool
     */
    public function delete(): bool {
        global $DB;
        require_capability('paygw/transfer:delete', \core\context\system::instance());
        $event = \paygw_transfer\event\message_deleted::create_from_message($this);
        $done = $DB->delete_records(self::TABLE, ['id' => $this->id]);

        if ($done) {
            $event->trigger();
            unset($this->record);
        }

        return $done;
    }

    /**
     * Create and save new message to the database.
     * The forwarder may send the same message again, a transfer that is already saved is returned and not saved twice.
     * @param  webhook $message
     * @return message
     */
    public static function create(webhook $message): static {
        global $DB;
        $record              = new stdClass();
        $record->message     = $message->get_message();
        $record->sender      = $message->get_sender();
        $record->amount      = $message->get_amount();
        $record->timecreated = $record->timemodified = time();
        $record->subject     = '';
        $record->done        = 0;
        $record->state       = $message->get_state();
        $record->reference   = $message->get_reference() ?: null;
        $record->accountid   = $message->get_accountid();
        $record->timesent    = $message->get_time_sent();

        $reference = $message->get_reference();
        $key = $reference === '' ? 'same_' . md5($record->message) : "reference_$reference";

        return self::with_lock($key, function() use ($DB, $record, $reference) {
            $fields = 'id, message, reference, timecreated, timesent';
            [$where, $params] = self::get_same_sql((string)$record->sender, (float)$record->amount, $reference);
            $same = $DB->get_records_select(self::TABLE, $where, $params, 'id DESC', $fields, 0, $reference === '' ? 50 : 0);
            foreach ($same as $old) {
                $oldreference = self::reference_of($old);
                if ($reference !== '') {
                    $duplicate = $oldreference === $reference;
                } else {
                    // An InstaPay message has no operation number, the forwarder sends it twice within seconds.
                    $gap = ($record->timesent && $old->timesent)
                        ? $record->timesent - $old->timesent
                        : $record->timecreated - $old->timecreated;
                    $duplicate = $old->message === $record->message && abs($gap) <= self::DUPLICATE_PERIOD;
                }

                if ($duplicate) {
                    return new static($old->id);
                }
            }

            return new static($DB->insert_record(self::TABLE, $record));
        });
    }

    /**
     * Use a transfer to pay for something. A transfer is used once, even if two requests use it at the same time.
     * It is up to the callback to mark the message as completed.
     * @param  int      $id
     * @param  callable $callback receives the message, only if it is not used before.
     * @param  bool     $allowexpired only for the other sites, their transfer is already used.
     * @throws moodle_exception if the message is used before or expired.
     * @return mixed the returned value of the callback.
     */
    public static function use_once(int $id, callable $callback, bool $allowexpired = false): mixed {
        return self::with_lock("message_$id", function() use ($id, $callback, $allowexpired) {
            $message = new static($id);

            if ($message->is_done()) {
                throw new moodle_exception('usedbefore', 'paygw_transfer');
            }

            if (!$allowexpired && $message->is_expired()) {
                throw new moodle_exception('messageexpired', 'paygw_transfer');
            }

            return $callback($message);
        });
    }

    /**
     * Run a function while no other request runs one with the same key.
     * @param  string   $key
     * @param  callable $callback
     * @return mixed
     */
    public static function with_lock(string $key, callable $callback): mixed {
        $lock = lock_config::get_lock_factory('paygw_transfer')->get_lock($key, 30);

        if (!$lock) {
            throw new moodle_exception('locktimeout');
        }

        try {
            return $callback();
        } finally {
            $lock->release();
        }
    }

    /**
     * Get the message records that could be matching for this data.
     * @param  float  $amount
     * @param  string $sender
     * @param  int    $day
     * @param  bool   $undoneonly only the messages that are not used and not expired.
     * @param  bool   $idonly
     * @param  ?int   $accountid only the messages that can pay to this account.
     * @return array
     */
    public static function get_message_records(
        ?float $amount = null,
        ?string $sender = null,
        ?int $day = null,
        bool $undoneonly = true,
        bool $idonly = false,
        ?int $accountid = null
    ) {
        global $DB;

        $where  = '1=1';
        $params = [];

        if (!empty($day)) {
            $where .= ' AND COALESCE(timesent, timecreated) BETWEEN :timefrom AND :timeto';
            $params += [
                'timefrom' => $day - 1,
                'timeto'   => $day + DAYSECS + 1,
            ];
        }

        if (!empty($amount)) {
            $where .= ' AND amount = :amount';
            $params['amount'] = $amount;
        }

        if (!empty($sender)) {
            $where .= ' AND sender = :sender';
            $params['sender'] = $sender;
        }

        if ($undoneonly) {
            [$usable, $usableparams] = self::get_usable_sql();
            $where .= " AND $usable";
            $params += $usableparams;
        }

        if ($accountid !== null) {
            $where .= ' AND (accountid IS NULL OR accountid = :accountid)';
            $params['accountid'] = $accountid;
        }

        return $DB->get_records_select(self::TABLE, $where, $params, '', $idonly ? 'id' : '*');
    }

    /**
     * Get messages from submitted data.
     * @param  ?float    $amount
     * @param  ?string   $sender
     * @param  ?int      $day
     * @param  bool      $undoneonly
     * @return message[]
     */
    public static function get_messages(?float $amount = null, ?string $sender = null, ?int $day = null, bool $undoneonly = true) {
        $records = self::get_message_records($amount, $sender, $day, $undoneonly, true);

        return array_map(fn ($record) => new message($record->id), $records);
    }

    /**
     * Get message by searching its content.
     * @param  string $search
     * @param  int    $page
     * @param  int    $perpage
     * @param  bool   $doneonly
     *
     * @return message[]
     */
    public static function search_messages(string $search, int $page, int $perpage, $doneonly = true) {
        global $DB;
        $searchfield = $DB->sql_compare_text('message');
        $where       = $DB->sql_like($searchfield, ':search', false, false);

        $search = $DB->sql_like_escape($search);
        $search = $DB->sql_compare_text("%{$search}%");
        $params = ['search' => $search];

        if ($doneonly) {
            [$usable, $usableparams] = self::get_usable_sql();
            $where .= " AND $usable";
            $params += $usableparams;
        }

        $count    = $DB->count_records_select(self::TABLE, $where, $params);
        $pageinfo = utils::pagination($count, $page, $perpage);

        $records = $DB->get_records_select(
            self::TABLE,
            $where,
            $params,
            '',
            'id',
            $pageinfo->limitfrom,
            $pageinfo->limitnum
        );
        $messages = array_map(fn($record) => new message($record->id), $records);

        return $messages;
    }
}

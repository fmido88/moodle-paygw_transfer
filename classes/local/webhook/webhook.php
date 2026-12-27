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

namespace paygw_transfer\local\webhook;

use core\exception\coding_exception;
use core_text;
use paygw_transfer\exceptions\secret_key_exception;
use paygw_transfer\local\claims\claim;
use paygw_transfer\local\messages\message;
use paygw_transfer\local\order\order;
use paygw_transfer\local\utils\utils;
use Throwable;

/**
 * Class utils
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class webhook {
    /**
     * The last response code set.
     * @var int|null
     */
    private static ?int $responsecode = null;

    /**
     * The extracted amount from the message.
     * @var float
     */
    protected float $amount = 0.0;
    /**
     * Extracted sender number or id from the message.
     * @var string
     */
    protected string $sender = '';
    /**
     * Gateway type, one of utils::GATEWAY_
     * @var int
     */
    protected int $gateway;

    /**
     * The database table that saves messages.
     * @var string
     */
    public const MESSAGES_TABLE = 'paygw_transfer_messages';
    /**
     * The database table that saves recurrence data.
     * @var string
     */
    public const SAVED_TABLE = 'paygw_transfer_saved';

    /**
     * A number that may have thousands separators, such as 100, 100.50 or 1,500.00
     * @var string
     */
    protected const NUMBER = '(\d[\d,٬]*(?:\.\d+)?)';

    /**
     * Extract transferred amount regex.
     * The amount is always the first group.
     * @var string[]
     */
    protected const AMOUNT_REGEX = [
        '/(?:استلام|إستلام|إيداع|ايداع)\s*:?\s*مبلغ\s*:?\s*' . self::NUMBER . '/u',
        // The misspelled receieved is what some wallets really send.
        '/(?:received|receieved)\s*(?:EGP|LE|L\.E\.?)?\s*:?\s*' . self::NUMBER . '/iu',
        '/\b(?:EGP|LE|L\.E\.?)\s*:?\s*' . self::NUMBER . '/iu',
        '/(?<![\d.,])(\d[\d,٬]*\.\d+)\s*(?:L\.E|LE|EGP|جنيهاً|جنيها|جنيه)/iu',
    ];

    /**
     * Words of a message about received money.
     * @var string
     */
    protected const INCOMING_REGEX = '/استلام|إستلام|إيداع|ايداع|received|receieved/iu';

    /**
     * Words of a message about money that is sent, paid or only requested.
     * @var string
     */
    protected const OUTGOING_REGEX = '/تحويل مبلغ|تم تحويل|سحب مبلغ|تم دفع|\b(?:sent|transferred|withdrawn|paid)\b|your payment/iu';

    /**
     * A request for money, no money is received yet.
     * @var string
     */
    protected const REQUEST_REGEX = '/collect request/i';

    /**
     * Extracting sender regex, the sender is always the last group.
     * @var string[]
     */
    protected const SENDER_WALLET_REGEX = [
        '/(?:from|wallet|number|account|من|رقم|حساب|هاتف|محفظة|محفطة)\s*(?:002|\+2|2|)\s*(01\d{9})/iu',
        '/\((?:002|\+2|2|)(01\d{9})\)/u',
    ];

    /**
     * Extracting sender regex.
     * @var string
     */
    protected const SENDER_INSTAPAY_REGEX = '/([\p{L}\p{M}\p{N}_\.-]+)@instapay/iu';

    /**
     * The remaining balance regex, with or without a colon before the number.
     * @var string[]
     */
    protected const BALANCE_REGEX = [
        '/(?:(?:available|current|remaining)\s+)?balance\s*(?:is\s*)?:?\s*(?:EGP|LE|L\.E\.?)?\s*' . self::NUMBER . '/iu',
        '/(?:رصيدك|الرصيد)\s*(?:الحالي|الحالى|الحاى|المتبقى|المتبقي)?\s*:?\s*' . self::NUMBER . '/u',
    ];

    /**
     * The operation number, it is unique for each transfer. InstaPay messages do not have one.
     * @var string
     */
    protected const REFERENCE_REGEX = '/(?:رقم العملية|\bRef(?:erence)?(?:\s+number)?)\s*:?\s*(\d{6,})/iu';

    /** The amount and the sender are read. */
    public const STATE_READ = 0;

    /** Looks like a received transfer, but its amount or its sender cannot be read. */
    public const STATE_UNREAD = 1;

    /** Not about received money. */
    public const STATE_OTHER = 2;

    /** The account id sent with the message does not exist, only the staff can use this message. */
    public const ACCOUNT_UNKNOWN = -1;

    /**
     * The state of the message, one of STATE_
     * @var int
     */
    protected int $state = self::STATE_READ;

    /**
     * The operation number.
     * @var string
     */
    protected string $reference = '';

    /**
     * The only payment account that can use this message, null for any.
     * @var int|null
     */
    protected ?int $accountid = null;

    /**
     * When the SMS is sent.
     * @var int|null
     */
    protected ?int $timesent = null;

    /**
     * Constructor for message object.
     * @param string $message
     * @param bool $checksecret false only for a message that is already saved.
     * @param bool $strict throw an exception if the message cannot be read, for the unit tests.
     */
    public function __construct(
        /** @var string The message content. */
        protected string $message,
        bool $checksecret = true,
        /** @var bool Throw an exception if the message cannot be read. */
        protected bool $strict = PHPUNIT_TEST
    ) {
        $this->process($checksecret);
    }
    /**
     * Check the secret key.
     * @return void
     */
    protected function check_secret() {
        $secret = (string)get_config('paygw_transfer', 'secret');
        if ($secret === '') {
            return;
        }

        $params = new params();
        $header = (string)(utils::get_headers()['Authorization'] ?? '');
        $valid = hash_equals($secret, $header)
            || hash_equals($secret, (string)$params->get_secret())
            // Todo: only rely on headers in the future.
            || (PHPUNIT_TEST && str_contains($this->message, $secret));

        if (!$valid) {
            throw new secret_key_exception($this->message);
        }

        $this->message = str_replace($secret, '', $this->message);
    }
    /**
     * Extract the transferred amount.
     * @return void
     */
    protected function extract_amount() {
        if ($this->is_incoming()) {
            foreach (self::with_custom(patterns::AMOUNT, static::AMOUNT_REGEX) as $pattern) {
                if (!self::match($pattern, $this->message, $matches)) {
                    continue;
                }

                $amount = (float)str_replace([',', '٬', ' '], '', $matches[1]);
                if ($amount > 0) {
                    $this->amount = $amount;
                    break;
                }
            }
        }

        if ($this->strict && empty($this->amount)) {
            throw new coding_exception("Cannot extract the amount sent from the message.", $this->message);
        }
    }

    /**
     * Check that the message may be about received money.
     * A message with unknown wording is accepted, only the known wording of other messages is refused.
     * @return bool
     */
    protected function is_incoming(): bool {
        if (preg_match(static::REQUEST_REGEX, $this->message)) {
            return false;
        }

        foreach (patterns::get(patterns::IGNORE) as $pattern) {
            if (@preg_match($pattern, $this->message)) {
                return false;
            }
        }

        return preg_match(static::INCOMING_REGEX, $this->message) || !preg_match(static::OUTGOING_REGEX, $this->message);
    }

    /**
     * Extract the sender if this is an InstaPay message.
     * @return bool
     */
    protected function extract_instapay_sender(): bool {
        foreach (self::with_custom(patterns::INSTAPAY, [static::SENDER_INSTAPAY_REGEX]) as $pattern) {
            if (!self::match($pattern, $this->message, $matches)) {
                continue;
            }

            // The same cleaning as the address written by the user, to be able to match both.
            $sender = utils::clean_instapay_account($matches[1]);
            if ($sender !== '') {
                $this->gateway = utils::GATEWAY_INSTAPAY;
                $this->sender = core_text::substr($sender, 0, 100);
                return true;
            }
        }

        return false;
    }

    /**
     * Extract the sender if this is a mobile wallet message.
     * @return bool
     */
    protected function extract_wallet_sender(): bool {
        foreach (self::with_custom(patterns::WALLET, static::SENDER_WALLET_REGEX) as $pattern) {
            if (!self::match($pattern, $this->message, $matches)) {
                continue;
            }

            // The same form as the number written by the user.
            $sender = utils::clean_wallet_number($matches[1]);
            if ($sender !== '') {
                $this->gateway = utils::GATEWAY_WALLET;
                $this->sender = $sender;
                return true;
            }
        }

        return false;
    }

    /**
     * Extract the sender id.
     * @return void
     */
    protected function extract_sender() {
        // Extract the sender number from the message using regex.
        if (!$this->extract_instapay_sender()) {
            $this->extract_wallet_sender();
        }

        $this->gateway ??= utils::GATEWAY_WALLET;

        if ($this->strict && empty($this->sender)) {
            throw new coding_exception("Cannot extract the sender from the message", $this->message);
        }
    }

    /**
     * Get the operation number of a transfer from its message.
     * @param string $message
     * @return string empty if there is none.
     */
    public static function extract_reference(string $message): string {
        foreach (self::with_custom(patterns::REFERENCE, [static::REFERENCE_REGEX]) as $pattern) {
            if (self::match($pattern, $message, $matches)) {
                // The other sites accept only letters and numbers.
                $reference = preg_replace('/[^a-zA-Z0-9]/', '', $matches[1]);
                if ($reference !== '') {
                    return substr($reference, 0, 64);
                }
            }
        }

        return '';
    }

    /**
     * Get the patterns of the administrator then the built-in ones.
     * @param string $type
     * @param string[] $builtin
     * @return string[]
     */
    private static function with_custom(string $type, array $builtin): array {
        return array_merge(patterns::get($type), $builtin);
    }

    /**
     * Match a pattern, one that fails or that has an empty first group is not a match.
     * @param string $pattern
     * @param string $text
     * @param array|null $matches
     * @return bool
     */
    private static function match(string $pattern, string $text, ?array &$matches): bool {
        return @preg_match($pattern, $text, $matches) === 1 && trim($matches[1] ?? '') !== '';
    }

    /**
     * Extract and clear the remaining balance from the message.
     * @return void
     */
    protected function clear_balance() {
        // Remove the balance.
        foreach (self::with_custom(patterns::BALANCE, static::BALANCE_REGEX) as $pattern) {
            $this->message = @preg_replace($pattern, ' ', $this->message) ?? $this->message;
        }
        $this->message = trim($this->message);
    }

    /**
     * Get the extracted amount from the message.
     * @return float
     */
    public function get_amount(): float {
        return $this->amount;
    }
    /**
     * Get the extracted sender id.
     * @return string
     */
    public function get_sender(): string {
        return $this->sender;
    }
    /**
     * Get the message after cleaning.
     * @return string
     */
    public function get_message(): string {
        return $this->message;
    }

    /**
     * Get the state of the message.
     * @return int one of STATE_
     */
    public function get_state(): int {
        return $this->state;
    }

    /**
     * Get the operation number.
     * @return string empty if there is none.
     */
    public function get_reference(): string {
        return $this->reference;
    }

    /**
     * Set the payment account that can use this message.
     * @param int|null $accountid null for any account.
     * @return void
     */
    public function set_accountid(?int $accountid): void {
        global $DB;
        if ($accountid !== null && !$DB->record_exists('payment_accounts', ['id' => $accountid])) {
            // Not lost, and not opened for all the accounts.
            $accountid = self::ACCOUNT_UNKNOWN;
        }
        $this->accountid = $accountid;
    }

    /**
     * Get the payment account that can use this message.
     * @return int|null null for any, ACCOUNT_UNKNOWN if it does not exist.
     */
    public function get_accountid(): ?int {
        return $this->accountid;
    }

    /**
     * Set the time at which the SMS is sent.
     * @param int|null $time null if unknown.
     * @return void
     */
    public function set_time_sent(?int $time): void {
        $this->timesent = $time;
    }

    /**
     * Get the time at which the SMS is sent.
     * @return int|null
     */
    public function get_time_sent(): ?int {
        return $this->timesent;
    }

    /**
     * Save the message data in database.
     * @return message
     */
    public function save(): message {
        $message = message::create($this);
        return $message;
    }
    /**
     * Check if the sender is saved for a user, and pay the only order of this user that has the exact amount.
     * @param message $message
     * @return bool if an order is paid.
     */
    public static function check_saved(message $message): bool {
        global $DB;
        $sender = $message->sender;

        $params = [
                'sender' => $sender,
            ];
        if (!empty($sender) && $saved = $DB->get_records(static::SAVED_TABLE, $params)) {
            if (\count($saved) > 1) {
                return false;
            }
            $saved = reset($saved);
            if (claim::is_sender_of_others($sender, $saved->userid)) {
                return false;
            }

            $orders = array_filter(
                order::get_orders_by_user($saved->userid, true),
                fn(order $order) => abs($order->get_cost() - $message->get_amount()) < 0.01
                    && $message->fits_account($order->get_account_id())
            );
            if (\count($orders) !== 1) {
                // Nothing to pay, or no way to know which one.
                return false;
            }

            $claim = claim::create_for_order(reset($orders), $message);
            $claim->process();
            return $claim->status === claim::COMPLETED;
        }
        return false;
    }

    /**
     * Process the message but not saving it.
     * @param bool $checksecret
     * @return void
     */
    protected function process(bool $checksecret = true): void {
        if ($checksecret) {
            $this->check_secret();
        }
        $this->extract_amount();
        $this->extract_sender();
        // Before cleaning the balance, a wrong pattern may remove more than it.
        $this->reference = self::extract_reference($this->message);

        if (!$this->is_incoming()) {
            $this->state = self::STATE_OTHER;
        } else if ($this->amount <= 0 || $this->sender === '') {
            $this->state = self::STATE_UNREAD;
        }

        $this->clear_balance();
    }

    /**
     * Set the HTTP response code.
     * Unit tests print output before, so the code cannot be sent there and it is only remembered.
     * @param int $code
     * @return void
     */
    public static function set_response_code(int $code): void {
        self::$responsecode = $code;
        if (!headers_sent()) {
            http_response_code($code);
        }
    }

    /**
     * Get the last response code set, null if none.
     * @return int|null
     */
    public static function get_response_code(): ?int {
        return self::$responsecode;
    }

    /**
     * Handle any exception in the webhook.
     * @param Throwable $e
     * @return never|void
     */
    public static function handle_error(Throwable $e) {
        global $CFG;
        // To let phpunit test know that there is error thrown here.
        $error = $e->getMessage();
        if (!empty($CFG->debugdeveloper)) {
            $error .= "\n" . $e->getTraceAsString();
        }
        self::set_response_code(400);
        echo ' ERROR: (' . userdate(time()) . "):\n$error"; // Log the error before throw the error.
        PHPUNIT_TEST || die;
    }
}

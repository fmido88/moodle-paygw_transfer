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
 * Credit form.
 *
 * @package    paygw_transfer
 * @copyright  2023 Mo Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace paygw_transfer\form;

use core\exception\coding_exception;
use core\exception\moodle_exception;
use core\url;
use paygw_transfer\local\claims\claim;
use paygw_transfer\local\messages\message;
use paygw_transfer\local\order\order;
use paygw_transfer\local\sync\sync;
use paygw_transfer\local\utils\utils;
use paygw_transfer\local\webhook\webhook;
use stdClass;

defined('MOODLE_INTERNAL') || die();
require_once($CFG->libdir.'/formslib.php');

/**
 * Credit form that ables the user to self complete its payment process
 * or charge the wallet.
 *
 * @package paygw_transfer
 */
class credit extends \moodleform {
    /**
     * Using the form for processing payment.
     * @var string
     */
    public const PAYMENT = 'payment';

    /**
     * Using the form for topping up the wallet.
     * @var string
     */
    public const WALLET = 'wallet';

    /**
     * The order to be completed.
     * not set in case of wallet topup.
     * @var order
     */
    protected order $order;

    /**
     * What this form used for.
     * @var string
     */
    protected string $usetype = self::PAYMENT;

    /**
     * Form definition.
     * @return void
     */
    public function definition() {
        global $DB, $OUTPUT;
        $mform = $this->_form;

        $this->usetype = $this->_customdata['type'] ?? self::PAYMENT;
        if ($this->usetype === self::PAYMENT) {
            $this->order = new order($this->_customdata['orderid']);
        }
        $accountid = $this->get_account_id();

        $this->add_open_claims();

        $mform->addElement('select', 'gateway',  get_string('gateway', 'paygw_transfer'), utils::get_gateways_options());

        $mform->addElement('html', $OUTPUT->heading(get_string('pluginname', 'paygw_transfer'), 3));
        $mform->addElement('static', 'wallet_description',
                        get_string('wallet_description_label', 'paygw_transfer'),
                        utils::get_wallet_description($accountid));
        $mform->hideIf('wallet_description', 'gateway', 'neq', utils::GATEWAY_WALLET);

        $mform->addElement('static', 'instapay_description',
                        get_string('instapay_description_label', 'paygw_transfer'),
                        utils::get_instapay_description($accountid));
        $mform->hideIf('instapay_description', 'gateway', 'neq', utils::GATEWAY_INSTAPAY);

        $mform->addElement('text', 'sender', get_string('sendernumber', 'paygw_transfer'), ['id' => 'vc_sendernumber']);
        $mform->setType('sender', PARAM_ALPHANUM);
        $mform->addHelpButton('sender', 'sendernumber', 'paygw_transfer');
        $mform->hideIf('sender', 'gateway', 'neq', utils::GATEWAY_WALLET);

        $mform->addElement('text', 'address', get_string('instapay_address', 'paygw_transfer'));
        $mform->setType('address', PARAM_TEXT);
        $mform->addHelpButton('address', 'instapay_address', 'paygw_transfer');
        $mform->hideIf('address', 'gateway', 'neq', utils::GATEWAY_INSTAPAY);

        $mform->addElement('text', 'amount', get_string('exact_amount', 'paygw_transfer'), ['id' => 'vc_amount']);
        $mform->setType('amount', PARAM_FLOAT);
        $mform->addRule('amount', get_string('required'), 'required', null, 'client');
        $mform->addRule('amount', 'Numbers only', 'numeric', null, 'client');
        $mform->addHelpButton('amount', 'exact_amount', 'paygw_transfer');

        $year = (int)userdate(time(), '%Y');
        $options = [
            'startyear' => $year - 3,
            'stopyear'  => $year + 3,
            'timezone'  => 99,
            'optional'  => false,
        ];
        $mform->addElement('date_selector', 'day', get_string('exact_day', 'paygw_transfer'), $options);
        $mform->addHelpButton('day', 'exact_day', 'paygw_transfer');

        $warning = get_string('creditwarning', 'paygw_transfer');
        $mform->addElement('static', 'warning', get_string('warning'), $warning);
        $mform->updateElementAttr('warning' , ['class' => 'alert alert-warning']);

        switch ($this->usetype) {
            case self::WALLET:
                if (!empty(get_config('enrol_wallet', 'catbalance'))) {
                    $cats = \enrol_wallet\local\utils\catoptions::get_all_options_with_discount();
                    if (!empty($cats)) {
                        $options = [];
                        $options[0] = get_string('site');
                        $options += $cats;
                        $mform->addElement('select', 'category', get_string('category'), $options);
                    }
                }
                $mform->addElement('hidden', 'return');
                $mform->setType('return', PARAM_LOCALURL);
                $mform->setDefault('return', qualified_me());
                break;
            case self::PAYMENT:
                $mform->addElement('hidden', 'orderid');
                $mform->setType('orderid', PARAM_INT);
                $mform->setDefault('orderid', $this->order->get_id());
                break;
            default:
                throw new coding_exception("Unexpected \$usetype {$this->usetype} passed to the form.");
        }

        $mform->addElement('submit', 'submit', get_string('submit'));

        $this->set_display_vertical();
    }

    /**
     * Get the payment account that receives the transfer.
     * @return int 0 if the wallet has no account.
     */
    protected function get_account_id(): int {
        return isset($this->order) ? $this->order->get_account_id() : claim::get_wallet_account_id();
    }

    /**
     * Tell the user about the transfers that wait for their messages.
     * @return void
     */
    protected function add_open_claims(): void {
        global $OUTPUT, $USER;
        $url = new url('/payment/gateway/transfer/transfers.php');
        $link = \core\output\html_writer::link($url, get_string('mytransfers', 'paygw_transfer'));
        $count = \count(claim::get_by_user($USER->id, claim::OPEN));
        $html = $count
            ? $OUTPUT->notification(get_string('claimsopen', 'paygw_transfer', $count) . ' ' . $link, 'info', false)
            : \core\output\html_writer::div($link, 'mb-3');
        $this->_form->addElement('html', $html);
    }

    /**
     * Return the order object belongs to this payment form.
     * Note: don't use it in case of topping up the wallet.
     * @return order|null
     */
    public function get_order(): ?order {
        return $this->order ?? null;
    }

    /**
     * Dummy stub method - override if you needed to perform some extra validation.
     * If there are errors return array of errors ("fieldname"=>"error message"),
     * otherwise true if ok.
     * Server side rules do not work for uploaded files, implement serverside rules here if needed.
     * @param $data: array of ("fieldname"=>value) of submitted data
     * @param $files: array of uploaded files "element_name"=>tmp_file_path
     */
    public function validation($data, $files) {
        global $DB;
        $errors = parent::validation($data, $files);

        // The submitted value is a string.
        $gateway = (int)($data['gateway'] ?? 0);
        if ($gateway === utils::GATEWAY_WALLET) {
            if (empty($data['sender'])) {
                $errors['sender'] = get_string('sender_required', 'paygw_transfer');
            } else if (!utils::validate_wallet_number($data['sender'])) {
                $errors['sender'] = get_string('sender_invalid', 'paygw_transfer');
            }
        } else if ($gateway === utils::GATEWAY_INSTAPAY) {
            if (static::get_clean_sender($data) === '') {
                $errors['address'] = get_string('address_required', 'paygw_transfer');
            }
        } else {
            $errors['gateway'] = get_string('required');
        }

        if ((float)($data['amount'] ?? 0) <= 0) {
            $errors['amount'] = get_string('amount_invalid', 'paygw_transfer');
        }

        if ($data['day'] > time()) {
            $errors['day'] = get_string('nofuture', 'paygw_transfer');
        }

        if ($remain = static::is_blocked_try()) {
            $errors['submit'] = $remain;
        }

        if (!empty($errors)) {
            return $errors;
        }

        if ($this->get_order()?->is_success()) {
            return ['submit' => get_string('orderalreadypaid', 'paygw_transfer')];
        }

        if ($order = $this->get_order()) {
            $cost = $order->get_cost();
            if ($data['amount'] < $cost - 1) {
                $a = ['amount' => $data['amount'], 'cost' => $cost];
                return ['amount' => get_string('insufficentamount', 'paygw_transfer', $a)];
            }
        }

        $valid = $this->validate_data($data);
        if ($valid !== true) {
            // Wrong data, the tries are limited to prevent guessing.
            static::add_try();
        } else if (\count($this->get_usable_records($data)) !== 1 || $this->is_disputed((object)$data)) {
            $valid = $this->validate_claim($data);
        }

        if ($valid !== true) {
            $errors['sender'] =
            $errors['address'] =
            $errors['amount'] =
            $errors['day'] = $valid;
        }
        return $errors;
    }

    /**
     * Validate that the submitted data does not belong to a transfer that cannot be used.
     * If there is no message with this data yet it is valid too, the user will wait for it.
     * @param array|stdClass $data
     * @return true|string true if valid or error string.
     */
    public function validate_data(array|stdClass $data): true|string {
        if ($this->get_usable_records($data)) {
            return true;
        }

        $error = '';
        foreach (static::get_message_records($data, false) as $record) {
            $message = new message($record->id);
            if ($message->is_done()) {
                return get_string('usedbefore', 'paygw_transfer');
            }
            $error = $message->is_expired() ? 'messageexpired' : 'otheraccount';
        }
        if ($error !== '') {
            return get_string($error, 'paygw_transfer');
        }

        $expiry = message::get_expiry();
        if ($expiry && (int)((object)$data)->day < time() - $expiry - DAYSECS) {
            // Too old to wait for it.
            return get_string('nomatchdata', 'paygw_transfer');
        }

        return true;
    }

    /**
     * Check that the user can wait for one more message.
     * @param array|stdClass $data
     * @return true|string true if valid or error string.
     */
    protected function validate_claim(array|stdClass $data): true|string {
        global $USER;
        if (isguestuser()) {
            return get_string('noguest', 'error');
        }

        $data = (object)$data;
        $claims = claim::get_by_user($USER->id, claim::OPEN);
        foreach ($claims as $claim) {
            if ($claim->sender === static::get_clean_sender($data) && abs($claim->amount - (float)$data->amount) < 0.01
                    && (int)$claim->day === (int)$data->day && (int)$claim->orderid === (int)$this->get_order()?->get_id()) {
                return get_string('claimexists', 'paygw_transfer');
            }
        }

        return \count($claims) < claim::MAX_OPEN ? true : get_string('claimstoomany', 'paygw_transfer', claim::MAX_OPEN);
    }

    /**
     * Get the messages that can pay with this data.
     * @param array|stdClass $data
     * @return array
     */
    protected function get_usable_records(array|stdClass $data): array {
        return static::get_message_records($data, true, $this->get_account_id());
    }

    /**
     * Get the messages records that matches the submitted data.
     * @param array|stdClass $data
     * @param bool $undoneonly only the transfers that are not used and not expired.
     * @param int|null $accountid only the transfers that can pay to this account.
     * @return array
     */
    public static function get_message_records(array|stdClass $data, bool $undoneonly = true, ?int $accountid = null) {
        $data = (object)$data;
        $sender = static::get_clean_sender($data);
        if ($sender === '') {
            // Never search without a sender, this may find the transfer of another user.
            return [];
        }
        return message::get_message_records($data->amount, $sender, $data->day, $undoneonly, accountid: $accountid);
    }

    /**
     * Get the sender of the selected gateway in the same form as in the stored messages.
     * @param array|stdClass $data
     * @return string empty if missing or not valid.
     */
    protected static function get_clean_sender(array|stdClass $data): string {
        $data = (object)$data;
        if ((int)($data->gateway ?? 0) === utils::GATEWAY_WALLET) {
            return utils::clean_wallet_number((string)($data->sender ?? ''));
        }

        return utils::clean_instapay_account(trim((string)($data->address ?? '')));
    }

    /**
     * Check if self-crediting is blocked due to multiple tries or not.
     * @return bool|string false if not blocked, or error string.
     */
    public static function is_blocked_try(): false|string {
        global $USER, $DB;
        $limit = get_config('paygw_transfer', 'limitbetween');

        if (empty($limit)) {
            return false;
        }

        $max = max(1, (int)(get_config('paygw_transfer', 'maxtries') ?: 1));
        $tries = $DB->get_records_select(
            'paygw_transfer_tries',
            'userid = :userid AND timecreated > :from',
            ['userid' => $USER->id, 'from' => time() - $limit],
            'timecreated DESC, id DESC',
            '*',
            0,
            $max
        );

        if (\count($tries) >= $max) {
            // Wait until the oldest one of them is not counted.
            $try = end($tries);
            if (time() - $try->timecreated < $limit) {
                $remain = $limit + $try->timecreated - time();
                $hours = (int)($remain / HOURSECS);
                $min   = (int)(($remain % HOURSECS) / MINSECS);
                $sec   = (($remain % HOURSECS) % MINSECS);
                return get_string('cannotusenow', 'paygw_transfer', ['hours' => $hours, 'min' => $min, 'sec' => $sec]);
            }
        }

        return false;
    }

    /**
     * Register a try.
     * @return void
     */
    public static function add_try() {
        global $DB, $USER;
        // First clean old tries.
        $limit = (int)get_config('paygw_transfer', 'limitbetween');
        $DB->delete_records_select('paygw_transfer_tries', 'userid = :userid AND timecreated <= :time',
                                   ['userid' => $USER->id, 'time' => time() - $limit]);
        $DB->insert_record('paygw_transfer_tries', ['userid' => $USER->id, 'timecreated' => time()]);
    }

    /**
     * Process the payment.
     * @throws coding_exception
     * @return void
     */
    public function process() {
        global $USER;
        if (!$data = $this->get_data()) {
            return;
        }
        $records = $this->get_usable_records($data);

        if (\count($records) !== 1) {
            $this->process_claim($data, $records ? 'multiple' : '');
            return;
        }
        if ($this->is_disputed($data)) {
            // Another user is waiting for the same transfer, the staff decides.
            $this->process_claim($data, 'disputed');
            return;
        }

        // A transfer pays once, even if it is submitted from two devices at the same time.
        $messageid = array_pop($records)->id;
        if (sync::get_sites()) {
            // It may be used in another site that did not tell this one yet.
            $this->process_with_sites($data, (int)$messageid);
            return;
        }

        [$msg, $redirect] = message::use_once($messageid, function(message $message) use ($data, $USER) {
            $result = $this->use_message($message, $data);
            // Paying the order has changed it already.
            $message->reload();
            $message->completed(subject: "Added by " . fullname($USER));
            return $result;
        });

        $message = new message($messageid);
        static::save_sender($message->sender);

        $this->cancel_same_claims($message, $data);

        if (!PHPUNIT_TEST) {
            redirect($redirect, $msg, null, 'success');
        }
    }

    /**
     * Cancel what the user asked for before the message came.
     * @param message $message the used message.
     * @param stdClass $data the submitted data.
     * @return void
     */
    private function cancel_same_claims(message $message, stdClass $data): void {
        global $USER;
        $same = ['sender' => $message->sender, 'amount' => $message->get_amount(), 'day' => $data->day];
        claim::cancel_all(claim::get_by_user($USER->id, [claim::WAITING, claim::REVIEW], $same));
        if ($order = $this->get_order()) {
            claim::cancel_for_order($order->get_id());
        }
    }

    /**
     * Use a message after asking the other sites, so the same transfer does not pay in two of them.
     * @param stdClass $data the submitted data.
     * @param int $messageid
     * @return void
     */
    private function process_with_sites(stdClass $data, int $messageid): void {
        $claim = $this->create_claim($data);
        $claim->process_with_message($messageid);

        $redirect = new url('/payment/gateway/transfer/transfers.php');
        $type = 'info';
        if ($claim->status === claim::COMPLETED) {
            $this->cancel_same_claims(new message($messageid), $data);
            $redirect = $this->get_order()?->get_redirect_url() ?? new url($data->return);
            $type = 'success';
        }

        if (!PHPUNIT_TEST) {
            redirect($redirect, get_string("claimsaved_{$claim->status}", 'paygw_transfer'), null, $type);
        }
    }

    /**
     * Save the submitted data as a claim.
     * @param stdClass $data
     * @param string $reason why it needs a review, empty to wait for the message.
     * @return claim
     */
    private function create_claim(stdClass $data, string $reason = ''): claim {
        global $USER;
        return claim::create((object)[
            'userid'   => $USER->id,
            'type'     => $this->usetype,
            'orderid'  => $this->get_order()?->get_id(),
            'category' => $data->category ?? 0,
            'gateway'  => $data->gateway,
            'sender'   => static::get_clean_sender($data),
            'amount'   => $data->amount,
            'day'      => $data->day,
        ], $reason);
    }

    /**
     * If another user asked for the same transfer and is not answered yet.
     * @param stdClass $data the submitted data.
     * @return bool
     */
    private function is_disputed(stdClass $data): bool {
        global $USER;
        return claim::is_asked_by_others(static::get_clean_sender($data), (float)$data->amount, (int)$USER->id);
    }

    /**
     * Save the data to be completed when the message comes, or to be reviewed.
     * @param stdClass $data the submitted data.
     * @param string $reason why it needs a review, empty to wait for the message.
     * @return void
     */
    private function process_claim(stdClass $data, string $reason): void {
        if ($reason === '' && ($valid = $this->validate_data($data)) !== true) {
            // Used by another request after the validation of the form.
            throw new moodle_exception('usedbefore', 'paygw_transfer', '', null, $valid);
        }

        // Counted as a try, this is a way of guessing too.
        static::add_try();
        $claim = $this->create_claim($data, $reason);

        // The message may have come after the first search.
        $claim->process();

        if (!PHPUNIT_TEST) {
            $msg = get_string("claimsaved_{$claim->status}", 'paygw_transfer');
            redirect(new url('/payment/gateway/transfer/transfers.php'), $msg, null, 'info');
        }
    }

    /**
     * Pay the order or top up the wallet with a transfer. Must be called from process() only, inside message::use_once().
     * @param message $message
     * @param stdClass $data the submitted data.
     * @return array the text to display and where to go next.
     */
    private function use_message(message $message, stdClass $data): array {
        $msg = '';
        $redirect = null;

        switch ($this->usetype) {
            case self::PAYMENT:
                $order = new order($data->orderid);
                $order->set_messageid($message->id, false);
                if (!$order->payment_complete()) {
                    // The transfer stays unused.
                    throw new moodle_exception('orderalreadypaid', 'paygw_transfer');
                }
                $msg = get_string('payment_successful', 'paygw_transfer');
                $redirect = $order->get_redirect_url();
                break;
            case self::WALLET:
                $op = new \enrol_wallet\local\wallet\balance_op(0, optional_param('category', 0, PARAM_INT));
                $balancebefore = $op->get_valid_balance();
                $op->credit($message->get_amount(), $op::C_VC, 0, get_string('topup_desc', 'paygw_transfer'));
                $balanceafter = $op->get_valid_balance();

                $a = [
                    'amount' => $message->get_amount(),
                    'before' => $balancebefore,
                    'after'  => $balanceafter,
                    'credit' => $balanceafter - $balancebefore, // In case of conditional discount
                                                                // this may be different than the amount received.
                ];
                $msg = get_string('creditsuccess', 'paygw_transfer', $a);
                $redirect = new url($data->return);
                break;
            default:
                break; // Already thrown error in the definition.
        }

        return [$msg, $redirect];
    }

    /**
     * Save the sender data if it frequently used by the same user.
     * @param string $sender
     * @param int $userid
     * @param bool $modify Modify existence sender or add a new one.
     * @param int $minimum Minimum existence message to save this one, use 0 or -1 for forcing.
     * @return void
     */
    public static function save_sender(string $sender, int $userid = 0, bool $modify = false, $minimum = 3) {
        global $DB, $USER;
        if (!$userid) {
            $userid = $USER->id;
        }

        // Check if this sender is used by another user.
        $select = "sender = :sender AND receiverid > 0 AND receiverid <> :userid";
        $params = ['sender' => $sender, 'userid' => $userid];
        $notvalid1 = $DB->record_exists_select(webhook::MESSAGES_TABLE, $select, $params);

        // Check if the sender is already saved for another user.
        $select = "sender = :sender AND userid != :userid";
        $notvalid2 = $DB->record_exists_select(webhook::SAVED_TABLE, $select, $params);

        $valid = !$notvalid1 && !$notvalid2;
        if ($valid
            && ($smss = $DB->get_records(webhook::MESSAGES_TABLE, ['receiverid' => $userid, 'sender' => $sender]))
            && \count($smss) >= $minimum
            ) {
            if ($modify && $oldrecord = $DB->get_record(webhook::SAVED_TABLE, ['userid' => $userid])) {
                $oldrecord->sender = $sender;
                $oldrecord->timemodified = time();
                $DB->update_record(webhook::SAVED_TABLE, $oldrecord);
            } else if ($oldrecord = $DB->get_record(webhook::SAVED_TABLE, ['userid' => $userid, 'sender' => $sender])) {
                // Record with the same sender already existed.
                return;
            } else {
                $newrecord = new stdClass;
                $newrecord->sender = $sender;
                $newrecord->timemodified = time();
                $newrecord->timecreated = time();
                $newrecord->userid = $userid;
                $DB->insert_record(webhook::SAVED_TABLE, $newrecord);
            }
        }
    }
}

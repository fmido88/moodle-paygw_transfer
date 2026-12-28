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

namespace paygw_transfer\form;

use context_course;
use paygw_transfer\local\claims\claim;
use paygw_transfer\local\messages\message;
use paygw_transfer\local\order\order;
use paygw_transfer\local\utils\utils;
use paygw_transfer\local\webhook\webhook;
use paygw_transfer_generator;

/**
 * Tests of the credit form submitted the same way as a browser does, all values are strings.
 *
 * @package    paygw_transfer
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_transfer\form\credit
 */
#[\PHPUnit\Framework\Attributes\CoversClass(credit::class)]
final class credit_submit_test extends \advanced_testcase {
    /**
     * The plugin generator.
     * @var paygw_transfer_generator
     */
    protected paygw_transfer_generator $generator;

    /**
     * The user who submits the form.
     * @var \stdClass
     */
    protected \stdClass $user;

    /**
     * Set up.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
        // The notifications of a disabled plugin are not sent.
        \core\plugininfo\paygw::enable_plugin('transfer', 1);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('paygw_transfer');
        // Only the rate limit tests set a limit.
        set_config('limitbetween', 0, 'paygw_transfer');
        $this->user = $this->getDataGenerator()->create_user();
        $this->setUser($this->user);
    }

    /**
     * Submit the form.
     * @param array $data the submitted values.
     * @param int $time the time of the transfer.
     * @param int|null $orderid the order to pay, null to top up the wallet.
     * @return credit
     */
    private function submit(array $data, int $time, ?int $orderid = null): credit {
        $date = usergetdate($time);
        $data += [
            'day' => ['day' => (string)$date['mday'], 'month' => (string)$date['mon'], 'year' => (string)$date['year']],
        ];

        if ($orderid) {
            $data['orderid'] = (string)$orderid;
            $customdata = ['type' => credit::PAYMENT, 'orderid' => $orderid];
        } else {
            $data += ['return' => '/testreturn', 'category' => '0'];
            $customdata = ['type' => credit::WALLET];
        }

        credit::mock_submit($data);
        return new credit(null, $customdata);
    }

    /**
     * Get the error of a form element after validation.
     * @param credit $form
     * @param string $element
     * @return string empty if no error.
     */
    private function get_error(credit $form, string $element): string {
        $property = new \ReflectionProperty(\moodleform::class, '_form');
        return (string)$property->getValue($form)->getElementError($element);
    }

    /**
     * Count the recorded wrong tries of the current user.
     * @return int
     */
    private function count_tries(): int {
        global $DB;
        return $DB->count_records('paygw_transfer_tries', ['userid' => $this->user->id]);
    }

    /**
     * Submitted data without a valid sender.
     * @return array
     */
    public static function invalid_sender_provider(): array {
        return [
            'blank wallet sender' => ['1', 'sender', '', '01012345678', 'sender', 'sender_required'],
            'wallet sender of symbols only' => ['1', 'sender', '!!!', '01012345678', 'sender', 'sender_required'],
            'junk wallet sender' => ['1', 'sender', 'abc', '01012345678', 'sender', 'sender_invalid'],
            'short wallet sender' => ['1', 'sender', '0101234', '01012345678', 'sender', 'sender_invalid'],
            'blank instapay address' => ['2', 'address', '', 'some.user', 'address', 'address_required'],
            'junk instapay address' => ['2', 'address', '***', 'some.user', 'address', 'address_required'],
            'instapay suffix only' => ['2', 'address', '@instapay', 'some.user', 'address', 'address_required'],
        ];
    }

    /**
     * A missing or junk sender never matches the transfer of another one.
     *
     * @dataProvider invalid_sender_provider
     * @param string $gateway
     * @param string $field
     * @param string $value
     * @param string $messagesender
     * @param string $errorelement
     * @param string $errorstring
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_sender_provider')]
    public function test_invalid_sender_refused(
        string $gateway,
        string $field,
        string $value,
        string $messagesender,
        string $errorelement,
        string $errorstring
    ): void {
        $time = time();
        $msgid = $this->generator->create_message(100.0, $messagesender, $time);

        $form = $this->submit(['gateway' => $gateway, $field => $value, 'amount' => '100'], $time);

        $this->assertFalse($form->is_validated());
        $this->assertNull($form->get_data());
        $this->assertSame(get_string($errorstring, 'paygw_transfer'), $this->get_error($form, $errorelement));
        $this->assertFalse((new message($msgid))->is_done());
        $this->assertSame(0, $this->count_tries());
    }

    /**
     * Amounts that are not accepted.
     * @return array
     */
    public static function invalid_amount_provider(): array {
        return [
            'zero' => ['0', 0.0],
            'negative' => ['-5', -5.0],
        ];
    }

    /**
     * Zero and negative amounts are refused even if a stored message has the same amount.
     *
     * @dataProvider invalid_amount_provider
     * @param string $submitted
     * @param float $amount
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_amount_provider')]
    public function test_invalid_amount_refused(string $submitted, float $amount): void {
        $time = time();
        $msgid = $this->generator->create_message($amount, '01012345678', $time);

        $form = $this->submit(['gateway' => '1', 'sender' => '01012345678', 'amount' => $submitted], $time);

        $this->assertNull($form->get_data());
        $this->assertSame(get_string('amount_invalid', 'paygw_transfer'), $this->get_error($form, 'amount'));
        $this->assertFalse((new message($msgid))->is_done());
    }

    /**
     * Correct data is accepted and records no try.
     */
    public function test_correct_data_records_no_try(): void {
        $time = time();
        $this->generator->create_message(100.0, '01012345678', $time);

        $form = $this->submit(['gateway' => '1', 'sender' => '01012345678', 'amount' => '100'], $time);

        $data = $form->get_data();
        $this->assertNotNull($data);
        $this->assertEquals(100.0, $data->amount);
        $this->assertSame(0, $this->count_tries());
    }

    /**
     * The payer may type the wallet number with the country code.
     */
    public function test_wallet_sender_with_country_code(): void {
        $time = time();
        $this->generator->create_message(100.0, '01012345678', $time);

        $form = $this->submit(['gateway' => '1', 'sender' => '+201012345678', 'amount' => '100'], $time);

        $this->assertNotNull($form->get_data(), $this->get_error($form, 'sender') . $this->get_error($form, 'amount'));
        $this->assertSame(0, $this->count_tries());
    }

    /**
     * Data when both the wallet sender and the InstaPay address are filled.
     * @return array
     */
    public static function both_senders_provider(): array {
        return [
            'wallet, correct sender' => ['1', '01012345678', 'nobody', true],
            'wallet, only the address matches' => ['1', '01099999999', 'some.user', false],
            'instapay, correct address' => ['2', '01099999999', 'some.user', true],
            'instapay, only the sender matches' => ['2', '01012345678', 'nobody', false],
        ];
    }

    /**
     * Only the sender of the selected gateway is used.
     *
     * @dataProvider both_senders_provider
     * @param string $gateway
     * @param string $sender
     * @param string $address
     * @param bool $valid
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('both_senders_provider')]
    public function test_only_selected_gateway_sender_used(string $gateway, string $sender, string $address, bool $valid): void {
        if ($valid && !class_exists(\enrol_wallet\local\wallet\balance_op::class)) {
            $this->markTestSkipped('Needs enrol_wallet.');
        }

        $time = time();
        $this->generator->create_message(100.0, '01012345678', $time);
        $this->generator->create_message(100.0, 'some.user', $time);

        $form = $this->submit(['gateway' => $gateway, 'sender' => $sender, 'address' => $address, 'amount' => '100'], $time);

        $this->assertTrue($form->is_validated());
        $form->process();

        $claims = claim::get_by_user($this->user->id);
        if ($valid) {
            $this->assertCount(0, $claims);
            $used = array_filter(message::get_messages(100.0, null, null, false), fn($m) => $m->is_done());
            $this->assertCount(1, $used);
        } else {
            // Nothing matches the sender of the selected gateway, the user waits for it.
            $this->assertCount(1, $claims);
            $claim = reset($claims);
            $this->assertSame(claim::WAITING, $claim->status);
            $this->assertSame($gateway === '1' ? $sender : $address, $claim->sender);
            $this->assertCount(2, message::get_messages(100.0));
        }
    }

    /**
     * Ways of writing the same InstaPay address.
     * @return array
     */
    public static function instapay_address_provider(): array {
        return [
            'uppercase' => ['SOME.User'],
            'with suffix' => ['some.user@instapay'],
            'mixed case suffix' => ['Some.User@InstaPay'],
            'spaces around' => ['  some.user  '],
            'full domain' => ['some.user@instapay.com'],
            'spaces and upper case domain' => ['SOME.USER @InstaPay '],
        ];
    }

    /**
     * The InstaPay address matches whatever the case and with the suffix.
     *
     * @dataProvider instapay_address_provider
     * @param string $address
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('instapay_address_provider')]
    public function test_instapay_address_formats(string $address): void {
        $time = time();
        $this->generator->create_message(100.0, 'some.user', $time);

        $form = $this->submit(['gateway' => '2', 'address' => $address, 'amount' => '100'], $time);

        $this->assertNotNull($form->get_data());
    }

    /**
     * Wrong data records a try, and after the allowed number the next one is blocked until the limit passes.
     */
    public function test_wrong_data_blocks_after_max_tries(): void {
        global $DB;
        set_config('limitbetween', HOURSECS, 'paygw_transfer');
        set_config('maxtries', 3, 'paygw_transfer');
        $time = time();
        $this->generator->create_message(101.0, '01012345678', $time, true);
        $msgid = $this->generator->create_message(100.0, '01012345678', $time);
        $correct = ['gateway' => '1', 'sender' => '01012345678', 'amount' => '100'];
        $used = ['gateway' => '1', 'sender' => '01012345678', 'amount' => '101'];

        for ($i = 1; $i <= 3; $i++) {
            $wrong = $this->submit($used, $time);
            $this->assertNull($wrong->get_data());
            $this->assertSame(get_string('usedbefore', 'paygw_transfer'), $this->get_error($wrong, 'amount'));
            $this->assertSame($i, $this->count_tries());
        }

        $blocked = $this->submit($correct, $time);
        $this->assertNull($blocked->get_data());
        $this->assertNotSame('', $this->get_error($blocked, 'submit'));
        $this->assertSame(3, $this->count_tries());
        $this->assertFalse((new message($msgid))->is_done());

        // A try outside of the window is not counted.
        $oldest = $DB->get_records('paygw_transfer_tries', ['userid' => $this->user->id], 'id', 'id', 0, 1);
        $DB->set_field('paygw_transfer_tries', 'timecreated', time() - HOURSECS - 1, ['id' => key($oldest)]);
        $this->assertNotNull($this->submit($correct, $time)->get_data());
    }

    /**
     * Without the setting a single wrong try blocks.
     */
    public function test_single_try_if_max_not_set(): void {
        set_config('limitbetween', HOURSECS, 'paygw_transfer');
        unset_config('maxtries', 'paygw_transfer');
        $this->assertFalse(credit::is_blocked_try());

        credit::add_try();

        $this->assertIsString(credit::is_blocked_try());
    }

    /**
     * Waiting for a message that is not received yet counts as a try.
     */
    public function test_waiting_counts_as_try(): void {
        $form = $this->submit(['gateway' => '1', 'sender' => '01012345678', 'amount' => '100'], time());
        $form->process();

        $this->assertSame(1, $this->count_tries());
        $this->assertCount(1, claim::get_by_user($this->user->id, [claim::WAITING]));
    }

    /**
     * Paying an order with a transfer from end to end.
     */
    public function test_payment_end_to_end(): void {
        global $DB;
        $time = time();
        $orderid = $this->generator->create_order();
        $itemid = (new order($orderid))->get_itemid();
        $courseid = $DB->get_field('enrol', 'courseid', ['id' => $itemid], MUST_EXIST);
        $msgid = $this->generator->create_message(250.0, '01012345678', $time);

        $form = $this->submit(['gateway' => '1', 'sender' => '01012345678', 'amount' => '250'], $time, $orderid);
        $this->assertNotNull($form->get_data());
        $form->process();

        $order = new order($orderid);
        $this->assertTrue($order->is_success());
        $this->assertEquals($msgid, $order->get_messageid());

        $payment = $DB->get_record('payments', ['gateway' => 'transfer'], '*', MUST_EXIST);
        $this->assertEquals($order->get_paymentid(), $payment->id);
        $this->assertEquals($this->user->id, $payment->userid);
        $this->assertEquals($itemid, $payment->itemid);
        $this->assertEquals(250.0, $payment->amount);

        $this->assertTrue(is_enrolled(context_course::instance($courseid), $this->user));

        $message = new message($msgid);
        $this->assertTrue($message->is_done());
        $this->assertEquals($this->user->id, $message->receiverid);
    }

    /**
     * Paying an order tells that the transfer is used only once.
     */
    public function test_payment_used_event_once(): void {
        $time = time();
        $orderid = $this->generator->create_order();
        $this->generator->create_message(250.0, '01012345678', $time);
        $form = $this->submit(['gateway' => '1', 'sender' => '01012345678', 'amount' => '250'], $time, $orderid);

        $sink = $this->redirectEvents();
        $form->process();
        $events = array_filter(
            $sink->get_events(),
            fn($event) => $event instanceof \paygw_transfer\event\message_used
        );
        $this->assertCount(1, $events);
    }

    /**
     * A received transfer that another user is waiting for is not given to the first one who submits it.
     */
    public function test_transfer_asked_by_another_user_needs_review(): void {
        global $DB;
        $time = time();
        $first = $this->getDataGenerator()->create_user();
        $this->setUser($first);
        $this->submit(['gateway' => '1', 'sender' => '01012345678', 'amount' => '100'], $time)->process();

        // The message is received but the task that completes the claims did not run yet.
        $msgid = $this->generator->create_message(100.0, '01012345678', $time);

        $this->setUser($this->user);
        $this->submit(['gateway' => '1', 'sender' => '01012345678', 'amount' => '100'], $time)->process();

        $this->assertFalse((new message($msgid))->is_done());
        $claim = $DB->get_record('paygw_transfer_claims', ['userid' => $this->user->id], '*', MUST_EXIST);
        $this->assertSame('review', $claim->status);
        $this->assertSame('disputed', $claim->reason);
    }

    /**
     * A transfer lower than the price does not pay the order.
     */
    public function test_payment_amount_too_low(): void {
        global $DB;
        $time = time();
        $orderid = $this->generator->create_order();
        $msgid = $this->generator->create_message(100.0, '01012345678', $time);

        $form = $this->submit(['gateway' => '1', 'sender' => '01012345678', 'amount' => '100'], $time, $orderid);
        $this->assertNull($form->get_data());
        $form->process();

        $expected = get_string('insufficentamount', 'paygw_transfer', ['amount' => 100.0, 'cost' => 250.0]);
        $this->assertSame($expected, $this->get_error($form, 'amount'));
        $this->assertFalse((new order($orderid))->is_success());
        $this->assertFalse((new message($msgid))->is_done());
        $this->assertSame(0, $DB->count_records('payments'));
        // An insufficient amount is not a try.
        $this->assertSame(0, $this->count_tries());
    }

    /**
     * An already paid order does not use another transfer.
     */
    public function test_payment_of_paid_order_refused(): void {
        global $DB;
        $time = time();
        $orderid = $this->generator->create_order();
        $data = ['gateway' => '1', 'sender' => '01012345678', 'amount' => '250'];

        $this->generator->create_message(250.0, '01012345678', $time);
        $first = $this->submit($data, $time, $orderid);
        $first->process();
        $this->assertTrue((new order($orderid))->is_success());

        $second = $this->generator->create_message(250.0, '01012345678', $time);
        $form = $this->submit($data, $time, $orderid);
        $this->assertNull($form->get_data());
        $form->process();

        $this->assertSame(get_string('orderalreadypaid', 'paygw_transfer'), $this->get_error($form, 'submit'));
        $this->assertFalse((new message($second))->is_done());
        $this->assertSame(1, $DB->count_records('payments'));
        $this->assertSame(0, $this->count_tries());
    }

    /**
     * Create messages received by a user.
     * @param int $number
     * @param int $userid
     * @param string $sender
     */
    private function create_received_messages(int $number, int $userid, string $sender): void {
        global $DB;
        for ($i = 0; $i < $number; $i++) {
            $id = $this->generator->create_message(100.0 + $i, $sender, null, true);
            $DB->set_field(webhook::MESSAGES_TABLE, 'receiverid', $userid, ['id' => $id]);
        }
    }

    /**
     * A sender is saved after three transfers to the same user.
     */
    public function test_save_sender_after_three_messages(): void {
        global $DB;
        $sender = utils::clean_wallet_number('01012345678');

        $this->create_received_messages(2, $this->user->id, $sender);
        credit::save_sender($sender);
        $this->assertSame(0, $DB->count_records(webhook::SAVED_TABLE));

        $this->create_received_messages(1, $this->user->id, $sender);
        credit::save_sender($sender);
        credit::save_sender($sender);

        $saved = $DB->get_record(webhook::SAVED_TABLE, [], '*', MUST_EXIST);
        $this->assertEquals($this->user->id, $saved->userid);
        $this->assertSame($sender, $saved->sender);
    }

    /**
     * A sender that sent to another user is not saved.
     */
    public function test_save_sender_shared_with_another_user(): void {
        global $DB;
        $other = $this->getDataGenerator()->create_user();
        $this->create_received_messages(1, $other->id, '01012345678');
        $this->create_received_messages(3, $this->user->id, '01012345678');

        credit::save_sender('01012345678');

        $this->assertSame(0, $DB->count_records(webhook::SAVED_TABLE));
    }

    /**
     * Answers of another site.
     * @return array the response, the status of the claim, the balance and the output.
     */
    public static function other_site_provider(): array {
        return [
            'not used there'  => ['{"status":"done"}', claim::COMPLETED, 100],
            'not received there' => ['{"status":"notfound"}', claim::COMPLETED, 100],
            'used there before'  => ['{"status":"usedbefore"}', claim::REVIEW, 0],
            'no answer'          => ['', claim::COMPLETED, 100],
        ];
    }

    /**
     * The other sites are asked before a received transfer pays, not only told later.
     *
     * @dataProvider other_site_provider
     * @param string $response
     * @param string $status
     * @param int $balance
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('other_site_provider')]
    public function test_received_transfer_asks_other_sites(string $response, string $status, int $balance): void {
        if (!class_exists(\enrol_wallet\local\wallet\balance_op::class)) {
            $this->markTestSkipped('Needs enrol_wallet.');
        }
        $time = time();
        $msgid = $this->generator->create_message(100.0, '01012345678', $time);
        set_config('othersites', 'https://a.example.com abc123', 'paygw_transfer');
        \curl::mock_response($response);
        if ($response === '') {
            $this->expectOutputRegex('/a\.example\.com/');
        }

        $this->submit(['gateway' => '1', 'sender' => '01012345678', 'amount' => '100'], $time)->process();

        $claims = claim::get_by_user($this->user->id);
        $this->assertCount(1, $claims);
        $claim = reset($claims);
        $this->assertSame($status, $claim->status);
        $this->assertSame($status === claim::REVIEW ? 'othersite' : null, $claim->reason);
        $this->assertEquals($msgid, $claim->messageid);
        $this->assertTrue((new message($msgid))->is_done());
        $this->assertEquals($balance, (new \enrol_wallet\local\wallet\balance_op($this->user->id))->get_valid_balance());
        // It is not a wrong try.
        $this->assertSame(0, $this->count_tries());
    }
}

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

use context_system;
use core\exception\moodle_exception;
use paygw_transfer\form\credit;
use paygw_transfer\local\messages\message;
use paygw_transfer\local\order\order;
use paygw_transfer\local\webhook\testing;
use paygw_transfer\task\process_message;
use paygw_transfer_generator;

/**
 * Tests of the transfers that users told about before their messages, or that need a review.
 *
 * @package    paygw_transfer
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_transfer\local\claims\claim
 */
#[\PHPUnit\Framework\Attributes\CoversClass(claim::class)]
final class claim_test extends \advanced_testcase {
    /** The sender of the transfers. */
    private const SENDER = '01012345678';

    /**
     * The plugin generator.
     * @var paygw_transfer_generator
     */
    protected paygw_transfer_generator $generator;

    /**
     * The user who claims.
     * @var \stdClass
     */
    protected \stdClass $user;

    /**
     * The sent notifications.
     * @var \phpunit_message_sink
     */
    protected \phpunit_message_sink $sink;

    /**
     * The amounts that were written by a credit which failed later.
     * @var float[]
     */
    protected static array $written = [];

    /**
     * Set up.
     */
    public function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/filelib.php');
        $this->resetAfterTest(true);
        // The notifications of a disabled plugin are not sent.
        \core\plugininfo\paygw::enable_plugin('transfer', 1);
        // Notifications are sent only outside of a transaction.
        $this->preventResetByRollback();
        $this->sink = $this->redirectMessages();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('paygw_transfer');
        set_config('limitbetween', 0, 'paygw_transfer');
        set_config('secret', '', 'paygw_transfer');
        set_config('othersites', '', 'paygw_transfer');
        $this->user = $this->getDataGenerator()->create_user();
        $this->setUser($this->user);
        $_POST = [];
    }

    /**
     * Tear down.
     */
    public function tearDown(): void {
        $_POST = [];
        \core\event\manager::phpunit_reset();
        parent::tearDown();
    }

    /**
     * Submit the credit form and process it.
     * @param int|null $orderid null to top up the wallet.
     * @param float $amount
     * @return credit
     */
    private function submit(?int $orderid, float $amount): credit {
        $date = usergetdate(time());
        $data = [
            'gateway' => '1',
            'sender'  => self::SENDER,
            'amount'  => (string)$amount,
            'day'     => ['day' => (string)$date['mday'], 'month' => (string)$date['mon'], 'year' => (string)$date['year']],
        ];
        if ($orderid) {
            $data['orderid'] = (string)$orderid;
            $customdata = ['type' => credit::PAYMENT, 'orderid' => $orderid];
        } else {
            $data += ['return' => '/testreturn', 'category' => '0'];
            $customdata = ['type' => credit::WALLET];
        }

        credit::mock_submit($data);
        $form = new credit(null, $customdata);
        $form->process();
        $_POST = [];

        return $form;
    }

    /**
     * Get the errors of a submitted form.
     * @param credit $form
     * @return string
     */
    private function get_error(credit $form): string {
        $property = new \ReflectionProperty(\moodleform::class, '_form');
        return (string)$property->getValue($form)->getElementError('sender');
    }

    /**
     * Receive a message through the endpoint as a guest, then run the task.
     * @param float $amount
     * @param string $reference
     */
    private function receive_sms(float $amount, string $reference = '100000000001'): void {
        global $USER;
        $current = $USER;
        $_POST = [];
        $this->setUser(null);

        $sms = testing::mock_vodafone_cash_message($amount, self::SENDER, reference: $reference, temp: 'ar');
        $response = testing::mock_receiving_message($sms);
        $this->assertEquals(200, $response['info']['http_code'], $response['error']);

        $this->runAdhocTasks(process_message::class);
        $this->setUser($current);
    }

    /**
     * Create a claim as the form does when no message is found.
     * @param int|null $orderid null for a wallet claim.
     * @param float $amount
     * @param int|null $userid
     * @return claim
     */
    private function create_claim(?int $orderid, float $amount = 250.0, ?int $userid = null): claim {
        return claim::create((object)[
            'userid'   => $userid ?? $this->user->id,
            'type'     => $orderid ? credit::PAYMENT : credit::WALLET,
            'orderid'  => $orderid,
            'category' => 0,
            'gateway'  => 1,
            'sender'   => self::SENDER,
            'amount'   => $amount,
            'day'      => usergetmidnight(time()),
        ]);
    }

    /**
     * Get a fresh copy of a claim.
     * @param claim $claim
     * @return claim
     */
    private function fresh(claim $claim): claim {
        return new claim((int)$claim->id);
    }

    /**
     * Get the only claim of a user.
     * @param int|null $userid
     * @return claim
     */
    private function get_claim(?int $userid = null): claim {
        $claims = claim::get_by_user($userid ?? $this->user->id);
        $this->assertCount(1, $claims);
        return reset($claims);
    }

    /**
     * Count the payments of this gateway.
     * @return int
     */
    private function count_payments(): int {
        global $DB;
        return $DB->count_records('payments', ['gateway' => 'transfer']);
    }

    /**
     * The notifications of this plugin sent to a user.
     * @param int $userid
     * @param string $type the name of the message provider.
     * @return array
     */
    private function notifications(int $userid, string $type): array {
        return array_values(array_filter(
            $this->sink->get_messages(),
            fn($message) => $message->component === 'paygw_transfer' && $message->eventtype === $type
                && $message->useridto == $userid
        ));
    }

    /**
     * Attach a proof to a claim.
     * @param claim $claim
     */
    private function add_proof(claim $claim): void {
        get_file_storage()->create_file_from_string([
            'contextid' => context_system::instance()->id,
            'component' => 'paygw_transfer',
            'filearea'  => claim::FILEAREA,
            'itemid'    => $claim->id,
            'filepath'  => '/',
            'filename'  => 'proof.txt',
        ], 'proof');
    }

    /**
     * Skip the test without the wallet.
     */
    private function require_wallet(): void {
        if (!class_exists(\enrol_wallet\local\wallet\balance_op::class)) {
            $this->markTestSkipped('Needs enrol_wallet.');
        }
    }

    /**
     * Get the wallet balance of the user.
     * @return float
     */
    private function get_balance(): float {
        return (float)(new \enrol_wallet\local\wallet\balance_op($this->user->id))->get_valid_balance();
    }

    /**
     * Count the credit operations of the wallet of the user.
     * @return int
     */
    private function count_credits(): int {
        global $DB;
        return $DB->count_records('enrol_wallet_transactions', ['userid' => $this->user->id, 'type' => 'credit']);
    }

    /**
     * The order is paid once when the message comes after the data.
     */
    public function test_data_before_message_pays_order_once(): void {
        $orderid = $this->generator->create_order();

        $this->submit($orderid, 250);

        $claim = $this->get_claim();
        $this->assertSame(claim::WAITING, $claim->status);
        $this->assertFalse((new order($orderid))->is_success());
        $this->assertSame(0, $this->count_payments());
        global $DB;
        $this->assertSame(1, $DB->count_records('paygw_transfer_tries', ['userid' => $this->user->id]));

        $this->receive_sms(250);

        $claim = $this->fresh($claim);
        $this->assertSame(claim::COMPLETED, $claim->status);
        $this->assertTrue((new order($orderid))->is_success());
        $this->assertSame(1, $this->count_payments());
        $message = new message((int)$claim->messageid);
        $this->assertTrue($message->is_done());
        $this->assertEquals($this->user->id, $message->receiverid);
        $this->assertCount(1, $this->notifications($this->user->id, 'claimclosed'));

        $claim->process();
        $claim->process();
        $this->assertSame(claim::COMPLETED, $this->fresh($claim)->status);
        $this->assertSame(1, $this->count_payments());
        $this->assertCount(1, $this->notifications($this->user->id, 'claimclosed'));
    }

    /**
     * The wallet is topped up once when the message comes after the data.
     */
    public function test_data_before_message_tops_up_wallet_once(): void {
        $this->require_wallet();

        $this->submit(null, 200);

        $claim = $this->get_claim();
        $this->assertSame(claim::WAITING, $claim->status);
        $this->assertEquals(0, $this->get_balance());

        $this->receive_sms(200);

        $claim = $this->fresh($claim);
        $this->assertSame(claim::COMPLETED, $claim->status);
        $this->assertEquals(200, $this->get_balance());
        $this->assertSame(1, $this->count_credits());
        $message = new message((int)$claim->messageid);
        $this->assertTrue($message->is_done());
        $this->assertEquals($this->user->id, $message->receiverid);
        $this->assertCount(1, $this->notifications($this->user->id, 'claimclosed'));

        $claim->process();
        $claim->process();
        $this->assertEquals(200, $this->get_balance());
        $this->assertSame(1, $this->count_credits());
    }

    /**
     * A message received before the form is used directly.
     */
    public function test_message_before_data(): void {
        $orderid = $this->generator->create_order();
        $msgid = $this->generator->create_message(250.0, self::SENDER);

        $this->submit($orderid, 250);

        $this->assertTrue((new order($orderid))->is_success());
        $this->assertTrue((new message($msgid))->is_done());
        $this->assertSame([], claim::get_by_user($this->user->id));
        $this->assertSame(1, $this->count_payments());
    }

    /**
     * The user submits again after the message came and before the task runs: the waiting claim is not paid too.
     */
    public function test_submit_again_after_message_cancels_claim(): void {
        $orderid = $this->generator->create_order();
        $claim = $this->create_claim($orderid);
        $msgid = $this->generator->create_message(250.0, self::SENDER);

        $this->submit($orderid, 250);

        $this->assertSame(claim::CANCELLED, $this->fresh($claim)->status);
        $this->assertTrue((new message($msgid))->is_done());
        $this->assertSame(1, $this->count_payments());
    }

    /**
     * Two users asked for the same transfer, a member of the staff decides.
     */
    public function test_two_users_same_transfer(): void {
        $firstorder = $this->generator->create_order();
        $this->submit($firstorder, 250);
        $first = $this->get_claim();

        $other = $this->getDataGenerator()->create_user();
        $this->setUser($other);
        $secondorder = $this->generator->create_order();
        $this->submit($secondorder, 250);
        $second = $this->get_claim($other->id);

        $this->receive_sms(250);

        foreach ([$first, $second] as $claim) {
            $claim = $this->fresh($claim);
            $this->assertSame(claim::REVIEW, $claim->status);
            $this->assertSame('disputed', $claim->reason);
        }
        $this->assertSame(0, $this->count_payments());
        $this->assertCount(1, message::get_message_records(250.0, self::SENDER));
        $this->assertNotEmpty($this->notifications(get_admin()->id, 'claimreview'));
    }

    /**
     * Ways a sender is known for a user.
     * @return array
     */
    public static function known_sender_provider(): array {
        return [
            'used transfer' => [false],
            'saved sender' => [true],
        ];
    }

    /**
     * The sender of another user is not paid without a review.
     *
     * @dataProvider known_sender_provider
     * @param bool $saved
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('known_sender_provider')]
    public function test_sender_of_another_user(bool $saved): void {
        global $DB;
        $other = $this->getDataGenerator()->create_user();
        if ($saved) {
            $DB->insert_record('paygw_transfer_saved', (object)[
                'userid' => $other->id,
                'sender' => self::SENDER,
                'timecreated' => time(),
                'timemodified' => time(),
            ]);
        } else {
            $used = $this->generator->create_message(50.0, self::SENDER, null, true);
            $DB->set_field(message::TABLE, 'receiverid', $other->id, ['id' => $used]);
        }
        $orderid = $this->generator->create_order();
        $claim = $this->create_claim($orderid);

        $this->receive_sms(250);

        $claim = $this->fresh($claim);
        $this->assertSame(claim::REVIEW, $claim->status);
        $this->assertSame('otheruser', $claim->reason);
        $this->assertFalse((new order($orderid))->is_success());
        $this->assertCount(1, message::get_message_records(250.0, self::SENDER));
    }

    /**
     * Two messages fit the data.
     */
    public function test_multiple_messages(): void {
        $orderid = $this->generator->create_order();
        $first = $this->generator->create_message(250.0, self::SENDER);
        $second = $this->generator->create_message(250.0, self::SENDER);

        $this->submit($orderid, 250);

        $claim = $this->get_claim();
        $this->assertSame(claim::REVIEW, $claim->status);
        $this->assertSame('multiple', $claim->reason);
        $this->assertFalse((new order($orderid))->is_success());
        $this->assertFalse((new message($first))->is_done());
        $this->assertFalse((new message($second))->is_done());
    }

    /**
     * A waiting claim that finds two messages goes to the review.
     */
    public function test_multiple_messages_of_waiting_claim(): void {
        $claim = $this->create_claim($this->generator->create_order());
        $this->generator->create_message(250.0, self::SENDER);
        $this->generator->create_message(250.0, self::SENDER);

        $claim->process();

        $claim = $this->fresh($claim);
        $this->assertSame(claim::REVIEW, $claim->status);
        $this->assertSame('multiple', $claim->reason);
        $this->assertSame(0, $this->count_payments());
    }

    /**
     * Claims whose order cannot be paid with the message.
     * @return array
     */
    public static function order_problem_provider(): array {
        return [
            'amount lower than the cost' => [248.0, false],
            'order paid already' => [250.0, true],
        ];
    }

    /**
     * The message stays unused and the staff decides.
     *
     * @dataProvider order_problem_provider
     * @param float $amount
     * @param bool $paid
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('order_problem_provider')]
    public function test_order_problem(float $amount, bool $paid): void {
        $orderid = $this->generator->create_order();
        $claim = $this->create_claim($orderid, $amount);
        if ($paid) {
            (new order($orderid))->payment_complete();
        }
        $payments = $this->count_payments();

        $this->receive_sms($amount);

        $claim = $this->fresh($claim);
        $this->assertSame(claim::REVIEW, $claim->status);
        $this->assertSame('order', $claim->reason);
        $this->assertSame($payments, $this->count_payments());
        $this->assertCount(1, message::get_message_records($amount, self::SENDER));
    }

    /**
     * A message of another account does not complete the claim.
     */
    public function test_message_of_another_account(): void {
        global $DB;
        $orderid = $this->generator->create_order();
        $claim = $this->create_claim($orderid);
        $msgid = $this->generator->create_message(250.0, self::SENDER);
        $DB->set_field(message::TABLE, 'accountid', (new order($orderid))->get_account_id() + 1, ['id' => $msgid]);

        $claim->process();

        $this->assertSame(claim::WAITING, $this->fresh($claim)->status);
        $this->assertFalse((new message($msgid))->is_done());
        $this->assertSame(0, $this->count_payments());
    }

    /**
     * A message sent before the claimed day does not complete the claim.
     */
    public function test_message_before_claimed_day(): void {
        global $DB;
        $claim = $this->create_claim($this->generator->create_order());
        $msgid = $this->generator->create_message(250.0, self::SENDER);
        $DB->set_field(message::TABLE, 'timesent', usergetmidnight(time()) - HOURSECS, ['id' => $msgid]);

        $claim->process();

        $this->assertSame(claim::WAITING, $this->fresh($claim)->status);
        $this->assertFalse((new message($msgid))->is_done());
    }

    /**
     * A user cannot wait for more than three transfers, or for the same one twice.
     */
    public function test_open_claims_limit(): void {
        $this->submit(null, 10);

        $same = $this->submit(null, 10);
        $this->assertSame(get_string('claimexists', 'paygw_transfer'), $this->get_error($same));

        $this->submit(null, 20);
        $this->submit(null, 30);
        $this->assertCount(3, claim::get_by_user($this->user->id, claim::OPEN));

        $fourth = $this->submit(null, 40);
        $this->assertSame(get_string('claimstoomany', 'paygw_transfer', claim::MAX_OPEN), $this->get_error($fourth));
        $this->assertCount(3, claim::get_by_user($this->user->id));
    }

    /**
     * A guest cannot wait for a transfer.
     */
    public function test_guest_refused(): void {
        global $DB;
        $this->setGuestUser();

        $form = $this->submit(null, 10);

        $this->assertSame(get_string('noguest', 'error'), $this->get_error($form));
        $this->assertSame(0, $DB->count_records(claim::TABLE));
    }

    /**
     * The staff accepts a claim with its message.
     */
    public function test_approve_with_message(): void {
        $orderid = $this->generator->create_order();
        $claim = $this->create_claim($orderid);
        $msgid = $this->generator->create_message(250.0, '01099999999');
        $this->add_proof($claim);
        $this->setAdminUser();

        $claim->approve((int)get_admin()->id, $msgid);

        $claim = $this->fresh($claim);
        $this->assertSame(claim::COMPLETED, $claim->status);
        $this->assertEquals($msgid, $claim->messageid);
        $this->assertEquals(get_admin()->id, $claim->reviewerid);
        $this->assertNull($claim->get_proof());
        $this->assertTrue((new order($orderid))->is_success());
        $this->assertSame(1, $this->count_payments());
        $message = new message($msgid);
        $this->assertTrue($message->is_done());
        $this->assertEquals($this->user->id, $message->receiverid);
        $this->assertCount(1, $this->notifications($this->user->id, 'claimclosed'));
    }

    /**
     * The staff accepts a claim without a message.
     */
    public function test_approve_without_message(): void {
        $orderid = $this->generator->create_order();
        $claim = $this->create_claim($orderid);
        $this->setAdminUser();

        $claim->approve((int)get_admin()->id);

        $this->assertSame(claim::COMPLETED, $this->fresh($claim)->status);
        $this->assertTrue((new order($orderid))->is_success());
        $this->assertSame(1, $this->count_payments());

        try {
            $this->fresh($claim)->approve((int)get_admin()->id);
            $this->fail('An accepted claim must not be accepted again.');
        } catch (moodle_exception $e) {
            $this->assertSame('claimclosed', $e->errorcode);
        }
        $this->assertSame(1, $this->count_payments());
    }

    /**
     * A wallet claim accepted without a message tops up once.
     */
    public function test_approve_wallet(): void {
        $this->require_wallet();
        $claim = $this->create_claim(null, 200);
        $this->setAdminUser();

        $claim->approve((int)get_admin()->id);

        $this->assertSame(claim::COMPLETED, $this->fresh($claim)->status);
        $this->assertEquals(200, $this->get_balance());
        $this->assertSame(1, $this->count_credits());
    }

    /**
     * Messages that cannot be used for an approval.
     * @return array
     */
    public static function unusable_message_provider(): array {
        return [
            'expired' => [8 * DAYSECS, false, 'messageexpired'],
            'used' => [0, true, 'usedbefore'],
        ];
    }

    /**
     * Approving with such a message changes nothing.
     *
     * @dataProvider unusable_message_provider
     * @param int $age
     * @param bool $done
     * @param string $errorcode
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unusable_message_provider')]
    public function test_approve_with_unusable_message(int $age, bool $done, string $errorcode): void {
        $orderid = $this->generator->create_order();
        $claim = $this->create_claim($orderid);
        $msgid = $this->generator->create_message(250.0, self::SENDER, time() - $age, $done);
        $this->setAdminUser();

        try {
            $claim->approve((int)get_admin()->id, $msgid);
            $this->fail('This message must be refused.');
        } catch (moodle_exception $e) {
            $this->assertSame($errorcode, $e->errorcode);
        }

        $claim = $this->fresh($claim);
        $this->assertSame(claim::WAITING, $claim->status);
        $this->assertNull($claim->messageid);
        $this->assertNull($claim->reviewerid);
        $this->assertSame($done, (new message($msgid))->is_done());
        $this->assertFalse((new order($orderid))->is_success());
        $this->assertSame(0, $this->count_payments());
    }

    /**
     * The staff refuses a claim with a reason.
     */
    public function test_reject(): void {
        $orderid = $this->generator->create_order();
        $claim = $this->create_claim($orderid);
        $this->add_proof($claim);
        $this->setAdminUser();

        $claim->reject((int)get_admin()->id, 'Wrong receipt');

        $claim = $this->fresh($claim);
        $this->assertSame(claim::REJECTED, $claim->status);
        $this->assertSame('Wrong receipt', $claim->reason);
        $this->assertNull($claim->get_proof());
        $this->assertSame(0, $this->count_payments());
        $notifications = $this->notifications($this->user->id, 'claimclosed');
        $this->assertCount(1, $notifications);
        $this->assertStringContainsString('Wrong receipt', $notifications[0]->fullmessage);
    }

    /**
     * A claim cancelled by its owner is not completed by its message.
     */
    public function test_cancel(): void {
        $orderid = $this->generator->create_order();
        $claim = $this->create_claim($orderid);
        $this->add_proof($claim);

        $claim->cancel();
        $this->receive_sms(250);

        $claim = $this->fresh($claim);
        $this->assertSame(claim::CANCELLED, $claim->status);
        $this->assertNull($claim->get_proof());
        $this->assertFalse((new order($orderid))->is_success());
        $this->assertCount(1, message::get_message_records(250.0, self::SENDER));
    }

    /**
     * The proof of an expired claim is deleted.
     */
    public function test_expire(): void {
        $claim = $this->create_claim($this->generator->create_order());
        $this->add_proof($claim);

        $claim->expire();

        $claim = $this->fresh($claim);
        $this->assertSame(claim::EXPIRED, $claim->status);
        $this->assertNull($claim->get_proof());
        $this->assertCount(1, $this->notifications($this->user->id, 'claimclosed'));
    }

    /**
     * Actions on a claim.
     * @return array
     */
    public static function closed_action_provider(): array {
        $data = [];
        foreach ([claim::COMPLETED, claim::REJECTED, claim::EXPIRED, claim::CANCELLED] as $status) {
            foreach (['approve', 'reject', 'cancel', 'proof_added'] as $action) {
                $data["$action of $status"] = [$status, $action];
            }
        }
        return $data;
    }

    /**
     * A finished claim cannot be changed.
     *
     * @dataProvider closed_action_provider
     * @param string $status
     * @param string $action
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('closed_action_provider')]
    public function test_closed_claim(string $status, string $action): void {
        global $DB;
        $claim = $this->create_claim($this->generator->create_order());
        $DB->set_field(claim::TABLE, 'status', $status, ['id' => $claim->id]);

        try {
            match ($action) {
                'approve' => $claim->approve((int)get_admin()->id),
                'reject' => $claim->reject((int)get_admin()->id, 'No'),
                'cancel' => $claim->cancel(),
                'proof_added' => $claim->proof_added(),
            };
            $this->fail('A closed claim must be refused.');
        } catch (moodle_exception $e) {
            $this->assertSame('claimclosed', $e->errorcode);
        }

        $this->assertSame($status, $this->fresh($claim)->status);
        $this->assertSame(0, $this->count_payments());
    }

    /**
     * A claim with a proof is reviewed, and its message still completes it.
     */
    public function test_proof_then_message(): void {
        $orderid = $this->generator->create_order();
        $claim = $this->create_claim($orderid);
        $this->add_proof($claim);

        $claim->proof_added();

        $claim = $this->fresh($claim);
        $this->assertSame(claim::REVIEW, $claim->status);
        $this->assertSame('proof', $claim->reason);
        $this->assertNotNull($claim->get_proof());
        $this->assertNotEmpty($this->notifications(get_admin()->id, 'claimreview'));

        $this->receive_sms(250);

        $claim = $this->fresh($claim);
        $this->assertSame(claim::COMPLETED, $claim->status);
        $this->assertNull($claim->get_proof());
        $this->assertTrue((new order($orderid))->is_success());
        $this->assertSame(1, $this->count_payments());
    }

    /**
     * Answers of the other site.
     * @return array
     */
    public static function other_site_provider(): array {
        return [
            'used before there' => ['{"status":"usedbefore"}', claim::REVIEW, 0],
            'marked there' => ['{"status":"done"}', claim::COMPLETED, 1],
            'no answer' => ['', claim::COMPLETED, 1],
        ];
    }

    /**
     * The other sites are asked before paying.
     *
     * @dataProvider other_site_provider
     * @param string $response
     * @param string $status
     * @param int $payments
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('other_site_provider')]
    public function test_other_sites(string $response, string $status, int $payments): void {
        $orderid = $this->generator->create_order();
        $claim = $this->create_claim($orderid);
        $this->generator->create_message(250.0, self::SENDER);
        set_config('othersites', 'https://a.example.com abc123', 'paygw_transfer');
        \curl::mock_response($response);
        if ($response === '') {
            $this->expectOutputRegex('/a\.example\.com/');
        }

        $claim->process();

        $claim = $this->fresh($claim);
        $this->assertSame($status, $claim->status);
        $this->assertSame($status === claim::REVIEW ? 'othersite' : null, $claim->reason);
        $this->assertSame($payments, $this->count_payments());
        $this->assertSame((bool)$payments, (new order($orderid))->is_success());
    }

    /**
     * A claim that is being delivered is not delivered again, the staff checks one that stopped.
     */
    public function test_processing_claim(): void {
        global $DB;
        $orderid = $this->generator->create_order();
        $claim = $this->create_claim($orderid);
        $msgid = $this->generator->create_message(250.0, self::SENDER, null, true);
        $DB->set_field(claim::TABLE, 'messageid', $msgid, ['id' => $claim->id]);
        $DB->set_field(claim::TABLE, 'status', claim::PROCESSING, ['id' => $claim->id]);

        $claim->process();

        $this->assertSame(claim::PROCESSING, $this->fresh($claim)->status);
        $this->assertSame(0, $this->count_payments());

        $claim->recover();

        $claim = $this->fresh($claim);
        $this->assertSame(claim::REVIEW, $claim->status);
        $this->assertSame('failed', $claim->reason);
        $this->assertFalse((new order($orderid))->is_success());
        $this->assertSame(0, $this->count_payments());
    }

    /**
     * A wallet top-up that fails after writing the money is fully cancelled, and the staff checks the claim.
     */
    public function test_failed_wallet_delivery(): void {
        global $DB;
        $this->require_wallet();
        $wallet = new \enrol_wallet\local\wallet\balance_op($this->user->id);
        $wallet->credit(50);
        $before = $this->get_balance();
        $credits = $this->count_credits();
        $claim = $this->create_claim(null, 200);
        $this->generator->create_message(200.0, self::SENDER);

        // The money is taken back just after it is added, so the delivery finds the same balance and fails.
        self::$written = [];
        \core\event\manager::phpunit_replace_observers([[
            'eventname' => '\\enrol_wallet\\event\\transactions_triggered',
            'callback'  => [self::class, 'take_back'],
        ]]);

        $claim->process();

        $this->assertDebuggingCalled();
        // It was really written before the failure.
        $this->assertSame([200.0], self::$written);
        $claim = $this->fresh($claim);
        $this->assertSame(claim::REVIEW, $claim->status);
        $this->assertSame('failed', $claim->reason);
        $this->assertEquals($before, $this->get_balance());
        $this->assertSame($credits, $this->count_credits());
        $this->assertSame(0, $DB->count_records('enrol_wallet_transactions', ['userid' => $this->user->id, 'type' => 'debit']));

        // It is never repeated by itself.
        $claim->process();
        $this->assertSame([200.0], self::$written);
        $this->assertSame($credits, $this->count_credits());
    }

    /**
     * Take back the money of a credit, used as an event observer.
     * @param \core\event\base $event
     */
    public static function take_back(\core\event\base $event): void {
        global $DB;
        if ($event->other['type'] !== 'credit') {
            return;
        }
        if ($DB->record_exists('enrol_wallet_transactions', ['id' => $event->objectid])) {
            self::$written[] = (float)$event->other['amount'];
        }
        (new \enrol_wallet\local\wallet\balance_op($event->relateduserid))->debit((float)$event->other['amount']);
    }
}

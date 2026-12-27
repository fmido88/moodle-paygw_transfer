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

use moodle_exception;
use paygw_transfer\local\messages\message;
use paygw_transfer_generator;

/**
 * Tests of paying orders with transfers.
 *
 * @package    paygw_transfer
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_transfer\local\order\order
 */
#[\PHPUnit\Framework\Attributes\CoversClass(order::class)]
final class pay_with_message_test extends \advanced_testcase {
    /**
     * The plugin generator.
     * @var paygw_transfer_generator
     */
    protected paygw_transfer_generator $generator;

    /**
     * The user who owns the orders.
     * @var \stdClass
     */
    protected \stdClass $user;

    /**
     * Set up.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('paygw_transfer');
        $this->user = $this->getDataGenerator()->create_user();
        $this->setUser($this->user);
    }

    /**
     * A transfer pays the order once.
     */
    public function test_pays_once(): void {
        global $DB;
        $msgid = $this->generator->create_message(250.0);
        $orderid = $this->generator->create_order();

        (new order($orderid))->pay_with_message($msgid);

        $order = new order($orderid);
        $this->assertTrue($order->is_success());
        $this->assertEquals($msgid, $order->get_messageid());
        $message = new message($msgid);
        $this->assertTrue($message->is_done());
        $this->assertEquals($this->user->id, $message->receiverid);
        $this->assertSame(1, $DB->count_records('payments'));
    }

    /**
     * A used transfer does not pay for another order.
     */
    public function test_used_message_refused(): void {
        global $DB;
        $msgid = $this->generator->create_message(250.0);
        (new order($this->generator->create_order()))->pay_with_message($msgid);
        $second = $this->generator->create_order();

        try {
            (new order($second))->pay_with_message($msgid);
            $this->fail('A used transfer must be refused.');
        } catch (moodle_exception $e) {
            $this->assertSame('usedbefore', $e->errorcode);
        }

        $order = new order($second);
        $this->assertFalse($order->is_success());
        $this->assertNull($order->get_messageid());
        $this->assertSame(1, $DB->count_records('payments'));
    }

    /**
     * A paid order does not use another transfer and keeps its own one.
     */
    public function test_paid_order_refused(): void {
        global $DB;
        $first = $this->generator->create_message(250.0);
        $second = $this->generator->create_message(250.0);
        $orderid = $this->generator->create_order();
        $stale = new order($orderid);
        (new order($orderid))->pay_with_message($first);

        try {
            // Loaded before the payment, as another request would do.
            $stale->pay_with_message($second);
            $this->fail('A paid order must be refused.');
        } catch (moodle_exception $e) {
            $this->assertSame('orderalreadypaid', $e->errorcode);
        }

        $this->assertFalse((new message($second))->is_done());
        $this->assertEquals($first, $DB->get_field('paygw_transfer_orders', 'messageid', ['id' => $orderid]));
        $this->assertSame(1, $DB->count_records('payments'));
    }

    /**
     * Completing the payment says if it did anything.
     */
    public function test_payment_complete_result(): void {
        $order = new order($this->generator->create_order());

        $this->assertTrue($order->payment_complete());
        $this->assertFalse($order->payment_complete());
    }

    /**
     * Only the unpaid orders of the user are returned.
     */
    public function test_get_unpaid_orders_of_user(): void {
        $paid = $this->generator->create_order();
        (new order($paid))->pay_with_message($this->generator->create_message(250.0));
        $unpaid = $this->generator->create_order();

        // The last order belongs to another user.
        $this->setUser($this->getDataGenerator()->create_user());
        $this->generator->create_order();

        $orders = order::get_orders_by_user($this->user->id, true);

        $this->assertEquals([$unpaid], array_keys($orders));
    }

    /**
     * A transfer sent to another account is refused for the payer and for the staff.
     */
    public function test_other_account_refused(): void {
        global $DB;
        $msgid = $this->generator->create_message(250.0);
        $orderid = $this->generator->create_order();
        $account = (new order($orderid))->get_account_id();
        $DB->set_field(message::TABLE, 'accountid', $account + 1, ['id' => $msgid]);

        foreach ([false, true] as $staff) {
            try {
                (new order($orderid))->pay_with_message($msgid, $staff);
                $this->fail('A transfer of another account must be refused.');
            } catch (moodle_exception $e) {
                $this->assertSame('otheraccount', $e->errorcode);
            }
        }

        $this->assertFalse((new message($msgid))->is_done());
        $this->assertFalse((new order($orderid))->is_success());
        $this->assertSame(0, $DB->count_records('payments'));

        $DB->set_field(message::TABLE, 'accountid', $account, ['id' => $msgid]);
        (new order($orderid))->pay_with_message($msgid);
        $this->assertTrue((new order($orderid))->is_success());
    }

    /**
     * A transfer sent with an unknown account is only for the staff.
     */
    public function test_unknown_account_for_staff_only(): void {
        global $DB;
        $msgid = $this->generator->create_message(250.0);
        $orderid = $this->generator->create_order();
        $DB->set_field(message::TABLE, 'accountid', -1, ['id' => $msgid]);

        try {
            (new order($orderid))->pay_with_message($msgid);
            $this->fail('A payer must not use it.');
        } catch (moodle_exception $e) {
            $this->assertSame('otheraccount', $e->errorcode);
        }
        $this->assertFalse((new message($msgid))->is_done());

        (new order($orderid))->pay_with_message($msgid, true);

        $this->assertTrue((new order($orderid))->is_success());
        $this->assertTrue((new message($msgid))->is_done());
    }
}

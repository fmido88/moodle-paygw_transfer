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

use paygw_transfer\local\claims\claim;
use paygw_transfer\local\messages\message;
use paygw_transfer\local\order\order;
use paygw_transfer\local\webhook\params;
use paygw_transfer\local\webhook\testing;
use paygw_transfer_generator;

/**
 * Tests of the task that looks for who waits for a new message.
 *
 * @package    paygw_transfer
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_transfer\task\process_message
 */
#[\PHPUnit\Framework\Attributes\CoversClass(process_message::class)]
final class process_message_test extends \advanced_testcase {
    /**
     * The plugin generator.
     * @var paygw_transfer_generator
     */
    protected paygw_transfer_generator $generator;

    /**
     * The owner of the orders.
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
        set_config('secret', '', 'paygw_transfer');
        set_config('othersites', '', 'paygw_transfer');
        $this->user = $this->getDataGenerator()->create_user();
        $this->setUser($this->user);
        $_POST = [];
        params::reset_php_input();
    }

    /**
     * Tear down.
     */
    public function tearDown(): void {
        $_POST = [];
        params::reset_php_input();
        parent::tearDown();
    }

    /**
     * Save a sender for the user.
     */
    private function save_sender(): void {
        global $DB;
        $DB->insert_record('paygw_transfer_saved', (object)[
            'userid' => $this->user->id,
            'sender' => '01012345678',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
    }

    /**
     * Run the task of a new message.
     * @param int $messageid
     */
    private function run_task(int $messageid): void {
        process_message::queue(new message($messageid));
        $this->runAdhocTasks(process_message::class);
    }

    /**
     * Settings of the automatic delivery and whether the order is paid.
     * @return array
     */
    public static function autodeliver_provider(): array {
        return [
            'off by default' => [null, 'longsecret', false],
            'turned off' => [0, 'longsecret', false],
            'on without a secret key' => [1, '', false],
            'on with a secret key' => [1, 'longsecret', true],
        ];
    }

    /**
     * The order of the saved sender is paid only if this is enabled and safe.
     *
     * @dataProvider autodeliver_provider
     * @param int|null $autodeliver null to keep the installed value.
     * @param string $secret
     * @param bool $paid
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('autodeliver_provider')]
    public function test_autodeliver(?int $autodeliver, string $secret, bool $paid): void {
        global $DB;
        if ($autodeliver !== null) {
            set_config('autodeliver', $autodeliver, 'paygw_transfer');
        }
        set_config('secret', $secret, 'paygw_transfer');
        $this->save_sender();
        $orderid = $this->generator->create_order();
        $msgid = $this->generator->create_message(250.0);

        $this->run_task($msgid);

        $this->assertSame($paid, (new order($orderid))->is_success());
        $this->assertSame($paid, (new message($msgid))->is_done());
        $this->assertSame((int)$paid, $DB->count_records('payments', ['userid' => $this->user->id]));
    }

    /**
     * Cases where it cannot be known which order to pay.
     * @return array
     */
    public static function no_single_order_provider(): array {
        return [
            'two orders of the same cost' => [2, 250.0],
            'another amount' => [1, 300.0],
        ];
    }

    /**
     * Nothing is paid.
     *
     * @dataProvider no_single_order_provider
     * @param int $orders
     * @param float $amount
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('no_single_order_provider')]
    public function test_autodeliver_without_single_order(int $orders, float $amount): void {
        global $DB;
        set_config('autodeliver', 1, 'paygw_transfer');
        set_config('secret', 'longsecret', 'paygw_transfer');
        $this->save_sender();
        for ($i = 0; $i < $orders; $i++) {
            $this->generator->create_order();
        }
        $msgid = $this->generator->create_message($amount);

        $this->run_task($msgid);

        $this->assertFalse((new message($msgid))->is_done());
        $this->assertSame(0, $DB->count_records('payments'));
    }

    /**
     * The endpoint remembers when it received the last message.
     */
    public function test_endpoint_sets_lastreceived(): void {
        $before = time();

        $response = testing::mock_receiving_message(testing::mock_instapay_message(100, 'some.user'));

        $this->assertEquals(200, $response['info']['http_code']);
        $this->assertGreaterThanOrEqual($before, (int)get_config('paygw_transfer', 'lastreceived'));
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(process_message::class));
    }

    /**
     * A claim that cannot be delivered does not change the answer to the forwarder.
     */
    public function test_delivery_failure_keeps_answer(): void {
        global $DB;
        $orderid = $this->generator->create_order();
        $claim = claim::create((object)[
            'userid'   => $this->user->id,
            'type'     => 'payment',
            'orderid'  => $orderid,
            'category' => 0,
            'gateway'  => 1,
            'sender'   => '01012345678',
            'amount'   => 250,
            'day'      => usergetmidnight(time()),
        ]);
        // The item of the order is deleted.
        $instance = $DB->get_record('enrol', ['id' => (new order($orderid))->get_itemid()], '*', MUST_EXIST);
        enrol_get_plugin('fee')->delete_instance($instance);
        $this->setUser(null);

        $response = testing::mock_receiving_message(testing::mock_vodafone_cash_message(250, temp: 'ar'));

        $this->assertEquals(200, $response['info']['http_code']);
        $this->assertSame('', $response['error']);
        $this->runAdhocTasks(process_message::class);

        $claim = new claim((int)$claim->id);
        $this->assertSame(claim::REVIEW, $claim->status);
        $this->assertSame('order', $claim->reason);
        $this->assertSame(0, $DB->count_records('payments'));
        $this->assertCount(1, message::get_message_records(250.0, '01012345678'));
    }
}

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

use paygw_transfer\local\claims\claim;
use paygw_transfer\local\messages\message;
use paygw_transfer\local\order\order;
use paygw_transfer_generator;

/**
 * Tests of the automatic delivery for saved senders.
 *
 * @package    paygw_transfer
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_transfer\local\webhook\webhook
 */
#[\PHPUnit\Framework\Attributes\CoversClass(webhook::class)]
final class check_saved_test extends \advanced_testcase {
    /**
     * The plugin generator.
     * @var paygw_transfer_generator
     */
    protected paygw_transfer_generator $generator;

    /**
     * Set up.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('paygw_transfer');
        set_config('secret', '', 'paygw_transfer');
    }

    /**
     * Create a user with an unpaid order of the price 250.
     * @return array the user and the order id.
     */
    private function create_user_with_order(): array {
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        return [$user, $this->generator->create_order()];
    }

    /**
     * Save a sender for a user.
     * @param int $userid
     * @param string $sender
     */
    private function save_sender_record(int $userid, string $sender): void {
        global $DB;
        $DB->insert_record(webhook::SAVED_TABLE, (object)[
            'userid' => $userid,
            'sender' => $sender,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
    }

    /**
     * The order of the user who saved the sender is paid, not the one of another user with the same price.
     */
    public function test_pays_order_of_saved_user(): void {
        global $DB;
        [$user, $orderid] = $this->create_user_with_order();
        // The newer order belongs to another user.
        [, $otherorderid] = $this->create_user_with_order();
        $this->save_sender_record($user->id, '01012345678');

        $this->setUser(null);
        $webhook = new webhook(testing::mock_vodafone_cash_message(250, '01012345678', temp: 'ar'));
        $message = $webhook->save();

        $this->assertTrue(webhook::check_saved($message));

        $this->assertTrue((new order($orderid))->is_success());
        $this->assertFalse((new order($otherorderid))->is_success());
        $message->reload();
        $this->assertTrue($message->is_done());
        $this->assertEquals($user->id, $message->receiverid);
        $this->assertSame(1, $DB->count_records('payments', ['userid' => $user->id]));
        $this->assertSame(1, $DB->count_records('payments'));
        $claims = claim::get_by_user($user->id);
        $this->assertCount(1, $claims);
        $this->assertSame(claim::COMPLETED, reset($claims)->status);
        $this->assertEquals($message->id, reset($claims)->messageid);

        // Asking again pays nothing more.
        $this->assertFalse(webhook::check_saved($message));
        $this->assertSame(1, $DB->count_records('payments'));
    }

    /**
     * Nothing is delivered if two users saved the same sender.
     */
    public function test_sender_saved_by_two_users(): void {
        global $DB;
        [$user, $orderid] = $this->create_user_with_order();
        [$other, $otherorderid] = $this->create_user_with_order();
        $this->save_sender_record($user->id, '01012345678');
        $this->save_sender_record($other->id, '01012345678');

        $this->setUser(null);
        $webhook = new webhook(testing::mock_vodafone_cash_message(250, '01012345678', temp: 'ar'));
        $message = $webhook->save();

        $this->assertFalse(webhook::check_saved($message));

        $this->assertFalse((new order($orderid))->is_success());
        $this->assertFalse((new order($otherorderid))->is_success());
        $this->assertFalse((new message($message->id))->is_done());
        $this->assertSame(0, $DB->count_records('payments'));
    }
}

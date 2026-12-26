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

namespace paygw_transfer\external;

use core_external\external_api;

/**
 * Tests of the process payment web service.
 *
 * @package    paygw_transfer
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_transfer\external\process
 */
#[\PHPUnit\Framework\Attributes\CoversClass(process::class)]
final class process_test extends \advanced_testcase {
    /**
     * Set up.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
        $this->setUser($this->getDataGenerator()->create_user());
    }

    /**
     * A valid item returns the url of the payment page.
     */
    public function test_valid_item(): void {
        global $DB, $USER;
        $item = $this->getDataGenerator()->get_plugin_generator('paygw_transfer')->get_payable_item();

        $result = process::process_payment($item->component, $item->paymentarea, $item->itemid, 'Course');
        $result = external_api::clean_returnvalue(process::process_payment_returns(), $result);

        $this->assertTrue($result['success']);
        $order = $DB->get_record('paygw_transfer_orders', ['itemid' => $item->itemid, 'userid' => $USER->id], '*', MUST_EXIST);
        $this->assertStringContainsString('/payment/gateway/transfer/pay.php?orderid=' . $order->id, $result['url']);
    }

    /**
     * A missing item returns a failure without a stack trace.
     */
    public function test_missing_item(): void {
        $result = process::process_payment('enrol_fee', 'fee', 999999, 'Missing');
        $result = external_api::clean_returnvalue(process::process_payment_returns(), $result);

        $this->assertFalse($result['success']);
        $this->assertSame('', $result['url']);
        $this->assertNotEmpty($result['reason']);
        $this->assertStringNotContainsString('#0 ', $result['reason']);
    }
}

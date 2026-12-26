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

use paygw_transfer\local\order\order;

/**
 * Tests of the task that deletes the orders of deleted items.
 *
 * @package    paygw_transfer
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_transfer\task\clean_orphaned_orders
 */
#[\PHPUnit\Framework\Attributes\CoversClass(clean_orphaned_orders::class)]
final class clean_orphaned_orders_test extends \advanced_testcase {
    /**
     * Delete the enrol instance of an order.
     * @param int $orderid
     */
    private function delete_item(int $orderid): void {
        global $DB;
        $instance = $DB->get_record('enrol', ['id' => (new order($orderid))->get_itemid()], '*', MUST_EXIST);
        enrol_get_plugin('fee')->delete_instance($instance);
    }

    /**
     * Only unpaid orders of deleted items are deleted.
     */
    public function test_execute(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $generator = $this->getDataGenerator()->get_plugin_generator('paygw_transfer');

        $orphaned = $generator->create_order();
        $unpaid = $generator->create_order();
        $paid = $generator->create_order();
        (new order($paid))->payment_complete();

        $this->delete_item($orphaned);
        $this->delete_item($paid);

        $this->expectOutputRegex('/Found 1 orphaned/');
        (new clean_orphaned_orders())->execute();

        $this->assertFalse($DB->record_exists('paygw_transfer_orders', ['id' => $orphaned]));
        $this->assertTrue($DB->record_exists('paygw_transfer_orders', ['id' => $unpaid]));
        $this->assertTrue($DB->record_exists('paygw_transfer_orders', ['id' => $paid]));
    }

    /**
     * The task is registered.
     */
    public function test_task_registered(): void {
        $tasks = \core\task\manager::load_scheduled_tasks_for_component('paygw_transfer');

        $this->assertContains(clean_orphaned_orders::class, array_map('get_class', $tasks));
    }
}

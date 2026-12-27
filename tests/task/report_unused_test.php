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

use paygw_transfer\local\messages\message;
use paygw_transfer_generator;

/**
 * Tests of the weekly report of unused transfers.
 *
 * @package    paygw_transfer
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_transfer\task\report_unused
 */
#[\PHPUnit\Framework\Attributes\CoversClass(report_unused::class)]
final class report_unused_test extends \advanced_testcase {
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
        // The notifications of a disabled plugin are not sent.
        \core\plugininfo\paygw::enable_plugin('transfer', 1);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('paygw_transfer');
        set_config('expiry', WEEKSECS, 'paygw_transfer');
    }

    /**
     * Run the task and get the sent notifications.
     * @return array
     */
    private function run_task(): array {
        $sink = $this->redirectMessages();
        ob_start();
        (new report_unused())->execute();
        ob_end_clean();
        $messages = $sink->get_messages();
        $sink->close();

        return $messages;
    }

    /**
     * The usable and lately expired transfers are reported with their likely owner.
     */
    public function test_report(): void {
        global $DB;
        $owner = $this->getDataGenerator()->create_user(['firstname' => 'Likely', 'lastname' => 'Owner']);
        $old = $this->generator->create_message(10.0, '01011111111', time() - 60 * DAYSECS, true);
        $DB->set_field(message::TABLE, 'receiverid', $owner->id, ['id' => $old]);

        $this->generator->create_message(100.0, '01011111111');
        $this->generator->create_message(50.0, '01022222222', time() - 10 * DAYSECS);
        // Expired long ago, and used.
        $this->generator->create_message(1000.0, '01033333333', time() - 20 * DAYSECS);
        $this->generator->create_message(2000.0, '01044444444', time(), true);

        $messages = $this->run_task();

        $this->assertCount(1, $messages);
        $notification = reset($messages);
        $this->assertSame('unused', $notification->eventtype);
        $body = $notification->fullmessage;
        $this->assertStringContainsString('01011111111', $body);
        $this->assertStringContainsString('01022222222', $body);
        $this->assertStringNotContainsString('01033333333', $body);
        $this->assertStringNotContainsString('01044444444', $body);
        $this->assertStringContainsString('Likely Owner', $body);
        $this->assertStringContainsString(format_float(150, 2), $body);
        $this->assertStringContainsString(get_string('notify_unused_expired', 'paygw_transfer'), $body);
    }

    /**
     * Nothing is sent if there is nothing to report.
     */
    public function test_nothing(): void {
        $this->generator->create_message(100.0, '01012345678', time(), true);

        $this->assertCount(0, $this->run_task());
    }

    /**
     * The task is registered.
     */
    public function test_task_registered(): void {
        $tasks = \core\task\manager::load_scheduled_tasks_for_component('paygw_transfer');

        $this->assertContains(report_unused::class, array_map('get_class', $tasks));
    }
}

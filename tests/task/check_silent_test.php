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

/**
 * Tests of the alert of no received messages.
 *
 * @package    paygw_transfer
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_transfer\task\check_silent
 */
#[\PHPUnit\Framework\Attributes\CoversClass(check_silent::class)]
final class check_silent_test extends \advanced_testcase {
    /**
     * Set up.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
        // The notifications of a disabled plugin are not sent.
        \core\plugininfo\paygw::enable_plugin('transfer', 1);
        set_config('silentperiod', DAYSECS, 'paygw_transfer');
    }

    /**
     * Run the task and get the sent notifications.
     * @return array
     */
    private function run_task(): array {
        $sink = $this->redirectMessages();
        ob_start();
        (new check_silent())->execute();
        ob_end_clean();
        $messages = $sink->get_messages();
        $sink->close();

        return $messages;
    }

    /**
     * Nothing is sent if no message was ever received.
     */
    public function test_never_received(): void {
        $this->assertCount(0, $this->run_task());
    }

    /**
     * The staff is told only once for each silence.
     */
    public function test_alert_once(): void {
        set_config('lastreceived', time() - 3 * DAYSECS, 'paygw_transfer');

        $messages = $this->run_task();
        $this->assertCount(1, $messages);
        $this->assertSame('silent', reset($messages)->eventtype);
        $this->assertCount(0, $this->run_task());

        // A new silence after receiving again.
        set_config('lastreceived', time() - 2 * DAYSECS, 'paygw_transfer');
        $this->assertCount(1, $this->run_task());
    }

    /**
     * Nothing is sent within the period or if disabled.
     */
    public function test_no_alert(): void {
        set_config('lastreceived', time() - HOURSECS, 'paygw_transfer');
        $this->assertCount(0, $this->run_task());

        set_config('lastreceived', time() - YEARSECS, 'paygw_transfer');
        set_config('silentperiod', 0, 'paygw_transfer');
        $this->assertCount(0, $this->run_task());
    }

    /**
     * The task is registered.
     */
    public function test_task_registered(): void {
        $tasks = \core\task\manager::load_scheduled_tasks_for_component('paygw_transfer');

        $this->assertContains(check_silent::class, array_map('get_class', $tasks));
    }
}

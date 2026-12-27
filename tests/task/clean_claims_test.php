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

use core\context\system;
use paygw_transfer\local\claims\claim;
use paygw_transfer\local\messages\message;
use paygw_transfer\local\order\order;
use paygw_transfer_generator;

/**
 * Tests of the daily cleanup.
 *
 * @package    paygw_transfer
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_transfer\task\clean_claims
 */
#[\PHPUnit\Framework\Attributes\CoversClass(clean_claims::class)]
final class clean_claims_test extends \advanced_testcase {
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
        set_config('keeptext', 0, 'paygw_transfer');
    }

    /**
     * Insert a claim.
     * @param array $values
     * @return int its id.
     */
    private function create_claim(array $values = []): int {
        global $DB;
        return $DB->insert_record(claim::TABLE, $values + [
            'userid'       => $this->getDataGenerator()->create_user()->id,
            'type'         => 'wallet',
            'orderid'      => null,
            'category'     => 0,
            'gateway'      => 1,
            'sender'       => '01012345678',
            'amount'       => 100,
            'day'          => usergetmidnight(time()),
            'status'       => claim::WAITING,
            'timecreated'  => time(),
            'timemodified' => time(),
        ]);
    }

    /**
     * Add a proof file of a claim.
     * @param int $claimid
     */
    private function create_proof(int $claimid): void {
        get_file_storage()->create_file_from_string([
            'contextid' => system::instance()->id,
            'component' => 'paygw_transfer',
            'filearea'  => claim::FILEAREA,
            'itemid'    => $claimid,
            'filepath'  => '/',
            'filename'  => 'proof.png',
        ], 'proof');
    }

    /**
     * If a claim has a proof.
     * @param int $claimid
     * @return bool
     */
    private function has_proof(int $claimid): bool {
        return !get_file_storage()->is_area_empty(system::instance()->id, 'paygw_transfer', claim::FILEAREA, $claimid);
    }

    /**
     * Run the task.
     */
    private function run_task(): void {
        $this->redirectMessages();
        ob_start();
        (new clean_claims())->execute();
        ob_end_clean();
    }

    /**
     * Get a field of a claim.
     * @param int $id
     * @return string
     */
    private function get_status(int $id): string {
        return (new claim($id))->status;
    }

    /**
     * Only old waiting claims expire.
     */
    public function test_expire(): void {
        $old = $this->create_claim(['timecreated' => time() - 2 * WEEKSECS]);
        $new = $this->create_claim();
        $review = $this->create_claim(['timecreated' => time() - 2 * WEEKSECS, 'status' => claim::REVIEW, 'reason' => 'proof']);

        $this->run_task();

        $this->assertSame(claim::EXPIRED, $this->get_status($old));
        $this->assertSame(claim::WAITING, $this->get_status($new));
        $this->assertSame(claim::REVIEW, $this->get_status($review));
    }

    /**
     * Nothing expires if the expiry is disabled.
     */
    public function test_no_expiry(): void {
        set_config('expiry', 0, 'paygw_transfer');
        $old = $this->create_claim(['timecreated' => time() - YEARSECS]);

        $this->run_task();

        $this->assertSame(claim::WAITING, $this->get_status($old));
    }

    /**
     * A claim that stopped during its delivery goes to the staff.
     */
    public function test_recover(): void {
        $stuck = $this->create_claim(['status' => claim::PROCESSING, 'timemodified' => time() - 2 * HOURSECS]);
        $running = $this->create_claim(['status' => claim::PROCESSING]);

        $this->run_task();

        $this->assertSame(claim::REVIEW, $this->get_status($stuck));
        $this->assertSame('failed', (new claim($stuck))->reason);
        $this->assertSame(claim::PROCESSING, $this->get_status($running));
    }

    /**
     * The claims of a paid order are cancelled and not expired, those of a missing order are kept.
     */
    public function test_cancel_paid_order(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $orderid = $this->generator->create_order();
        (new order($orderid))->payment_complete();

        $values = ['type' => 'payment', 'userid' => $user->id];
        $paid = $this->create_claim($values + ['orderid' => $orderid, 'timecreated' => time() - 2 * WEEKSECS]);
        $missing = $this->create_claim($values + ['orderid' => $orderid + 1000]);

        $this->run_task();

        $this->assertSame(claim::CANCELLED, $this->get_status($paid));
        $this->assertSame(claim::WAITING, $this->get_status($missing));
    }

    /**
     * Only the proofs of open claims are kept.
     */
    public function test_delete_proofs(): void {
        $open = $this->create_claim();
        $closed = $this->create_claim(['status' => claim::COMPLETED]);
        $this->create_proof($open);
        $this->create_proof($closed);
        $this->create_proof($closed + 1000);

        $this->run_task();

        $this->assertTrue($this->has_proof($open));
        $this->assertFalse($this->has_proof($closed));
        $fs = get_file_storage();
        $files = $fs->get_area_files(system::instance()->id, 'paygw_transfer', claim::FILEAREA, false, 'id', false);
        $this->assertCount(1, $files);
    }

    /**
     * The text is deleted only from old messages that cannot be used, the operation number is kept.
     */
    public function test_purge_text(): void {
        global $DB;
        $old = time() - 60 * DAYSECS;
        $used = $this->generator->create_message(100.0, '01012345678', $old, true);
        $expired = $this->generator->create_message(200.0, '01012345678', $old);
        $renewed = $this->generator->create_message(300.0, '01012345678', $old);
        $DB->set_field(message::TABLE, 'timerenewed', time(), ['id' => $renewed]);
        $recent = $this->generator->create_message(400.0, '01012345678', time(), true);
        $text = $DB->get_field(message::TABLE, 'message', ['id' => $used]);
        $DB->set_field(message::TABLE, 'message', "$text Reference number: 123456789", ['id' => $used]);

        // Disabled by default.
        $this->run_task();
        $this->assertNotSame('', $DB->get_field(message::TABLE, 'message', ['id' => $used]));

        set_config('keeptext', 30 * DAYSECS, 'paygw_transfer');
        $this->run_task();

        $this->assertSame('', $DB->get_field(message::TABLE, 'message', ['id' => $used]));
        $this->assertNotEmpty($DB->get_field(message::TABLE, 'reference', ['id' => $used]));
        $this->assertSame('', $DB->get_field(message::TABLE, 'message', ['id' => $expired]));
        $this->assertNotSame('', $DB->get_field(message::TABLE, 'message', ['id' => $renewed]));
        $this->assertNotSame('', $DB->get_field(message::TABLE, 'message', ['id' => $recent]));
        $this->assertEquals($old, $DB->get_field(message::TABLE, 'timemodified', ['id' => $used]));
    }

    /**
     * The task is registered.
     */
    public function test_task_registered(): void {
        $tasks = \core\task\manager::load_scheduled_tasks_for_component('paygw_transfer');

        $this->assertContains(clean_claims::class, array_map('get_class', $tasks));
    }
}

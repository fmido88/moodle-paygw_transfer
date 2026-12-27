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

namespace paygw_transfer\privacy;

use core\context\system;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use paygw_transfer\local\claims\claim;
use paygw_transfer\local\messages\message;
use paygw_transfer_generator;

/**
 * Tests of the privacy provider.
 *
 * @package    paygw_transfer
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_transfer\privacy\provider
 */
#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
final class provider_test extends provider_testcase {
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
    }

    /**
     * Create the data of a user in all the tables.
     * @param \stdClass $user
     * @param \stdClass $staff who marked the message of the user.
     * @param string $sender
     * @return array{message: int, claim: int}
     */
    private function create_data(\stdClass $user, \stdClass $staff, string $sender): array {
        global $DB;
        $messageid = $this->generator->create_message(100.0, $sender, time(), true);
        $DB->update_record(message::TABLE, (object)[
            'id'         => $messageid,
            'receiverid' => $user->id,
            'chargerid'  => $staff->id,
            'subject'    => 'Marked done by ' . fullname($staff),
            'reference'  => null,
            'message'    => "Received 100 EGP from $sender Reference number: 123456789",
        ]);
        $claimid = $DB->insert_record(claim::TABLE, [
            'userid'       => $user->id,
            'type'         => 'wallet',
            'category'     => 0,
            'gateway'      => 1,
            'sender'       => $sender,
            'amount'       => 100,
            'day'          => time(),
            'status'       => claim::REVIEW,
            'reason'       => 'proof',
            'reviewerid'   => $staff->id,
            'timecreated'  => time(),
            'timemodified' => time(),
        ]);
        get_file_storage()->create_file_from_string([
            'contextid' => system::instance()->id,
            'component' => 'paygw_transfer',
            'filearea'  => claim::FILEAREA,
            'itemid'    => $claimid,
            'filepath'  => '/',
            'filename'  => 'proof.png',
        ], 'proof');
        $DB->insert_record('paygw_transfer_saved', [
            'userid' => $user->id, 'sender' => $sender, 'timecreated' => time(), 'timemodified' => time(),
        ]);
        $DB->insert_record('paygw_transfer_tries', ['userid' => $user->id, 'timecreated' => time()]);
        $DB->insert_record('paygw_transfer_orders', [
            'userid'       => $user->id,
            'component'    => 'enrol_fee',
            'paymentarea'  => 'fee',
            'itemid'       => 1,
            'status'       => 'new',
            'timecreated'  => time(),
            'timemodified' => time(),
        ]);

        return ['message' => $messageid, 'claim' => $claimid];
    }

    /**
     * Count the records of a user.
     * @param int $userid
     * @return int
     */
    private function count_data(int $userid): int {
        global $DB;
        $count = $DB->count_records(message::TABLE, ['receiverid' => $userid]);
        foreach ([claim::TABLE, 'paygw_transfer_saved', 'paygw_transfer_tries', 'paygw_transfer_orders'] as $table) {
            $count += $DB->count_records($table, ['userid' => $userid]);
        }

        return $count;
    }

    /**
     * If a claim has its proof.
     * @param int $claimid
     * @return bool
     */
    private function has_proof(int $claimid): bool {
        return !get_file_storage()->is_area_empty(system::instance()->id, 'paygw_transfer', claim::FILEAREA, $claimid);
    }

    /**
     * Check that a message is cleared from the data of the user but still marked as used.
     * @param int $messageid
     */
    private function assert_cleared(int $messageid): void {
        global $DB;
        $record = $DB->get_record(message::TABLE, ['id' => $messageid], '*', MUST_EXIST);
        $this->assertEquals(0, $record->receiverid);
        $this->assertSame('', $record->sender);
        $this->assertSame('', $record->message);
        $this->assertSame('', $record->subject);
        $this->assertSame('123456789', $record->reference);
        $this->assertEquals(100, $record->amount);
        $this->assertEquals(1, $record->done);
    }

    /**
     * The metadata, the contexts and the users.
     */
    public function test_find_data(): void {
        $this->assertNotEmpty(provider::get_metadata(new collection('paygw_transfer'))->get_collection());

        $user = $this->getDataGenerator()->create_user();
        $staff = $this->getDataGenerator()->create_user();
        $this->assertCount(0, provider::get_contexts_for_userid($user->id));
        $this->create_data($user, $staff, '01012345678');

        foreach ([$user, $staff] as $one) {
            $this->assertEquals([SYSCONTEXTID], provider::get_contexts_for_userid($one->id)->get_contextids());
        }

        $userlist = new userlist(system::instance(), 'paygw_transfer');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$user->id, $staff->id], $userlist->get_userids());
    }

    /**
     * Export the data, the staff does not get the data of the user.
     */
    public function test_export(): void {
        $user = $this->getDataGenerator()->create_user();
        $staff = $this->getDataGenerator()->create_user();
        $data = $this->create_data($user, $staff, '01012345678');
        $root = get_string('pluginname', 'paygw_transfer');

        $this->export_context_data_for_user($user->id, system::instance(), 'paygw_transfer');
        $writer = writer::with_context(system::instance());
        $this->assertSame('01012345678', $writer->get_data([$root, 'messages'])->messages[0]['sender']);
        $this->assertSame('01012345678', $writer->get_data([$root, 'claims', "claim-{$data['claim']}"])->sender);
        $this->assertNotEmpty($writer->get_files([$root, 'claims', "claim-{$data['claim']}"]));
        $this->assertNotEmpty($writer->get_data([$root, 'savedsenders']));
        $this->assertNotEmpty($writer->get_data([$root, 'orders']));

        writer::reset();
        $this->export_context_data_for_user($staff->id, system::instance(), 'paygw_transfer');
        $writer = writer::with_context(system::instance());
        $marked = $writer->get_data([$root, 'markedmessages'])->markedmessages[0];
        $this->assertArrayNotHasKey('sender', $marked);
        $this->assertArrayNotHasKey('message', $marked);
        $this->assertArrayNotHasKey('subject', $marked);
        $this->assertEmpty($writer->get_data([$root, 'messages']));
    }

    /**
     * Delete one user, the others are not changed.
     */
    public function test_delete_data_for_user(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $staff = $this->getDataGenerator()->create_user();
        $data = $this->create_data($user, $staff, '01012345678');
        $otherdata = $this->create_data($other, $staff, '01087654321');

        provider::delete_data_for_user(new approved_contextlist($user, 'paygw_transfer', [SYSCONTEXTID]));

        $this->assertEquals(0, $this->count_data($user->id));
        $this->assertFalse($this->has_proof($data['claim']));
        $this->assert_cleared($data['message']);
        $this->assertEquals(5, $this->count_data($other->id));
        $this->assertTrue($this->has_proof($otherdata['claim']));
        $this->assertSame('01087654321', $DB->get_field(message::TABLE, 'sender', ['id' => $otherdata['message']]));
    }

    /**
     * Delete a member of the staff, only their id and name are removed.
     */
    public function test_delete_data_for_staff(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $staff = $this->getDataGenerator()->create_user();
        $data = $this->create_data($user, $staff, '01012345678');

        $approved = new approved_userlist(system::instance(), 'paygw_transfer', [$staff->id]);
        provider::delete_data_for_users($approved);

        $record = $DB->get_record(message::TABLE, ['id' => $data['message']]);
        $this->assertEquals(0, $record->chargerid);
        $this->assertSame('', $record->subject);
        $this->assertSame('01012345678', $record->sender);
        $this->assertNull($DB->get_field(claim::TABLE, 'reviewerid', ['id' => $data['claim']]));
        $this->assertEquals(5, $this->count_data($user->id));
    }

    /**
     * Delete everything.
     */
    public function test_delete_data_for_all_users_in_context(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $staff = $this->getDataGenerator()->create_user();
        $data = $this->create_data($user, $staff, '01012345678');
        $unused = $this->generator->create_message();

        provider::delete_data_for_all_users_in_context(system::instance());

        $this->assertEquals(0, $this->count_data($user->id));
        $this->assertFalse($this->has_proof($data['claim']));
        $this->assert_cleared($data['message']);
        $this->assertNotSame('', $DB->get_field(message::TABLE, 'sender', ['id' => $unused]));
    }

    /**
     * Delete the orders of some payments.
     */
    public function test_delete_data_for_payment_sql(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $this->create_data($user, $this->getDataGenerator()->create_user(), '01012345678');
        $DB->set_field('paygw_transfer_orders', 'paymentid', $user->id, ['userid' => $user->id]);

        $paymentsql = 'SELECT id FROM {user} WHERE id = :paymentid';
        provider::delete_data_for_payment_sql($paymentsql, ['paymentid' => $user->id]);

        $this->assertFalse($DB->record_exists('paygw_transfer_orders', ['userid' => $user->id]));
    }
}

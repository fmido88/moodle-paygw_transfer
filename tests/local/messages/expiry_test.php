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

namespace paygw_transfer\local\messages;

use context_system;
use core\exception\moodle_exception;
use paygw_transfer\external\report;
use paygw_transfer\form\credit;
use paygw_transfer\local\sync\sync;
use paygw_transfer\local\utils\form;
use paygw_transfer_generator;
use required_capability_exception;

/**
 * Tests of the expiry of the unused transfers.
 *
 * @package    paygw_transfer
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_transfer\local\messages\message
 */
#[\PHPUnit\Framework\Attributes\CoversClass(message::class)]
final class expiry_test extends \advanced_testcase {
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
        set_config('limitbetween', 0, 'paygw_transfer');
        set_config('expiry', WEEKSECS, 'paygw_transfer');
        $this->setUser($this->getDataGenerator()->create_user());
        $_POST = [];
    }

    /**
     * Tear down.
     */
    public function tearDown(): void {
        $_POST = [];
        parent::tearDown();
    }

    /**
     * Create a message received some days ago.
     * @param int $days
     * @param bool $done
     * @return int
     */
    private function create_old_message(int $days = 8, bool $done = false): int {
        return $this->generator->create_message(100.0, '01012345678', time() - $days * DAYSECS, $done);
    }

    /**
     * Set a user with a role that has some capabilities.
     * @param string $role the shortname.
     * @param string[] $capabilities added to another role of this user.
     */
    private function set_staff_user(string $role, array $capabilities = []): void {
        global $DB;
        $context = context_system::instance();
        $user = $this->getDataGenerator()->create_user();
        role_assign($DB->get_field('role', 'id', ['shortname' => $role]), $user->id, $context->id);
        if ($capabilities) {
            $roleid = $this->getDataGenerator()->create_role();
            foreach ($capabilities as $capability) {
                assign_capability($capability, CAP_ALLOW, $roleid, $context->id);
            }
            role_assign($roleid, $user->id, $context->id);
        }
        $this->setUser($user);
    }

    /**
     * The period is seven days if it is not set.
     */
    public function test_default_period(): void {
        unset_config('expiry', 'paygw_transfer');

        $this->assertSame(WEEKSECS, message::get_expiry());
        $this->assertTrue((new message($this->create_old_message(8)))->is_expired());
        $this->assertFalse((new message($this->create_old_message(6)))->is_expired());
    }

    /**
     * An expired message cannot be used.
     */
    public function test_expired_message(): void {
        $id = $this->create_old_message();

        $this->assertTrue((new message($id))->is_expired());
        $this->assertSame([], message::get_message_records(100.0, '01012345678'));
        $this->assertCount(1, message::get_message_records(100.0, '01012345678', null, false));

        try {
            message::use_once($id, fn() => $this->fail('An expired message must not be used.'));
            $this->fail('An expired message must be refused.');
        } catch (moodle_exception $e) {
            $this->assertSame('messageexpired', $e->errorcode);
        }
    }

    /**
     * A used message is not expired.
     */
    public function test_used_message_not_expired(): void {
        $this->assertFalse((new message($this->create_old_message(8, true)))->is_expired());
    }

    /**
     * Zero means never.
     */
    public function test_never_expires(): void {
        set_config('expiry', 0, 'paygw_transfer');
        $id = $this->create_old_message(100);

        $this->assertFalse((new message($id))->is_expired());
        $this->assertCount(1, message::get_message_records(100.0, '01012345678'));
        $this->assertTrue(message::use_once($id, fn() => true));
    }

    /**
     * The form says that the transfer is expired.
     */
    public function test_form_says_expired(): void {
        $id = $this->create_old_message();
        $date = usergetdate(time() - 8 * DAYSECS);
        credit::mock_submit([
            'gateway'  => '1',
            'sender'   => '01012345678',
            'amount'   => '100',
            'day'      => ['day' => (string)$date['mday'], 'month' => (string)$date['mon'], 'year' => (string)$date['year']],
            'return'   => '/testreturn',
            'category' => '0',
        ]);
        $form = new credit(null, ['type' => credit::WALLET]);

        $this->assertNull($form->get_data());
        $property = new \ReflectionProperty(\moodleform::class, '_form');
        $error = $property->getValue($form)->getElementError('amount');
        $this->assertSame(get_string('messageexpired', 'paygw_transfer'), $error);
        $this->assertFalse((new message($id))->is_done());
    }

    /**
     * Another site may still tell that it used an expired message.
     */
    public function test_other_site_marks_expired_message(): void {
        $id = $this->create_old_message();
        $time = time() - 8 * DAYSECS;

        $status = sync::receive('01012345678', 100.0, $time - HOURSECS, $time + HOURSECS, 'Used', '', 'origin1');

        $this->assertSame(sync::DONE, $status);
        $this->assertTrue((new message($id))->is_done());
    }

    /**
     * A manager cannot make a message valid again without the special capability.
     */
    public function test_unexpire_needs_capability(): void {
        $id = $this->create_old_message();
        $this->set_staff_user('manager');

        try {
            (new message($id))->unexpire();
            $this->fail('The capability is needed.');
        } catch (required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }

        $this->assertTrue((new message($id))->is_expired());
    }

    /**
     * A message made valid again is usable for the same period.
     */
    public function test_unexpire(): void {
        global $DB;
        $id = $this->create_old_message();
        $this->set_staff_user('manager', ['paygw/transfer:unexpire']);
        $sink = $this->redirectEvents();

        (new message($id))->unexpire();

        $events = array_filter($sink->get_events(), fn($e) => $e instanceof \paygw_transfer\event\message_unexpired);
        $this->assertCount(1, $events);
        $this->assertEquals($id, reset($events)->objectid);
        $sink->close();

        $this->assertFalse((new message($id))->is_expired());
        $this->assertCount(1, message::get_message_records(100.0, '01012345678'));
        $this->assertTrue(message::use_once($id, fn() => true));

        $DB->set_field(message::TABLE, 'timerenewed', time() - WEEKSECS - 1, ['id' => $id]);
        $this->assertTrue((new message($id))->is_expired());
    }

    /**
     * Only an expired message is made valid again.
     */
    public function test_unexpire_valid_message(): void {
        $id = $this->create_old_message(1);
        $this->setAdminUser();

        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessage(get_string('notexpired', 'paygw_transfer'));
        (new message($id))->unexpire();
    }

    /**
     * Marking an old used message as not done leaves it expired.
     */
    public function test_undone_old_message_is_expired(): void {
        $id = $this->create_old_message(8, true);
        $this->setAdminUser();

        report::mark_done($id, false);

        $message = new message($id);
        $this->assertFalse($message->is_done());
        $this->assertTrue($message->is_expired());
    }

    /**
     * The charging page of the wallet refuses an expired message before charging.
     */
    public function test_charger_refuses_expired_message(): void {
        global $DB, $PAGE;
        if (!class_exists(\enrol_wallet\form\charger_form::class)) {
            $this->markTestSkipped('Needs enrol_wallet.');
        }

        $id = $this->create_old_message();
        $student = $this->getDataGenerator()->create_user();
        $this->setAdminUser();
        $url = new \core\url('/payment/gateway/transfer/result.php');
        $PAGE->set_url($url);
        $form = new \enrol_wallet\form\charger_form(null, ['paygw_transfer' => true], 'post');
        $_POST = [
            'submit'    => '1',
            'confirm'   => '1',
            'sesskey'   => sesskey(),
            'op'        => 'credit',
            'value'     => '100',
            'category'  => '0',
            'userlist'  => (string)$student->id,
            'messageid' => (string)$id,
        ];

        $result = form::process_charges_form($form, $url);

        $expected = get_string('messageexpired', 'paygw_transfer');
        $this->assertStringContainsString($expected, urldecode($result->out(false)));
        $this->assertFalse((new message($id))->is_done());
        $this->assertSame(0, $DB->count_records('enrol_wallet_transactions', ['userid' => $student->id]));
    }

    /**
     * Marking many messages as done from the charging page does not make the staff their receiver.
     */
    public function test_bulk_mark_done_has_no_receiver(): void {
        global $DB, $PAGE, $USER;
        if (!class_exists(\enrol_wallet\form\charger_form::class)) {
            $this->markTestSkipped('Needs enrol_wallet.');
        }

        $time = time();
        $ids = [
            $this->generator->create_message(100.0, '01011111111', $time),
            $this->generator->create_message(200.0, '01022222222', $time),
        ];
        $receiver = $this->getDataGenerator()->create_user();
        $used = $this->generator->create_message(300.0, '01033333333', $time, true);
        $DB->set_field(message::TABLE, 'receiverid', $receiver->id, ['id' => $used]);
        $this->setAdminUser();
        $url = new \core\url('/payment/gateway/transfer/result.php');
        $PAGE->set_url($url);

        \enrol_wallet\form\charger_form::mock_submit([
            'done'     => implode(',', [...$ids, $used]),
            'op'       => 'credit',
            'value'    => '10',
            'reason'   => 'Trial',
            'userlist' => (string)$receiver->id,
            'category' => '0',
            'submit'   => 'submit',
        ]);
        form::process_charges_form(new \enrol_wallet\form\charger_form(null, ['paygw_transfer' => true], 'post'), $url);

        foreach ($ids as $id) {
            $message = new message($id);
            $this->assertTrue($message->is_done());
            $this->assertEquals(0, $message->receiverid);
            $this->assertEquals($USER->id, $message->chargerid);
        }
        // Many messages are only marked, nobody is charged.
        $this->assertSame(0, $DB->count_records('enrol_wallet_transactions', ['userid' => $receiver->id]));
        // The receiver of a used message is kept.
        $this->assertEquals($receiver->id, (new message($used))->receiverid);
    }
}

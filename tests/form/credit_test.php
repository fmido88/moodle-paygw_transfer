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

namespace paygw_transfer\form;

use advanced_testcase;
use paygw_transfer\form\credit;
use paygw_transfer\local\order\order as transfer_order;
use paygw_transfer_generator;

class credit_test extends advanced_testcase {
    /**
     * The plugin generator.
     * @var paygw_transfer_generator
     */
    protected paygw_transfer_generator $generator;
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
        // The notifications of a disabled plugin are not sent.
        \core\plugininfo\paygw::enable_plugin('transfer', 1);
        $this->setAdminUser();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('paygw_transfer');
    }

    public function test_validation_valid_wallet_data() {
        $time = time();
        $this->generator->create_message(100.0, '01012345678', $time);

        $mform = new credit(null, ['type' => credit::WALLET]);
        $data = [
            'gateway' => 1, // WALLET
            'sender'  => '01012345678',
            'amount'  => 100.0,
            'day'     => $time,
        ];
        $errors = $mform->validation($data, []);
        ob_start();
        var_dump($errors);
        $this->assertEmpty($errors, ob_get_clean());
    }

    public function test_validation_invalid_sender() {
        $mform = new credit(null, ['type' => credit::WALLET]);
        $data = ['gateway' => 1, 'sender' => 'invalid', 'amount' => 100, 'day' => time()];
        $errors = $mform->validation($data, []);
        $this->assertArrayHasKey('sender', $errors);
    }

    public function test_validation_no_match() {
        $mform = new credit(null, ['type' => credit::WALLET]);
        $data = ['gateway' => 1, 'sender' => '01099999999', 'amount' => 999, 'day' => time()];
        $errors = $mform->validation($data, []);
        // The user can wait for the message.
        $this->assertEmpty($errors);
        $this->assertTrue($mform->validate_data($data));
    }

    public function test_validation_multiple_matches() {
        $time = time();
        $this->generator->create_message(100.0, '01012345678', $time);
        $this->generator->create_message(100.0, '01012345678', $time);

        $mform = new credit(null, ['type' => credit::WALLET]);
        $data = ['gateway' => 1, 'sender' => '01012345678', 'amount' => 100, 'day' => $time];
        $errors = $mform->validation($data, []);
        // Accepted, and sent to the staff when processed.
        $this->assertEmpty($errors);
    }

    public function test_multiple_matches_need_review(): void {
        global $USER;
        $time = time();
        $first = $this->generator->create_message(100.0, '01012345678', $time);
        $second = $this->generator->create_message(100.0, '01012345678', $time);
        credit::mock_submit([
            'gateway'  => 1,
            'sender'   => '01012345678',
            'amount'   => 100.0,
            'day'      => $time,
            'return'   => '/testreturn',
            'category' => 0,
        ]);

        (new credit(null, ['type' => credit::WALLET]))->process();

        $claims = \paygw_transfer\local\claims\claim::get_by_user($USER->id);
        $this->assertCount(1, $claims);
        $this->assertSame('review', reset($claims)->status);
        $this->assertSame('multiple', reset($claims)->reason);
        $this->assertFalse((new \paygw_transfer\local\messages\message($first))->is_done());
        $this->assertFalse((new \paygw_transfer\local\messages\message($second))->is_done());
    }

    public function test_validation_already_done() {
        $time = time();
        $this->generator->create_message(100.0, '01012345678', $time, true);

        $mform = new credit(null, ['type' => credit::WALLET]);
        $data = ['gateway' => 1, 'sender' => '01012345678', 'amount' => 100, 'day' => $time];
        $errors = $mform->validation($data, []);
        $this->assertArrayHasKey('sender', $errors); // usedbefore
    }

    public function test_process_wallet_topup() {
        if (!class_exists(\enrol_wallet\local\wallet\balance_op::class)) {
            $this->markTestSkipped('Needs enrol_wallet.');
        }

        $time = time();
        $msgid = $this->generator->create_message(200.0, '01012345678', $time);
        $data = [
            'gateway' => 1,
            'sender' => '01012345678',
            'amount' => 200.0,
            'day' => $time,
            'return' => '/testreturn',
            'category' => 0,
        ];
        credit::mock_submit($data);
        $mform = new credit(null, ['type' => credit::WALLET]);

        $mform->process(); // Private, test via reflection or observe DB

        $msg = new \paygw_transfer\local\messages\message($msgid);
        $this->assertTrue($msg->is_done());
    }

    // Note: Full process_payment requires enrol_wallet integration; test DB state changes

    /**
     * A transfer used by another request after the form was validated does not top up the wallet again.
     */
    public function test_transfer_is_used_once(): void {
        global $DB, $USER;
        if (!class_exists(\enrol_wallet\local\wallet\balance_op::class)) {
            $this->markTestSkipped('Needs enrol_wallet.');
        }

        $time = time();
        $this->generator->create_message(200.0, '01012345678', $time);
        credit::mock_submit([
            'gateway'  => 1,
            'sender'   => '01012345678',
            'amount'   => 200.0,
            'day'      => $time,
            'return'   => '/testreturn',
            'category' => 0,
        ]);

        // Both forms are valid: the transfer is not used yet.
        $first = new credit(null, ['type' => credit::WALLET]);
        $second = new credit(null, ['type' => credit::WALLET]);
        $this->assertNotEmpty($first->get_data());
        $this->assertNotEmpty($second->get_data());

        $first->process();
        $credits = $DB->count_records('enrol_wallet_transactions', ['userid' => $USER->id, 'type' => 'credit']);
        $this->assertGreaterThan(0, $credits);

        try {
            $second->process();
            $this->fail('The transfer must not be used again.');
        } catch (\moodle_exception $e) {
            $this->assertSame('usedbefore', $e->errorcode);
        }
        $this->assertEquals($credits, $DB->count_records('enrol_wallet_transactions', ['userid' => $USER->id, 'type' => 'credit']));
    }
}

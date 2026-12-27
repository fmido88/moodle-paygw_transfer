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

use core\exception\moodle_exception;
use paygw_transfer\local\messages\message;

/**
 * Tests of the data received by webhook.php, including repeated messages.
 *
 * @package    paygw_transfer
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_transfer\local\webhook\params
 * @covers     \paygw_transfer\local\messages\message
 */
#[\PHPUnit\Framework\Attributes\CoversClass(params::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(message::class)]
final class endpoint_test extends \advanced_testcase {
    /**
     * Set up.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
        set_config('secret', '', 'paygw_transfer');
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
     * A wallet transfer message.
     * @param string $reference
     * @return string
     */
    private function wallet_sms(string $reference = '018146640963'): string {
        return testing::mock_vodafone_cash_message(100, '01012345678', reference: $reference, temp: 'ar');
    }

    /**
     * Count the stored messages.
     * @return int
     */
    private function count_messages(): int {
        global $DB;
        return $DB->count_records(message::TABLE);
    }

    /**
     * The same message forwarded again is stored once, even after it is used.
     */
    public function test_repeated_message(): void {
        global $DB;
        $sms = $this->wallet_sms();

        $this->assertEquals(200, testing::mock_receiving_message($sms)['info']['http_code']);
        $this->assertEquals(200, testing::mock_receiving_message($sms)['info']['http_code']);
        $this->assertSame(1, $this->count_messages());

        $id = $DB->get_field(message::TABLE, 'id', []);
        (new message($id))->completed(2, 2, 'Used');

        $this->assertEquals(200, testing::mock_receiving_message($sms)['info']['http_code']);
        $this->assertSame(1, $this->count_messages());
        $this->assertTrue((new message($id))->is_done());
    }

    /**
     * Saving the same transfer returns the stored one, another reference number is another transfer.
     */
    public function test_save_by_reference(): void {
        $first = (new webhook($this->wallet_sms('111111111111')))->save();
        $same = (new webhook($this->wallet_sms('111111111111')))->save();
        $other = (new webhook($this->wallet_sms('222222222222')))->save();

        $this->assertEquals($first->id, $same->id);
        $this->assertNotEquals($first->id, $other->id);
        $this->assertSame(2, $this->count_messages());
    }

    /**
     * InstaPay messages have no reference number, the same one within seconds is the same transfer.
     */
    public function test_repeated_instapay_message(): void {
        global $DB;
        $sms = testing::mock_instapay_message(100, 'some.user');

        testing::mock_receiving_message($sms);
        testing::mock_receiving_message($sms);
        $this->assertSame(1, $this->count_messages());

        // Received long after the first one, so it is another transfer.
        $DB->set_field(message::TABLE, 'timecreated', time() - 30, []);
        testing::mock_receiving_message($sms);
        $this->assertSame(2, $this->count_messages());
    }

    /**
     * The time between two same InstaPay messages and the number of stored rows.
     * @return array
     */
    public static function sent_gap_provider(): array {
        return [
            'same second' => [0, 1],
            'ten seconds' => [10, 1],
            'eleven seconds' => [11, 2],
        ];
    }

    /**
     * When the sent times are known they are compared.
     *
     * @dataProvider sent_gap_provider
     * @param int $gap
     * @param int $rows
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('sent_gap_provider')]
    public function test_instapay_sent_times(int $gap, int $rows): void {
        global $DB;
        $time = time() - HOURSECS;
        $save = function (int $sent): message {
            $webhook = new webhook(testing::mock_instapay_message(100, 'some.user'));
            $webhook->set_time_sent($sent);
            return $webhook->save();
        };

        $save($time);
        // The time of receiving does not matter here.
        $DB->set_field(message::TABLE, 'timecreated', time() - MINSECS, []);
        $save($time + $gap);

        $this->assertSame($rows, $this->count_messages());
    }

    /**
     * The payment account and the time sent with a message are stored.
     */
    public function test_accountid_and_time_stored(): void {
        global $DB;
        $account = $this->getDataGenerator()->get_plugin_generator('core_payment')->create_payment_account();
        $id = (int)$account->get('id');
        $time = time() - HOURSECS;

        testing::mock_receiving_message($this->wallet_sms('111111111111'), ['accountid' => (string)$id, 'time' => (string)$time]);
        testing::mock_receiving_message($this->wallet_sms('222222222222'), ['accountid' => (string)($id + 100)]);

        $first = $DB->get_record(message::TABLE, ['reference' => '111111111111'], '*', MUST_EXIST);
        $this->assertEquals($id, $first->accountid);
        $this->assertEquals($time, $first->timesent);
        $second = $DB->get_record(message::TABLE, ['reference' => '222222222222'], '*', MUST_EXIST);
        $this->assertEquals(webhook::ACCOUNT_UNKNOWN, $second->accountid);
        $this->assertNull($second->timesent);
    }

    /**
     * Null, boolean and nested fields are ignored.
     */
    public function test_unexpected_json_values(): void {
        $extra = ['time' => null, 'secret' => ['nested' => ['value' => 1]], 'flag' => true];

        $response = testing::mock_receiving_message($this->wallet_sms(), $extra);

        $this->assertEquals(200, $response['info']['http_code']);
        $this->assertSame('', $response['error']);
        $this->assertSame(1, $this->count_messages());

        params::set_php_input(json_encode($extra + ['message' => 'Text', 'timesent' => false]));
        $params = new params();
        $this->assertSame('Text', $params->get_message());
        $this->assertNull($params->get_secret());
        $this->assertNull($params->get_time_sent());
    }

    /**
     * Values of the message field which are not text.
     * @return array
     */
    public static function not_text_provider(): array {
        return [
            'null' => [null],
            'boolean' => [true],
            'nested' => [['text' => 'something']],
            'empty' => ['   '],
        ];
    }

    /**
     * A message that is not text is the same as a missing one.
     *
     * @dataProvider not_text_provider
     * @param mixed $value
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('not_text_provider')]
    public function test_message_not_text(mixed $value): void {
        params::set_php_input(json_encode(['message' => $value]));

        $this->expectException(moodle_exception::class);
        (new params())->get_message();
    }

    /**
     * The message may be sent as msg.
     */
    public function test_msg_field(): void {
        $response = testing::mock_receiving_message('', ['message' => null, 'msg' => $this->wallet_sms()]);

        $this->assertEquals(200, $response['info']['http_code']);
        $this->assertSame(1, $this->count_messages());
    }

    /**
     * Request bodies without a message.
     * @return array
     */
    public static function bad_body_provider(): array {
        return [
            'invalid JSON' => ['{"message": "You have received'],
            'missing message' => ['{"other": "You have received 100 EGP from 01012345678"}'],
            'empty body' => [''],
            'JSON number' => ['5'],
        ];
    }

    /**
     * A bad request is refused and nothing is stored.
     *
     * @dataProvider bad_body_provider
     * @param string $body
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('bad_body_provider')]
    public function test_bad_request(string $body): void {
        global $CFG;
        params::set_php_input($body);

        ob_start();
        require("{$CFG->dirroot}/payment/gateway/transfer/webhook.php");
        $output = ob_get_clean();

        $this->assertEquals(400, webhook::get_response_code());
        $this->assertStringContainsString('ERROR: ', $output);
        $this->assertSame(0, $this->count_messages());
    }
}

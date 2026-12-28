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

namespace paygw_transfer\local\sync;

use core\exception\moodle_exception;
use core\task\manager;
use paygw_transfer\external\report;
use paygw_transfer\form\credit;
use paygw_transfer\local\messages\message;
use paygw_transfer\local\order\order;
use paygw_transfer\local\webhook\testing;
use paygw_transfer\task\sync_message;
use paygw_transfer_generator;

/**
 * Tests of telling the other sites that a transfer is used.
 *
 * @package    paygw_transfer
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_transfer\local\sync\sync
 */
#[\PHPUnit\Framework\Attributes\CoversClass(sync::class)]
final class sync_test extends \advanced_testcase {
    /** The first other site. */
    private const SITE_A = 'https://a.example.com';

    /** The second other site. */
    private const SITE_B = 'https://b.example.com/moodle';

    /** The token of the first other site. */
    private const TOKEN_A = 'aaaa1111secrettoken';

    /** The token of the second other site. */
    private const TOKEN_B = 'bbbb2222secrettoken';

    /**
     * The plugin generator.
     * @var paygw_transfer_generator
     */
    protected paygw_transfer_generator $generator;

    /**
     * Set up.
     */
    public function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/filelib.php');
        $this->resetAfterTest(true);
        // The notifications of a disabled plugin are not sent.
        \core\plugininfo\paygw::enable_plugin('transfer', 1);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('paygw_transfer');
        set_config('limitbetween', 0, 'paygw_transfer');
    }

    /**
     * Set the two other sites.
     */
    private function configure_sites(): void {
        $list = self::SITE_A . ' ' . self::TOKEN_A . "\n" . self::SITE_B . ' ' . self::TOKEN_B;
        set_config('othersites', $list, 'paygw_transfer');
    }

    /**
     * Valid lists of sites.
     * @return array
     */
    public static function valid_sites_provider(): array {
        $two = ['https://a.example.com' => 'abc123', 'http://b.example.com/moodle' => 'DEF456'];
        return [
            'empty' => ['', []],
            'only blank lines' => ["\n \r\n\t\n", []],
            'two lines' => ["https://a.example.com abc123\nhttp://b.example.com/moodle DEF456", $two],
            'blank lines' => ["\nhttps://a.example.com abc123\n\n   \nhttp://b.example.com/moodle DEF456\n\n", $two],
            'windows line ends' => ["https://a.example.com abc123\r\nhttp://b.example.com/moodle DEF456\r\n", $two],
            'trailing slash' => ["https://a.example.com/ abc123\nhttp://b.example.com/moodle/ DEF456", $two],
            'many spaces' => ["  https://a.example.com \t  abc123  \nhttp://b.example.com/moodle   DEF456", $two],
        ];
    }

    /**
     * Valid lines are parsed.
     *
     * @dataProvider valid_sites_provider
     * @param string $text
     * @param array $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('valid_sites_provider')]
    public function test_parse_sites_valid(string $text, array $expected): void {
        $result = sync::parse_sites($text);

        $this->assertSame($expected, $result['sites']);
        $this->assertSame([], $result['errors']);
    }

    /**
     * Lines that are not valid.
     * @return array
     */
    public static function invalid_sites_provider(): array {
        return [
            'missing token' => ['https://a.example.com'],
            'too many parts' => ['https://a.example.com secrettoken more'],
            'no scheme' => ['a.example.com secrettoken'],
            'bad scheme' => ['ftp://a.example.com secrettoken'],
            'bad url' => ['https://a.example.com/<script> secrettoken'],
            'bad token' => ['https://a.example.com secrettoken-!'],
            'token first' => ['secrettoken https://a.example.com'],
        ];
    }

    /**
     * A line that is not valid is reported without its token, and does not stop the valid ones.
     *
     * @dataProvider invalid_sites_provider
     * @param string $line
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_sites_provider')]
    public function test_parse_sites_invalid(string $line): void {
        $result = sync::parse_sites("\n$line\nhttps://good.example.com abc123");

        $this->assertSame(['https://good.example.com' => 'abc123'], $result['sites']);
        // Only the number of the line, as it may hold a token.
        $this->assertSame([2], $result['errors']);
    }

    /**
     * A site does not tell itself.
     */
    public function test_get_sites_skips_own_site(): void {
        global $CFG;
        set_config('othersites', "{$CFG->wwwroot}/ owntoken\n" . self::SITE_A . ' ' . self::TOKEN_A, 'paygw_transfer');

        $this->assertSame([self::SITE_A => self::TOKEN_A], sync::get_sites());
    }

    /**
     * Nothing is queued without other sites.
     */
    public function test_no_sites_nothing_queued(): void {
        $this->setAdminUser();
        $this->assertSame([], sync::get_sites());

        (new message($this->generator->create_message()))->completed();
        report::mark_done($this->generator->create_message(), true);

        $this->assertCount(0, manager::get_adhoc_tasks(sync_message::class));
    }

    /**
     * Check that there is exactly one task for each of the two sites with the data of this message.
     *
     * @param int $messageid
     * @param string $reference
     */
    private function assert_one_task_per_site(int $messageid, string $reference): void {
        $message = new message($messageid);
        $sites = [];
        foreach (manager::get_adhoc_tasks(sync_message::class) as $task) {
            $data = $task->get_custom_data();
            $sites[] = $data->site;
            $this->assertEquals($messageid, $data->messageid);
            $this->assertSame($message->sender, $data->sender);
            $this->assertEquals($message->get_amount(), $data->amount);
            $this->assertSame($reference, $data->reference);
            $this->assertEquals($message->timecreated, $data->timecreated);
            $this->assertStringNotContainsString('secrettoken', json_encode($data));
        }

        sort($sites);
        $this->assertSame([self::SITE_A, self::SITE_B], $sites);
    }

    /**
     * Completing a message twice queues one task for each site.
     */
    public function test_completed_twice_queues_once(): void {
        $this->configure_sites();
        $this->setAdminUser();
        $id = $this->generator->create_message(250.0, 'some.user', time() - HOURSECS);
        $message = new message($id);

        $message->completed();
        $message->completed();

        $this->assert_one_task_per_site($id, '');
    }

    /**
     * Claiming an order through the credit form completes the message two times, but queues once.
     */
    public function test_order_claim_through_form_queues_once(): void {
        $this->configure_sites();
        $this->setUser($this->getDataGenerator()->create_user());
        $time = time();
        $orderid = $this->generator->create_order();
        $id = $this->generator->create_message(250.0, '01012345678', $time);

        $date = usergetdate($time);
        credit::mock_submit([
            'gateway' => '1',
            'sender'  => '01012345678',
            'amount'  => '250',
            'day'     => ['day' => (string)$date['mday'], 'month' => (string)$date['mon'], 'year' => (string)$date['year']],
            'orderid' => (string)$orderid,
        ]);
        $form = new credit(null, ['type' => credit::PAYMENT, 'orderid' => $orderid]);
        $this->assertNotNull($form->get_data());
        // The answers of the two sites, asked before paying.
        \curl::mock_response('{"status":"done"}');
        \curl::mock_response('{"status":"done"}');
        $form->process();

        $this->assertTrue((new order($orderid))->is_success());
        // All the wallet messages of the generator have this reference.
        $this->assert_one_task_per_site($id, '018146640963');
    }

    /**
     * A user who charges the own wallet with a transfer tells the other sites.
     */
    public function test_wallet_claim_through_form_queues_once(): void {
        if (!class_exists(\enrol_wallet\local\wallet\balance_op::class)) {
            $this->markTestSkipped('Needs enrol_wallet.');
        }

        $this->configure_sites();
        $this->setUser($this->getDataGenerator()->create_user());
        $time = time();
        $id = $this->generator->create_message(200.0, '01012345678', $time);

        $date = usergetdate($time);
        credit::mock_submit([
            'gateway'  => '1',
            'sender'   => '01012345678',
            'amount'   => '200',
            'day'      => ['day' => (string)$date['mday'], 'month' => (string)$date['mon'], 'year' => (string)$date['year']],
            'return'   => '/testreturn',
            'category' => '0',
        ]);
        $form = new credit(null, ['type' => credit::WALLET]);
        $this->assertNotNull($form->get_data());
        // The answers of the two sites, asked before paying.
        \curl::mock_response('{"status":"done"}');
        \curl::mock_response('{"status":"done"}');
        $form->process();

        $this->assertTrue((new message($id))->is_done());
        $this->assert_one_task_per_site($id, '018146640963');
    }

    /**
     * Paying an order with a message queues one task for each site.
     */
    public function test_pay_with_message_queues_once(): void {
        $this->configure_sites();
        $this->setUser($this->getDataGenerator()->create_user());
        $id = $this->generator->create_message(250.0);

        (new order($this->generator->create_order()))->pay_with_message($id);

        $this->assert_one_task_per_site($id, '018146640963');
    }

    /**
     * Marking a message as done by a manager queues one task for each site.
     */
    public function test_mark_done_queues(): void {
        $this->configure_sites();
        $this->setAdminUser();
        $id = $this->generator->create_message(120.0, 'some.user');

        report::mark_done($id, true);

        $this->assert_one_task_per_site($id, '');
    }

    /**
     * Marking a message as not done tells nobody.
     */
    public function test_mark_undone_queues_nothing(): void {
        $this->configure_sites();
        $this->setAdminUser();
        $id = $this->generator->create_message(100.0, 'some.user', null, true);

        report::mark_done($id, false);

        $this->assertCount(0, manager::get_adhoc_tasks(sync_message::class));
    }

    /**
     * Create a wallet message with a reference number.
     *
     * @param string $reference
     * @param int $time
     * @return int the message id.
     */
    private function create_referenced_message(string $reference, int $time): int {
        global $DB;
        $id = $this->generator->create_message(100.0, '01012345678', $time);
        $text = testing::mock_vodafone_cash_message(100.0, '01012345678', reference: $reference, temp: 'en');
        $DB->set_field(message::TABLE, 'message', $text, ['id' => $id]);

        return $id;
    }

    /**
     * Receive the news that a transfer of 100 is used.
     *
     * @param string $sender
     * @param int $time the time of the transfer in the calling site.
     * @param string $origin
     * @param string $reference
     * @return string the status.
     */
    private function receive(string $sender, int $time, string $origin, string $reference = ''): string {
        return sync::receive(
            $sender,
            100.0,
            $time - sync::PERIOD,
            $time + sync::PERIOD,
            'Used in another site',
            $reference,
            $origin
        );
    }

    /**
     * With a reference number the time does not matter, and another reference is never used.
     */
    public function test_receive_by_reference(): void {
        $time = time();
        $old = $this->create_referenced_message('111111111111', $time - 10 * DAYSECS);
        $new = $this->create_referenced_message('222222222222', $time);

        $this->assertSame(sync::NOTFOUND, $this->receive('01012345678', $time, 'origin1', '333333333333'));
        $this->assertFalse((new message($old))->is_done());
        $this->assertFalse((new message($new))->is_done());

        $this->assertSame(sync::DONE, $this->receive('01012345678', $time, 'origin2', '111111111111'));
        $this->assertTrue((new message($old))->is_done());
        $this->assertFalse((new message($new))->is_done());

        // The only message with this reference is used, the other one stays unused.
        $this->assertSame(sync::USEDBEFORE, $this->receive('01012345678', $time, 'origin3', '111111111111'));
        $this->assertFalse((new message($new))->is_done());
    }

    /**
     * Without a reference number the nearest unused message in the time window is used.
     */
    public function test_receive_nearest_in_window(): void {
        $time = time();
        $earlier = $this->generator->create_message(100.0, 'some.user', $time - 2 * HOURSECS);
        $nearest = $this->generator->create_message(100.0, 'some.user', $time + 10 * MINSECS);
        $outside = $this->generator->create_message(100.0, 'some.user', $time - 20 * DAYSECS);

        $this->assertSame(sync::DONE, $this->receive('some.user', $time, 'origin1'));
        $this->assertTrue((new message($nearest))->is_done());
        $this->assertFalse((new message($earlier))->is_done());

        $this->assertSame(sync::DONE, $this->receive('some.user', $time, 'origin2'));
        $this->assertTrue((new message($earlier))->is_done());

        $this->assertSame(sync::USEDBEFORE, $this->receive('some.user', $time, 'origin3'));
        $this->assertFalse((new message($outside))->is_done());
    }

    /**
     * A repeated call does not use another transfer, another one does.
     */
    public function test_receive_same_origin_once(): void {
        global $DB;
        $time = time();
        $this->generator->create_message(100.0, 'some.user', $time);
        $this->generator->create_message(100.0, 'some.user', $time);

        $this->assertSame(sync::DONE, $this->receive('some.user', $time, 'origin1'));
        $this->assertSame(sync::DONE, $this->receive('some.user', $time, 'origin1'));
        $this->assertSame(1, $DB->count_records(message::TABLE, ['done' => 1]));

        $this->assertSame(sync::DONE, $this->receive('some.user', $time, 'origin2'));
        $this->assertSame(2, $DB->count_records(message::TABLE, ['done' => 1]));

        $this->assertSame(sync::USEDBEFORE, $this->receive('some.user', $time, 'origin3'));
        $this->assertSame(0, $DB->count_records(message::TABLE, ['origin' => 'origin3']));
    }

    /**
     * No message with this data.
     */
    public function test_receive_notfound(): void {
        $time = time();
        $id = $this->generator->create_message(100.0, 'some.user', $time);

        $this->assertSame(sync::NOTFOUND, $this->receive('other.user', $time, 'origin1'));
        $this->assertSame(sync::NOTFOUND, $this->receive('some.user', $time + 3 * DAYSECS, 'origin1'));
        $this->assertFalse((new message($id))->is_done());
    }

    /**
     * The site that is told does not tell the others.
     */
    public function test_receive_queues_nothing(): void {
        $this->configure_sites();
        $time = time();
        $this->generator->create_message(100.0, 'some.user', $time);

        $this->assertSame(sync::DONE, $this->receive('some.user', $time, 'origin1'));

        $this->assertCount(0, manager::get_adhoc_tasks(sync_message::class));
    }

    /**
     * A message marked as not used again can be marked by the same origin.
     */
    public function test_set_undone_clears_origin(): void {
        $time = time();
        $id = $this->generator->create_message(100.0, 'some.user', $time);
        $this->assertSame(sync::DONE, $this->receive('some.user', $time, 'origin1'));
        $this->assertSame('origin1', (new message($id))->origin);

        $message = new message($id);
        $message->set_done(false);
        $message->update();
        $this->assertNull((new message($id))->origin);

        $this->assertSame(sync::DONE, $this->receive('some.user', $time, 'origin1'));
        $this->assertTrue((new message($id))->is_done());
    }

    /**
     * A long subject is cut to the size of its field.
     */
    public function test_receive_cuts_subject(): void {
        $time = time();
        $id = $this->generator->create_message(100.0, 'some.user', $time);
        $subject = str_repeat('س', 300);

        $status = sync::receive('some.user', 100.0, $time - 10, $time + 10, $subject, '', 'origin1');

        $this->assertSame(sync::DONE, $status);
        $this->assertSame(str_repeat('س', 255), (new message($id))->subject);
    }

    /**
     * The data of a task.
     * @return \stdClass
     */
    private function task_data(): \stdClass {
        return (object)[
            'messageid'   => 5,
            'sender'      => '01012345678',
            'amount'      => 100.0,
            'reference'   => '018146640963',
            'timecreated' => time(),
        ];
    }

    /**
     * The known answers of the other site.
     * @return array
     */
    public static function status_provider(): array {
        return [
            'done' => [sync::DONE],
            'notfound' => [sync::NOTFOUND],
            'usedbefore' => [sync::USEDBEFORE],
        ];
    }

    /**
     * The status answered by the other site is returned.
     *
     * @dataProvider status_provider
     * @param string $status
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('status_provider')]
    public function test_send_returns_status(string $status): void {
        \curl::mock_response(json_encode(['status' => $status]));

        $this->assertSame($status, sync::send(self::SITE_A, self::TOKEN_A, $this->task_data(), 'Subject'));
    }

    /**
     * Answers that are not a success.
     * @return array
     */
    public static function failed_answer_provider(): array {
        return [
            'invalid token' => [
                '{"exception":"moodle_exception","errorcode":"invalidtoken","message":"Invalid token"}',
                'Invalid token',
            ],
            'html' => ['<html><body>Error</body></html>', 'HTTP 200'],
            'empty' => ['', 'HTTP 200'],
            'unknown status' => ['{"status":"ok"}', 'HTTP 200'],
        ];
    }

    /**
     * Only a known status is a success, and the error does not show the token.
     *
     * @dataProvider failed_answer_provider
     * @param string $response
     * @param string $reason
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('failed_answer_provider')]
    public function test_send_failure(string $response, string $reason): void {
        \curl::mock_response($response);

        try {
            sync::send(self::SITE_A, self::TOKEN_A, $this->task_data(), 'Subject');
            $this->fail('This answer is not a success.');
        } catch (moodle_exception $e) {
            $this->assertSame('syncfailed', $e->errorcode);
            $this->assertStringContainsString($reason, $e->getMessage());
            $this->assertStringContainsString(self::SITE_A, $e->getMessage());
            $this->assertStringNotContainsString(self::TOKEN_A, $e->getMessage() . $e->debuginfo);
        }
    }
}

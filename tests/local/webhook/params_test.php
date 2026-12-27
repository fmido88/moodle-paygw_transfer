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

/**
 * Tests of the time and the payment account sent with a message.
 *
 * @package    paygw_transfer
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_transfer\local\webhook\params
 */
#[\PHPUnit\Framework\Attributes\CoversClass(params::class)]
final class params_test extends \advanced_testcase {
    /**
     * Set up.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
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
     * Get the parameters of a request.
     * @param array $data
     * @return params
     */
    private function make(array $data): params {
        params::set_php_input(json_encode($data + ['message' => 'Text']));
        return new params();
    }

    /**
     * Ways of sending a time of one hour ago.
     * @return array
     */
    public static function time_format_provider(): array {
        return [
            'seconds' => ['time', 'seconds'],
            'milliseconds' => ['time', 'milliseconds'],
            'date string' => ['time', 'date'],
            'timesent field' => ['timesent', 'seconds'],
            'sentStamp field' => ['sentStamp', 'milliseconds'],
        ];
    }

    /**
     * The time is read from all these formats.
     *
     * @dataProvider time_format_provider
     * @param string $field
     * @param string $format
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('time_format_provider')]
    public function test_time_formats(string $field, string $format): void {
        $time = time() - HOURSECS;
        $value = match ($format) {
            'seconds' => (string)$time,
            'milliseconds' => $time . '123',
            'date' => gmdate('Y-m-d\TH:i:s\Z', $time),
        };

        $this->assertSame($time, $this->make([$field => $value])->get_time_sent());
    }

    /**
     * Times that cannot be right.
     * @return array
     */
    public static function wrong_time_provider(): array {
        return [
            'future' => [10 * MINSECS, null],
            'older than 30 days' => [-31 * DAYSECS, null],
            'garbage' => [null, 'not a time'],
            'empty' => [null, ''],
        ];
    }

    /**
     * A wrong time is ignored.
     *
     * @dataProvider wrong_time_provider
     * @param int|null $offset from now, null to use the text.
     * @param string|null $text
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('wrong_time_provider')]
    public function test_wrong_time(?int $offset, ?string $text): void {
        $value = $offset === null ? $text : (string)(time() + $offset);

        $this->assertNull($this->make(['time' => $value])->get_time_sent());
    }

    /**
     * No time is sent.
     */
    public function test_missing_time(): void {
        $this->assertNull($this->make([])->get_time_sent());
    }

    /**
     * Values of the account id.
     * @return array
     */
    public static function accountid_provider(): array {
        return [
            'missing' => [null, null],
            'empty' => ['', null],
            'text' => ['abc', webhook::ACCOUNT_UNKNOWN],
            'number' => ['5', 5],
        ];
    }

    /**
     * The account id is read.
     *
     * @dataProvider accountid_provider
     * @param string|null $value
     * @param int|null $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('accountid_provider')]
    public function test_accountid(?string $value, ?int $expected): void {
        $data = $value === null ? [] : ['accountid' => $value];

        $this->assertSame($expected, $this->make($data)->get_accountid());
    }

    /**
     * An account that does not exist is stored as unknown.
     */
    public function test_set_accountid(): void {
        $account = $this->getDataGenerator()->get_plugin_generator('core_payment')->create_payment_account();
        $webhook = new webhook(testing::mock_instapay_message(100, 'some.user'), false);

        $this->assertNull($webhook->get_accountid());

        $webhook->set_accountid((int)$account->get('id'));
        $this->assertSame((int)$account->get('id'), $webhook->get_accountid());

        $webhook->set_accountid((int)$account->get('id') + 100);
        $this->assertSame(webhook::ACCOUNT_UNKNOWN, $webhook->get_accountid());
        $this->assertEquals(webhook::ACCOUNT_UNKNOWN, $webhook->save()->accountid);
    }
}

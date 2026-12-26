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

use core\exception\coding_exception;

/**
 * Tests of parsing the forwarded messages.
 *
 * @package    paygw_transfer
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_transfer\local\webhook\webhook
 */
#[\PHPUnit\Framework\Attributes\CoversClass(webhook::class)]
final class parsing_test extends \advanced_testcase {
    /**
     * Set up.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
        set_config('secret', '', 'paygw_transfer');
    }

    /**
     * Messages with their amount and sender.
     * @return array
     */
    public static function amount_provider(): array {
        return [
            'Arabic thousands' => ['تم استلام مبلغ 3,255 جنيه من رقم 01012345678', 3255.0, '01012345678'],
            'Arabic thousands with decimals' => ['تم استلام مبلغ 1,500.50 جنيه من رقم 01012345678', 1500.5, '01012345678'],
            'English thousands' => ['You have received EGP 3,255 from 01012345678', 3255.0, '01012345678'],
            'English thousands with decimals' => ['You have received 1,500.50 EGP from 01012345678', 1500.5, '01012345678'],
            'misspelled received' => [
                'You have receieved EGP 220.00 from Test Payer (01012345678) on your wallet',
                220.0,
                '01012345678',
            ],
            'mixed case InstaPay' => ['You have received 100 EGP from Some.User@InstaPay', 100.0, 'some.user'],
        ];
    }

    /**
     * The amount and the sender are extracted.
     *
     * @dataProvider amount_provider
     * @param string $text
     * @param float $amount
     * @param string $sender
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('amount_provider')]
    public function test_amount_and_sender(string $text, float $amount, string $sender): void {
        $webhook = new webhook($text);

        $this->assertEquals($amount, $webhook->get_amount());
        $this->assertSame($sender, $webhook->get_sender());
    }

    /**
     * Messages that contain the remaining balance.
     * @return array
     */
    public static function balance_provider(): array {
        $arabic = 'تم استلام مبلغ 100 جنيه من رقم 01012345678 ';
        return [
            'Arabic with colon' => [$arabic . 'رصيدك الحالي: 4321.75', '4321', '.75'],
            'Arabic without colon' => [$arabic . 'رصيدك الحالي 4321.75', '4321', '.75'],
            'Arabic alef maqsura with colon' => [$arabic . 'رصيدك الحالى: 4321.75', '4321', '.75'],
            'Arabic alef maqsura without colon' => [$arabic . 'رصيدك الحالى 4321.75', '4321', '.75'],
            'English available balance' => [
                'You have received EGP 100 from 01012345678. Available Balance: 900.50',
                '900',
                '.50',
            ],
        ];
    }

    /**
     * No part of the balance stays in the stored message.
     *
     * @dataProvider balance_provider
     * @param string $text
     * @param string $integer
     * @param string $decimals
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('balance_provider')]
    public function test_balance_removed(string $text, string $integer, string $decimals): void {
        $webhook = new webhook($text);

        $this->assertEquals(100.0, $webhook->get_amount());
        $this->assertStringNotContainsString($integer, $webhook->get_message());
        $this->assertStringNotContainsString($decimals, $webhook->get_message());
        $this->assertStringContainsString('01012345678', $webhook->get_message());
    }

    /**
     * Messages that are not about received money.
     * @return array
     */
    public static function not_received_provider(): array {
        return [
            'outgoing' => ['تم تحويل مبلغ 200 جنيه الى رقم 01012345678'],
            'outgoing with decimals' => ['تم تحويل مبلغ 200.00 جنيه الى رقم 01012345678'],
            'collect request' => ['You have received a collect request from someone@instapay'],
            'collect request with amount' => ['You have received a collect request of EGP 150.00 from someone@instapay'],
        ];
    }

    /**
     * Sent and requested money gives no amount. Under PHPUnit no amount throws an exception.
     *
     * @dataProvider not_received_provider
     * @param string $text
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('not_received_provider')]
    public function test_not_received_money(string $text): void {
        $this->expectException(coding_exception::class);
        $this->expectExceptionMessage('Cannot extract the amount');
        new webhook($text);
    }

    /**
     * Messages with their operation number.
     * @return array
     */
    public static function reference_provider(): array {
        return [
            'Arabic' => ['تاريخ العملية 21:17 26-03-05 رقم العملية 018146640963.', '018146640963'],
            'Arabic with colon' => ['رقم العملية: 123456789', '123456789'],
            'Ref' => ['Ref: 1234567 Available Balance: 10', '1234567'],
            'Reference number' => ['Reference number: 7654321', '7654321'],
            'Reference number without colon' => ['Reference number 7654321', '7654321'],
            'InstaPay has none' => ['You have received 100 EGP from some.user@instapay', ''],
        ];
    }

    /**
     * The operation number is extracted.
     *
     * @dataProvider reference_provider
     * @param string $text
     * @param string $reference
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('reference_provider')]
    public function test_extract_reference(string $text, string $reference): void {
        $this->assertSame($reference, webhook::extract_reference($text));
    }
}

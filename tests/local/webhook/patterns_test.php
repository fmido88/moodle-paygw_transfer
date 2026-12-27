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

use paygw_transfer\admin\admin_setting_patterns;
use paygw_transfer\local\messages\message;
use paygw_transfer\local\utils\utils;
use paygw_transfer\task\process_message;

/**
 * Tests of the patterns added by the administrator and of the states of the messages.
 *
 * @package    paygw_transfer
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_transfer\local\webhook\patterns
 * @covers     \paygw_transfer\admin\admin_setting_patterns
 */
#[\PHPUnit\Framework\Attributes\CoversClass(patterns::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(admin_setting_patterns::class)]
final class patterns_test extends \advanced_testcase {
    /** A message in a format that the plugin does not know. */
    private const NEW_WALLET = 'Got 120.50 pounds, sender is 01012345678. Op#99887766. Purse now 4321.75';

    /**
     * Set up.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
        set_config('secret', '', 'paygw_transfer');
    }

    /**
     * Set the patterns of the new format.
     */
    private function set_new_patterns(): void {
        set_config('pattern_amount', 'Got (\d+(?:\.\d+)?) pounds', 'paygw_transfer');
        set_config('pattern_wallet', 'sender is (01\d{9})', 'paygw_transfer');
        set_config('pattern_instapay', 'handle ([\w.\-]+) via', 'paygw_transfer');
        set_config('pattern_reference', 'Op#(\d+)', 'paygw_transfer');
        set_config('pattern_balance', 'Purse now [\d.]+', 'paygw_transfer');
    }

    /**
     * Lines with a text that they must match.
     * @return array
     */
    public static function valid_line_provider(): array {
        return [
            'bare' => ['from (\d+)', 'FROM 55', '55'],
            'delimited' => ['/from (\d+)/i', 'From 55', '55'],
            'bare with a slash' => ['ref/(\d+)', 'ref/123', '123'],
            'bare with an escaped slash' => ['ref\/(\d+)', 'ref/123', '123'],
            'windows line ends' => ["from (\d+)\r", 'from 55', '55'],
            'unicode' => ['مبلغ (\d+)', 'مبلغ 70', '70'],
        ];
    }

    /**
     * A valid line is parsed into a working pattern.
     *
     * @dataProvider valid_line_provider
     * @param string $line
     * @param string $text
     * @param string $value
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('valid_line_provider')]
    public function test_parse_valid(string $line, string $text, string $value): void {
        $result = patterns::parse(patterns::AMOUNT, "\n  $line  \n\n");

        $this->assertSame([], $result['errors']);
        $this->assertCount(1, $result['patterns']);
        $this->assertSame(1, preg_match($result['patterns'][0], $text, $matches));
        $this->assertSame($value, $matches[1]);
    }

    /**
     * Wrong lines.
     * @return array
     */
    public static function invalid_line_provider(): array {
        return [
            'not closed group' => [patterns::AMOUNT, 'from ('],
            'no group' => [patterns::AMOUNT, 'from \d+'],
            'non capturing group only' => [patterns::WALLET, 'from (?:\d+)'],
            'no group for instapay' => [patterns::INSTAPAY, 'by \w+'],
            'no group for reference' => [patterns::REFERENCE, 'Op \d+'],
            'matches empty text' => [patterns::AMOUNT, '(\d*)'],
            'balance matches empty text' => [patterns::BALANCE, '\d*'],
            'ignore matches empty text' => [patterns::IGNORE, 'a|'],
        ];
    }

    /**
     * A wrong line is reported by its number and does not stop the others.
     *
     * @dataProvider invalid_line_provider
     * @param string $type
     * @param string $line
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid_line_provider')]
    public function test_parse_invalid(string $type, string $line): void {
        $result = patterns::parse($type, "\nxyz (\d+)\n$line");

        $this->assertSame([3], $result['errors']);
        $this->assertCount(1, $result['patterns']);
    }

    /**
     * The balance and the ignore patterns need no group.
     */
    public function test_parse_without_group(): void {
        foreach ([patterns::BALANCE, patterns::IGNORE] as $type) {
            $result = patterns::parse($type, 'special offer');

            $this->assertSame([], $result['errors']);
            $this->assertCount(1, $result['patterns']);
        }
    }

    /**
     * A wrong pattern cannot be saved in the settings.
     */
    public function test_setting_validation(): void {
        $amount = new admin_setting_patterns(patterns::AMOUNT);
        $ignore = new admin_setting_patterns(patterns::IGNORE);

        $this->assertTrue($amount->validate(''));
        $this->assertTrue($amount->validate("from (\d+)\n/to (\d+)/"));
        $this->assertTrue($ignore->validate('special offer'));
        $this->assertSame(
            get_string('pattern_invalidgroup', 'paygw_transfer', '2, 3'),
            $amount->validate("from (\d+)\nfrom \d+\n(")
        );
        $this->assertSame(get_string('pattern_invalid', 'paygw_transfer', '1'), $ignore->validate('('));
    }

    /**
     * The patterns of the administrator read a new format of a wallet message.
     */
    public function test_new_wallet_format(): void {
        $unknown = new webhook(self::NEW_WALLET, false, false);
        $this->assertSame(webhook::STATE_UNREAD, $unknown->get_state());

        $this->set_new_patterns();
        $webhook = new webhook(self::NEW_WALLET);

        $this->assertSame(webhook::STATE_READ, $webhook->get_state());
        $this->assertEquals(120.5, $webhook->get_amount());
        $this->assertSame('01012345678', $webhook->get_sender());
        $this->assertSame('99887766', $webhook->get_reference());
        $this->assertSame('99887766', webhook::extract_reference(self::NEW_WALLET));
        $this->assertStringNotContainsString('4321', $webhook->get_message());
        $this->assertStringNotContainsString('Purse now', $webhook->get_message());
    }

    /**
     * The patterns of the administrator read a new format of an InstaPay message.
     */
    public function test_new_instapay_format(): void {
        $this->set_new_patterns();

        $message = (new webhook('Got 80 pounds on your handle Some.User via app'))->save();

        $this->assertEquals(80, $message->get_amount());
        $this->assertSame('some.user', $message->sender);
        $this->assertSame(utils::GATEWAY_INSTAPAY, $message->get_gateway());
    }

    /**
     * The built-in patterns are kept.
     */
    public function test_builtin_patterns_kept(): void {
        $this->set_new_patterns();

        $webhook = new webhook(testing::mock_vodafone_cash_message(150, '01012345678', temp: 'ar', balance: 782));

        $this->assertEquals(150, $webhook->get_amount());
        $this->assertSame('01012345678', $webhook->get_sender());
        $this->assertSame('018146640963', $webhook->get_reference());
        $this->assertStringNotContainsString('782', $webhook->get_message());
    }

    /**
     * An ignored message is saved and nobody can use it.
     */
    public function test_ignored_message(): void {
        set_config('pattern_ignore', 'special offer', 'paygw_transfer');

        $webhook = new webhook('You have received 100 EGP from 01012345678 as a special offer', false, false);
        $this->assertSame(webhook::STATE_OTHER, $webhook->get_state());
        $this->assertEquals(0, $webhook->get_amount());

        $message = $webhook->save();
        process_message::queue($message);

        $this->assertSame([], message::get_message_records(100.0, '01012345678'));
        $this->assertFalse($message->reread());
        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(process_message::class));
    }

    /**
     * An unknown format is saved as not read, and read again after adding its pattern.
     */
    public function test_reread(): void {
        $message = (new webhook(self::NEW_WALLET, false, false))->save();
        $this->assertEquals(webhook::STATE_UNREAD, $message->state);
        $this->assertFalse($message->reread());

        $this->set_new_patterns();

        $this->assertTrue($message->reread());

        $message = new message($message->id);
        $this->assertEquals(webhook::STATE_READ, $message->state);
        $this->assertEquals(120.5, $message->get_amount());
        $this->assertSame('01012345678', $message->sender);
        $this->assertSame('99887766', $message->reference);
        $this->assertStringNotContainsString('4321', $message->message);
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(process_message::class));
        // It is read already.
        $this->assertFalse($message->reread());
    }

    /**
     * A used message is not read again.
     */
    public function test_reread_used_message(): void {
        $message = (new webhook(self::NEW_WALLET, false, false))->save();
        $message->completed(2, 2);
        $this->set_new_patterns();

        $this->assertFalse($message->reread());
        $this->assertEquals(webhook::STATE_UNREAD, (new message($message->id))->state);
    }
}

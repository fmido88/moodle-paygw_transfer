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

namespace paygw_transfer\admin;

/**
 * Tests of the setting of the other sites.
 *
 * @package    paygw_transfer
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_transfer\admin\admin_setting_othersites
 */
#[\PHPUnit\Framework\Attributes\CoversClass(admin_setting_othersites::class)]
final class othersites_setting_test extends \advanced_testcase {
    /**
     * Set up.
     */
    public function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest(true);
    }

    /**
     * The setting as defined in settings.php.
     * @return admin_setting_othersites
     */
    private function get_setting(): admin_setting_othersites {
        return new admin_setting_othersites('paygw_transfer/othersites', 'Other sites', '', '', PARAM_RAW_TRIMMED);
    }

    /**
     * Lists that are accepted.
     * @return array
     */
    public static function good_list_provider(): array {
        return [
            'empty' => [''],
            'one site' => ['https://a.example.com abc123'],
            'two sites' => ["https://a.example.com abc123\r\nhttps://b.example.com/moodle def456"],
        ];
    }

    /**
     * A browser sends the line end if the admin presses enter after the last line.
     */
    public function test_validate_list_ending_with_new_line(): void {
        $this->assertTrue($this->get_setting()->validate("https://a.example.com abc123\r\n"));
    }

    /**
     * A good list is accepted.
     *
     * @dataProvider good_list_provider
     * @param string $data
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('good_list_provider')]
    public function test_validate_good_list(string $data): void {
        $this->assertTrue($this->get_setting()->validate($data));
    }

    /**
     * A bad line is refused and named without its token.
     */
    public function test_validate_bad_line(): void {
        $result = $this->get_setting()->validate("https://a.example.com abc123\nhttps://b.example.com secret-token!");

        $this->assertSame(get_string('othersites_invalid', 'paygw_transfer', '2'), $result);
    }

    /**
     * A refused list is not saved.
     */
    public function test_bad_list_not_saved(): void {
        $result = $this->get_setting()->write_setting('not-a-site');

        $this->assertSame(get_string('othersites_invalid', 'paygw_transfer', '1'), $result);
        $this->assertEmpty(get_config('paygw_transfer', 'othersites'));
    }
}

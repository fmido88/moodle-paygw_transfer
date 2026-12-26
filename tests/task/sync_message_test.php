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

use core\exception\moodle_exception;
use paygw_transfer\local\messages\message;
use paygw_transfer\local\sync\sync;
use paygw_transfer_generator;

/**
 * Tests of the task that tells another site that a transfer is used.
 *
 * @package    paygw_transfer
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_transfer\task\sync_message
 */
#[\PHPUnit\Framework\Attributes\CoversClass(sync_message::class)]
final class sync_message_test extends \advanced_testcase {
    /** The other site. */
    private const SITE = 'https://a.example.com';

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
        $this->generator = $this->getDataGenerator()->get_plugin_generator('paygw_transfer');
        set_config('othersites', self::SITE . ' abc123', 'paygw_transfer');
    }

    /**
     * Create a used message.
     * @param int $received when the transfer was received.
     * @param int $used when it was used.
     * @return int the message id.
     */
    private function create_used_message(int $received, int $used): int {
        global $DB;
        $id = $this->generator->create_message(100.0, '01012345678', $received, true);
        $DB->set_field(message::TABLE, 'timemodified', $used, ['id' => $id]);
        $DB->set_field(message::TABLE, 'subject', 'Added by Someone', ['id' => $id]);

        return $id;
    }

    /**
     * Get the task of a message.
     * @param int $messageid
     * @return sync_message
     */
    private function get_task(int $messageid): sync_message {
        $message = new message($messageid);
        $task = new sync_message();
        $task->set_custom_data([
            'site'        => self::SITE,
            'messageid'   => $messageid,
            'sender'      => $message->sender,
            'amount'      => $message->get_amount(),
            'reference'   => '018146640963',
            'timecreated' => (int)$message->timecreated,
        ]);

        return $task;
    }

    /**
     * Execute the task.
     * @param sync_message $task
     * @return string the output of the task.
     */
    private function run_sync(sync_message $task): string {
        ob_start();
        try {
            $task->execute();
        } finally {
            $output = ob_get_clean();
        }

        return $output;
    }

    /**
     * Execute the task and check that it did not send anything.
     * @param sync_message $task
     * @return string the output of the task.
     */
    private function run_without_request(sync_message $task): string {
        \curl::mock_response('not used');

        $output = $this->run_sync($task);

        // The mocked answer is still waiting.
        $this->assertSame('not used', (new \curl())->get('https://example.com'));

        return $output;
    }

    /**
     * The other site marked its message.
     */
    public function test_done(): void {
        $id = $this->create_used_message(time(), time());
        \curl::mock_response('{"status":"done"}');

        $output = $this->run_sync($this->get_task($id));

        $this->assertStringContainsString(self::SITE . ': done', $output);
        $this->assertSame('Added by Someone', (new message($id))->subject);
    }

    /**
     * The other site is told who used the message and where.
     */
    public function test_subject(): void {
        global $SITE;
        $id = $this->create_used_message(time(), time());

        $this->assertSame("Added by Someone in {$SITE->fullname}", sync_message::get_subject(new message($id)));
        $this->assertSame("in {$SITE->fullname}", sync_message::get_subject(null));
    }

    /**
     * A failed call throws, so the task is repeated.
     */
    public function test_failed_call_throws(): void {
        $id = $this->create_used_message(time(), time());
        \curl::mock_response('{"errorcode":"invalidtoken","message":"Invalid token"}');

        $this->expectException(moodle_exception::class);
        $this->run_sync($this->get_task($id));
    }

    /**
     * When the transfer was received, all of them used just now.
     * @return array
     */
    public static function received_time_provider(): array {
        return [
            'received just now' => [0],
            'received days ago' => [3 * DAYSECS],
        ];
    }

    /**
     * The other site may receive the message later, the time is counted from the use of the transfer.
     *
     * @dataProvider received_time_provider
     * @param int $age the age of the transfer.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('received_time_provider')]
    public function test_notfound_is_retried(int $age): void {
        $id = $this->create_used_message(time() - $age, time());
        \curl::mock_response('{"status":"notfound"}');

        try {
            $this->run_sync($this->get_task($id));
            $this->fail('The task must be repeated.');
        } catch (moodle_exception $e) {
            $this->assertSame('syncfailed', $e->errorcode);
        }
    }

    /**
     * A message that is still not found one day after the use is not looked for anymore.
     */
    public function test_notfound_after_a_day_finishes(): void {
        $old = time() - sync_message::WAIT - HOURSECS;
        $id = $this->create_used_message($old, $old);
        \curl::mock_response('{"status":"notfound"}');

        $output = $this->run_sync($this->get_task($id));

        $this->assertStringContainsString(self::SITE . ': notfound', $output);
    }

    /**
     * A transfer used in both sites is shown in the subject once.
     */
    public function test_usedbefore_warns_once(): void {
        $id = $this->create_used_message(time(), time());
        $warning = get_string('syncusedtwice', 'paygw_transfer', self::SITE);
        $task = $this->get_task($id);

        \curl::mock_response('{"status":"' . sync::USEDBEFORE . '"}');
        $this->run_sync($task);
        \curl::mock_response('{"status":"' . sync::USEDBEFORE . '"}');
        $this->run_sync($task);

        $subject = (new message($id))->subject;
        $this->assertStringStartsWith($warning, $subject);
        $this->assertSame(1, substr_count($subject, $warning));
        $this->assertStringContainsString('Added by Someone', $subject);
    }

    /**
     * A site removed from the list is not told.
     */
    public function test_removed_site(): void {
        $id = $this->create_used_message(time(), time());
        $task = $this->get_task($id);
        set_config('othersites', 'https://b.example.com abc123', 'paygw_transfer');

        $output = $this->run_without_request($task);

        $this->assertStringContainsString('not in the list', $output);
    }

    /**
     * A message marked as not used since the task was queued is not sent.
     */
    public function test_unmarked_message(): void {
        $id = $this->create_used_message(time(), time());
        $task = $this->get_task($id);
        $message = new message($id);
        $message->set_done(false);
        $message->update();

        $output = $this->run_without_request($task);

        $this->assertStringContainsString('is not used anymore', $output);
    }
}

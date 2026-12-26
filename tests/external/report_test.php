<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software...

namespace paygw_transfer\external;

use advanced_testcase;
use context_system;
use paygw_transfer\local\messages\message;
use required_capability_exception;
use paygw_transfer\external\report;
use paygw_transfer_generator;

class report_test extends advanced_testcase {
    /**
     * The plugin generator.
     * @var paygw_transfer_generator
     */
    protected paygw_transfer_generator $generator;
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
        $this->setAdminUser();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('paygw_transfer');
    }

    public function test_search_messages_external() {
        $this->generator->create_message(100.0);
        $this->generator->create_message(200.0, '010456', null, true); // Done excluded

        $result = report::search_messages('010', 0, 10);
        $this->assertIsArray($result);
        $this->assertCount(1, $result);
        $this->assertEquals(100.0, reset($result)['amount']);
    }

    public function test_mark_done_external() {
        $id = $this->generator->create_message();
        $result = report::mark_done($id, true);
        $this->assertTrue($result);

        $msg = new \paygw_transfer\local\messages\message($id);
        $this->assertTrue($msg->is_done());
    }

    public function test_other_mark_done(): void {
        $time = time();
        $id = $this->generator->create_message(150.0, '010789', $time);

        // A user that has this capability only, as the web service user of the other site.
        $this->set_user_with_capability('paygw/transfer:markdone');

        $result = report::other_mark_done('010789', 150.0, $time, $time + DAYSECS - 1, 'Test subject');
        $this->assertEquals('done', $result['status'], $result['msg'] ?? '');

        $message = new message($id);
        $this->assertTrue($message->is_done());
        $this->assertSame('Test subject', $message->subject);
    }

    /**
     * Call other_mark_done as a web service client does, with the parameters by name.
     *
     * @param array $args
     * @return array the returned data.
     */
    private function call_other_mark_done(array $args): array {
        $_POST['sesskey'] = sesskey();
        $result = \core_external\external_api::call_external_function('paygw_transfer_other_mark_done', $args);
        $this->assertFalse($result['error'], json_encode($result['exception'] ?? null));

        return $result['data'];
    }

    /**
     * The reference and the origin are optional, and the origin makes a repeated call harmless.
     */
    public function test_other_mark_done_as_web_service(): void {
        $time = time();
        $first = $this->generator->create_message(150.0, '01012345678', $time);
        $second = $this->generator->create_message(150.0, '01012345678', $time);
        $this->set_user_with_capability('paygw/transfer:markdone');
        $args = [
            'sender'   => '01012345678',
            'amount'   => 150.0,
            'timefrom' => $time - HOURSECS,
            'timeto'   => $time + HOURSECS,
            'subject'  => 'Test subject',
        ];
        // All the wallet messages of the generator have this reference.
        $new = $args + ['reference' => '018146640963', 'origin' => sha1('othersite|1')];

        $this->assertSame('done', $this->call_other_mark_done($new)['status']);
        $this->assertSame('done', $this->call_other_mark_done($new)['status']);
        $this->assertTrue((new message($first))->is_done());
        $this->assertSame(sha1('othersite|1'), (new message($first))->origin);
        $this->assertFalse((new message($second))->is_done());

        // The old call without them uses the next message.
        $this->assertSame('done', $this->call_other_mark_done($args)['status']);
        $this->assertTrue((new message($second))->is_done());
        $this->assertNull((new message($second))->origin);
    }

    /**
     * Functions that need a capability.
     * @return array
     */
    public static function protected_functions_provider(): array {
        return [
            'other_mark_done' => ['other_mark_done'],
            'mark_done' => ['mark_done'],
            'delete_message' => ['delete_message'],
            'search_messages' => ['search_messages'],
        ];
    }

    /**
     * A user without the capability is refused and nothing changes.
     *
     * @dataProvider protected_functions_provider
     * @param string $function
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('protected_functions_provider')]
    public function test_refused_without_capability(string $function): void {
        $time = time();
        $id = $this->generator->create_message(150.0, '010789', $time);
        $this->setUser($this->getDataGenerator()->create_user());

        try {
            match ($function) {
                'other_mark_done' => report::other_mark_done('010789', 150.0, $time, $time + DAYSECS - 1, 'Refused'),
                'mark_done' => report::mark_done($id, true),
                'delete_message' => report::delete_message($id),
                'search_messages' => report::search_messages('010', 0, 10),
            };
            $this->fail("$function must need a capability.");
        } catch (required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }

        $this->assertFalse((new message($id))->is_done());
    }

    /**
     * Marking messages as done does not allow to delete them.
     */
    public function test_delete_needs_delete_capability(): void {
        global $DB;
        $id = $this->generator->create_message();
        $this->set_user_with_capability('paygw/transfer:markdone');

        try {
            report::delete_message($id);
            $this->fail('Deleting must need its own capability.');
        } catch (required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }

        $this->assertTrue($DB->record_exists(message::TABLE, ['id' => $id]));
    }

    /**
     * Set a new user that has one capability on the system context.
     * @param string $capability
     */
    private function set_user_with_capability(string $capability): void {
        $context = context_system::instance();
        $user = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability($capability, CAP_ALLOW, $roleid, $context->id);
        role_assign($roleid, $user->id, $context->id);
        $this->setUser($user);
    }
}

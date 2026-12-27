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

/**
 * Behat step definitions for paygw_transfer.
 *
 * @package    paygw_transfer
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

use Behat\Gherkin\Node\TableNode;
use Behat\Mink\Exception\ExpectationException;

/**
 * Behat step definitions for paygw_transfer.
 *
 * @package    paygw_transfer
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_paygw_transfer extends behat_base {
    /**
     * The HTTP code answered by the last webhook request.
     * @var int
     */
    protected int $webhookcode = 0;

    /**
     * The body answered by the last webhook request.
     * @var string
     */
    protected string $webhookresponse = '';

    /**
     * The status answered by the last sync call.
     * @var string
     */
    protected string $syncstatus = '';

    /**
     * The error of the last sync call.
     * @var string
     */
    protected string $syncerror = '';

    /**
     * Call the web service of this site as another site does when it uses its copy of a transfer message.
     *
     * @When the web service token of :username is used to sync the transfer of :amount from :sender
     * @param string $username the user of the token.
     * @param string $amount
     * @param string $sender
     */
    public function the_token_is_used_to_sync(string $username, string $amount, string $sender): void {
        global $CFG, $DB;

        $userid = $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        $token = $DB->get_field('external_tokens', 'token', ['userid' => $userid], MUST_EXIST);
        $record = $DB->get_record('paygw_transfer_messages', ['amount' => (float)$amount, 'sender' => $sender], '*', MUST_EXIST);
        $data = (object)[
            'messageid'   => (int)$record->id,
            'sender'      => $record->sender,
            'amount'      => (float)$record->amount,
            'reference'   => \paygw_transfer\local\webhook\webhook::extract_reference($record->message),
            'timecreated' => (int)$record->timecreated,
        ];

        $this->syncstatus = $this->syncerror = '';
        try {
            $this->syncstatus = \paygw_transfer\local\sync\sync::send($CFG->wwwroot, $token, $data, 'Used in the Behat site');
        } catch (\core\exception\moodle_exception $e) {
            $this->syncerror = $e->getMessage();
        }
    }

    /**
     * Check the status answered by the last sync call.
     *
     * @Then the transfer sync should answer :status
     * @param string $status
     */
    public function the_transfer_sync_should_answer(string $status): void {
        if ($this->syncstatus !== $status) {
            $this->transfer_fail("The sync answered '{$this->syncstatus}' instead of '{$status}'. {$this->syncerror}");
        }
    }

    /**
     * Check that the last sync call failed for this reason.
     *
     * @Then the transfer sync should be refused with :text
     * @param string $text part of the error.
     */
    public function the_transfer_sync_should_be_refused(string $text): void {
        if (stripos($this->syncerror, $text) === false) {
            $this->transfer_fail("The sync was not refused with '{$text}': '{$this->syncstatus}' {$this->syncerror}");
        }
    }

    /**
     * Add a fee enrolment instance paid through a payment account, and enable the needed plugins.
     *
     * @Given a :cost EGP payment enrolment exists in course :shortname using account :account
     * @param string $cost
     * @param string $shortname course short name
     * @param string $account payment account name
     */
    public function a_payment_enrolment_exists(string $cost, string $shortname, string $account): void {
        global $DB;

        \core\plugininfo\enrol::enable_plugin('fee', 1);
        \core\plugininfo\paygw::enable_plugin('transfer', 1);

        $course = $DB->get_record('course', ['shortname' => $shortname], '*', MUST_EXIST);
        enrol_get_plugin('fee')->add_instance($course, [
            'courseid'   => $course->id,
            'customint1' => $DB->get_field('payment_accounts', 'id', ['name' => $account], MUST_EXIST),
            'cost'       => (float)$cost,
            'currency'   => 'EGP',
            'roleid'     => $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST),
            'status'     => ENROL_INSTANCE_ENABLED,
        ]);
    }

    /**
     * Post a message to the webhook as the SMS forwarder application does, as JSON in the request body.
     * The rows of the table are the fields of the request, such as message and secret.
     *
     * @When the transfer webhook receives:
     * @param TableNode $table
     */
    public function the_transfer_webhook_receives(TableNode $table): void {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $curl = new \curl(['ignoresecurity' => true]);
        $curl->setHeader(['Content-Type: application/json']);
        $url = new \moodle_url('/payment/gateway/transfer/webhook.php');
        $response = $curl->post($url->out(false), json_encode($table->getRowsHash(), JSON_UNESCAPED_UNICODE));
        $info = $curl->get_info();

        $this->webhookcode = (int)($info['http_code'] ?? 0);
        $this->webhookresponse = (string)$response;
    }

    /**
     * Check the HTTP code of the last webhook request.
     *
     * @Then the transfer webhook should answer :code
     * @param string $code
     */
    public function the_transfer_webhook_should_answer(string $code): void {
        if ($this->webhookcode !== (int)$code) {
            $this->transfer_fail("The webhook answered {$this->webhookcode} instead of {$code}: {$this->webhookresponse}");
        }
    }

    /**
     * Store transfer messages received now. Columns: sender, amount and optionally done (0 or 1) and days since receiving it.
     * A sender that is not a mobile number is an InstaPay address.
     *
     * @Given the following transfer messages exist:
     * @param TableNode $table
     */
    public function the_following_transfer_messages_exist(TableNode $table): void {
        global $DB;

        foreach ($table->getColumnsHash() as $row) {
            $from = preg_match('/^01\d{9}$/', $row['sender']) ? $row['sender'] : $row['sender'] . '@instapay';
            $time = time() - (int)($row['days'] ?? 0) * DAYSECS;
            $DB->insert_record('paygw_transfer_messages', (object)[
                'message'      => "You have received {$row['amount']} EGP from {$from}",
                'sender'       => $row['sender'],
                'amount'       => (float)$row['amount'],
                'done'         => (int)($row['done'] ?? 0),
                'subject'      => '',
                'receiverid'   => 0,
                'chargerid'    => 0,
                'timecreated'  => $time,
                'timemodified' => $time,
            ]);
        }
    }

    /**
     * Count all the stored transfer messages.
     *
     * @Then :count transfer messages should exist
     * @param string $count
     */
    public function transfer_messages_should_exist(string $count): void {
        $this->check_record_count('paygw_transfer_messages', [], (int)$count);
    }

    /**
     * Count the transfer messages that did not pay for anything.
     *
     * @Then :count unused transfer messages should exist
     * @param string $count
     */
    public function unused_transfer_messages_should_exist(string $count): void {
        $this->check_record_count('paygw_transfer_messages', ['done' => 0], (int)$count);
    }

    /**
     * Count the used transfer messages.
     *
     * @Then :count used transfer messages should exist
     * @param string $count
     */
    public function used_transfer_messages_should_exist(string $count): void {
        $this->check_record_count('paygw_transfer_messages', ['done' => 1], (int)$count);
    }

    /**
     * Check that a message is stored with this amount and sender.
     *
     * @Then a transfer message of :amount from :sender should exist
     * @param string $amount
     * @param string $sender
     */
    public function a_transfer_message_should_exist(string $amount, string $sender): void {
        global $DB;

        $conditions = ['amount' => (float)$amount, 'sender' => $sender];
        if (!$DB->record_exists('paygw_transfer_messages', $conditions)) {
            $stored = $DB->get_records_menu('paygw_transfer_messages', [], '', 'id, ' . $DB->sql_concat('sender', "' '", 'amount'));
            $this->transfer_fail("No message of {$amount} from {$sender}, stored: " . implode(', ', $stored));
        }
    }

    /**
     * Create an order of a user for the fee enrolment of a course, as if the user chose to pay by transfer.
     *
     * @Given a transfer order exists for :username in course :shortname
     * @param string $username
     * @param string $shortname course short name
     */
    public function a_transfer_order_exists(string $username, string $shortname): void {
        global $DB;

        $DB->insert_record('paygw_transfer_orders', (object)[
            'userid'       => $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST),
            'component'    => 'enrol_fee',
            'paymentarea'  => 'fee',
            'itemid'       => $this->get_fee_instance_id($shortname),
            'status'       => 'created',
            'timecreated'  => time(),
            'timemodified' => time(),
        ]);
    }

    /**
     * Open the pay page of the latest order of a user for a course, the order is created if there is none.
     * The user must be logged in.
     *
     * @When I am on the transfer pay page of :username for course :shortname
     * @param string $username
     * @param string $shortname course short name
     */
    public function i_am_on_the_transfer_pay_page(string $username, string $shortname): void {
        global $DB;

        $conditions = [
            'userid'      => $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST),
            'component'   => 'enrol_fee',
            'paymentarea' => 'fee',
            'itemid'      => $this->get_fee_instance_id($shortname),
        ];
        if (!$DB->record_exists('paygw_transfer_orders', $conditions)) {
            $this->a_transfer_order_exists($username, $shortname);
        }
        $orders = $DB->get_records('paygw_transfer_orders', $conditions, 'id DESC', 'id', 0, 1);

        $url = new \moodle_url('/payment/gateway/transfer/pay.php', ['orderid' => reset($orders)->id]);
        $this->getSession()->visit($this->locate_path($url->out_as_local_url(false)));
    }

    /**
     * Count the transfer orders.
     *
     * @Then :count transfer orders should exist
     * @param string $count
     */
    public function transfer_orders_should_exist(string $count): void {
        $this->check_record_count('paygw_transfer_orders', [], (int)$count);
    }

    /**
     * Check that the order of a payer is delivered.
     *
     * @Then the transfer payer :username should be enrolled in course :shortname
     * @param string $username
     * @param string $shortname course short name
     */
    public function the_transfer_payer_should_be_enrolled(string $username, string $shortname): void {
        if (!$this->is_payer_enrolled($username, $shortname)) {
            $this->transfer_fail("{$username} is not enrolled in {$shortname}.");
        }
    }

    /**
     * Check that nothing is delivered to a payer.
     *
     * @Then the transfer payer :username should not be enrolled in course :shortname
     * @param string $username
     * @param string $shortname course short name
     */
    public function the_transfer_payer_should_not_be_enrolled(string $username, string $shortname): void {
        if ($this->is_payer_enrolled($username, $shortname)) {
            $this->transfer_fail("{$username} is enrolled in {$shortname}.");
        }
    }

    /**
     * Check that a page answers with an error. The page is left in the same step,
     * otherwise behat fails because of the exception displayed in it.
     *
     * @Then the transfer page :path should be refused with :text
     * @param string $path local url of the page
     * @param string $text part of the error
     */
    public function the_transfer_page_should_be_refused(string $path, string $text): void {
        $this->getSession()->visit($this->locate_path($path));
        $content = $this->getSession()->getPage()->getText();
        $this->getSession()->visit($this->locate_path('/course/index.php'));

        if (stripos($content, $text) === false) {
            $this->transfer_fail("The page {$path} did not show '{$text}'.");
        }
    }

    /**
     * Get the id of the fee enrolment instance of a course.
     *
     * @param string $shortname course short name
     * @return int
     */
    protected function get_fee_instance_id(string $shortname): int {
        global $DB;

        $courseid = $DB->get_field('course', 'id', ['shortname' => $shortname], MUST_EXIST);

        return (int)$DB->get_field('enrol', 'id', ['courseid' => $courseid, 'enrol' => 'fee'], MUST_EXIST);
    }

    /**
     * If the user is enrolled in the course.
     *
     * @param string $username
     * @param string $shortname course short name
     * @return bool
     */
    protected function is_payer_enrolled(string $username, string $shortname): bool {
        global $DB;

        $userid = $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        $courseid = $DB->get_field('course', 'id', ['shortname' => $shortname], MUST_EXIST);

        return is_enrolled(\context_course::instance($courseid), $userid);
    }

    /**
     * Check the number of records in a table.
     *
     * @param string $table
     * @param array $conditions
     * @param int $expected
     */
    protected function check_record_count(string $table, array $conditions, int $expected): void {
        global $DB;

        $actual = $DB->count_records($table, $conditions);
        if ($actual !== $expected) {
            $this->transfer_fail("Expected {$expected} records in {$table} " . json_encode($conditions) . ", found {$actual}.");
        }
    }

    /**
     * Fail the current step.
     *
     * @param string $message
     * @throws ExpectationException
     */
    protected function transfer_fail(string $message): void {
        throw new ExpectationException($message, $this->getSession());
    }
}

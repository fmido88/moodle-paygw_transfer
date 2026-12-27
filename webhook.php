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
 * Endpoint page to receive sms.
 *
 * @package    paygw_transfer
 * @copyright  2023 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:disable moodle.Files.RequireLogin.Missing
use paygw_transfer\local\webhook\params;
use paygw_transfer\local\webhook\webhook;
use paygw_transfer\task\process_message;

require_once(__DIR__.'/../../../config.php');
// Cannot call require_login() here as it is a server callback page.

try {
    // The message forwarded by sms forwarder application.
    $params = new params();
    $webhook = new webhook($params->get_message());
    $webhook->set_accountid($params->get_accountid());
    $webhook->set_time_sent($params->get_time_sent());
    $message = $webhook->save();
    set_config('lastreceived', time(), 'paygw_transfer');

    // Not here, the forwarder must not send the message again if a delivery fails.
    process_message::queue($message);

    webhook::set_response_code(200);
    PHPUNIT_TEST || die;
} catch (Throwable $e) {
    webhook::handle_error($e);
}

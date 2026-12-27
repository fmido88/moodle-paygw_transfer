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
 * Make an expired transfer valid again.
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\exception\moodle_exception;
use core\output\notification;
use paygw_transfer\local\messages\message;

require_once('../../../../config.php');
require_login(null, false);

$context = context_system::instance();
require_capability('paygw/transfer:unexpire', $context);

$id = required_param('id', PARAM_INT);
$confirm = optional_param('confirm', false, PARAM_BOOL);

$url = new moodle_url('/payment/gateway/transfer/actions/unexpire.php', ['id' => $id]);
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_pagelayout('admin');

$title = get_string('unexpire', 'paygw_transfer');
$PAGE->set_title($title);
$PAGE->set_heading($title);

$redirect = new moodle_url('/payment/gateway/transfer/result.php');
$message = new message($id);

if ($confirm && data_submitted() && confirm_sesskey()) {
    try {
        $message->unexpire();
    } catch (moodle_exception $e) {
        redirect($redirect, $e->getMessage(), null, notification::NOTIFY_ERROR);
    }
    redirect($redirect, get_string('unexpired', 'paygw_transfer'), null, notification::NOTIFY_SUCCESS);
}

if (!$message->is_expired()) {
    redirect($redirect, get_string('notexpired', 'paygw_transfer'), null, notification::NOTIFY_ERROR);
}

$a = ['amount' => format_float($message->get_amount(), 2), 'sender' => s($message->sender)];

echo $OUTPUT->header();
echo $OUTPUT->confirm(
    get_string('unexpireconfirm', 'paygw_transfer', $a),
    new moodle_url($url, ['confirm' => 1, 'sesskey' => sesskey()]),
    $redirect
);
echo $OUTPUT->footer();

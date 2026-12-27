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
 * Review a transfer request.
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\exception\moodle_exception;
use core\output\html_writer;
use core\output\notification;
use paygw_transfer\form\credit;
use paygw_transfer\form\review;
use paygw_transfer\local\claims\claim;
use paygw_transfer\local\order\order;
use paygw_transfer\local\utils\utils;

require_once('../../../config.php');
require_login(null, false);

$context = context_system::instance();
require_capability('paygw/transfer:markdone', $context);

$id = required_param('id', PARAM_INT);

$url = new moodle_url('/payment/gateway/transfer/review.php', ['id' => $id]);
$list = new moodle_url('/payment/gateway/transfer/claims.php');
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_pagelayout('admin');

$title = get_string('reviewclaim', 'paygw_transfer');
$PAGE->set_title($title);
$PAGE->set_heading($title);
$PAGE->navbar->add(get_string('claims', 'paygw_transfer'), $list);
$PAGE->navbar->add($title);

$claim = new claim($id);

// A request with a reserved message is still open for the staff, for example after a failed delivery.
$open = in_array($claim->status, [claim::WAITING, claim::REVIEW], true);

$mform = null;
if ($open) {
    $mform = new review($url, ['claim' => $claim]);

    if ($mform->is_cancelled()) {
        redirect($list);
    }

    if ($data = $mform->get_data()) {
        try {
            if (!empty($data->refuse)) {
                $claim->reject((int)$USER->id, trim($data->refusereason));
                redirect($list, get_string('claimrefused', 'paygw_transfer'), null, notification::NOTIFY_SUCCESS);
            }

            $claim->approve((int)$USER->id, (int)($data->messageid ?? 0));
        } catch (moodle_exception $e) {
            redirect($url, $e->getMessage(), null, notification::NOTIFY_ERROR);
        }

        if ($claim->status !== claim::COMPLETED) {
            $status = get_string('claimstatus_' . $claim->status, 'paygw_transfer');
            redirect($url, get_string('claimnotcompleted', 'paygw_transfer', $status), null, notification::NOTIFY_WARNING);
        }
        redirect($list, get_string('claimapproved', 'paygw_transfer'), null, notification::NOTIFY_SUCCESS);
    }
}

$formattime = fn(int $time): string => userdate($time, get_string('strftimedatetimeshort', 'langconfig'));
$userlink = function (int $userid): string {
    $user = core_user::get_user($userid);
    if (!$user || $user->deleted) {
        return get_string('deleted');
    }
    return html_writer::link(new moodle_url('/user/profile.php', ['id' => $userid]), fullname($user));
};

$gateway = (int)$claim->gateway === utils::GATEWAY_INSTAPAY ? 'instapay' : 'wallet';
$rows = [
    get_string('user') => $userlink((int)$claim->userid),
    get_string('claimfor', 'paygw_transfer') => $claim->type === credit::WALLET
        ? get_string('wallettopup', 'paygw_transfer') : get_string('orderentity', 'paygw_transfer'),
    get_string('gateway', 'paygw_transfer') => get_string($gateway, 'paygw_transfer'),
    get_string('sender', 'paygw_transfer') => html_writer::tag('bdi', s($claim->sender)),
    get_string('amount', 'paygw_transfer') => format_float((float)$claim->amount, 2),
    get_string('transferday', 'paygw_transfer') => userdate((int)$claim->day, get_string('strftimedate', 'langconfig')),
    get_string('status', 'paygw_transfer') => get_string('claimstatus_' . $claim->status, 'paygw_transfer'),
];
if ((string)$claim->reason !== '') {
    $rows[get_string('claimreason', 'paygw_transfer')] = $claim->status === claim::REVIEW
        ? get_string('claimreason_' . $claim->reason, 'paygw_transfer') : s($claim->reason);
}
if ($claim->messageid) {
    $rows[get_string('messageid', 'paygw_transfer')] = (int)$claim->messageid;
}
if ($claim->reviewerid) {
    $rows[get_string('reviewer', 'paygw_transfer')] = $userlink((int)$claim->reviewerid);
}
$rows[get_string('timecreated', 'paygw_transfer')] = $formattime((int)$claim->timecreated);
$rows[get_string('timemodified', 'paygw_transfer')] = $formattime((int)$claim->timemodified);

$table = new html_table();
foreach ($rows as $label => $value) {
    $cell = new html_table_cell($label);
    $cell->header = true;
    $table->data[] = [$cell, $value];
}

echo $OUTPUT->header();
echo html_writer::table($table);

if ($claim->type === credit::PAYMENT) {
    echo $OUTPUT->heading(get_string('orderentity', 'paygw_transfer'), 3);
    try {
        echo (string)(new order((int)$claim->orderid));
    } catch (Throwable $e) {
        echo $OUTPUT->notification(get_string('ordernotavailable', 'paygw_transfer'), notification::NOTIFY_WARNING);
    }
}

echo $OUTPUT->heading(get_string('proof', 'paygw_transfer'), 3);
if ($proofurl = $claim->get_proof_url()) {
    $image = html_writer::empty_tag('img', [
        'src' => $proofurl->out(false),
        'alt' => get_string('proof', 'paygw_transfer'),
        'class' => 'img-fluid border',
        'style' => 'max-height: 600px;',
    ]);
    echo html_writer::div(html_writer::link($proofurl, $image, ['target' => '_blank', 'rel' => 'noopener']), 'mb-3');
} else {
    // It is deleted once the request is closed.
    echo html_writer::tag('p', get_string('noproof', 'paygw_transfer'));
}

if ($mform) {
    $mform->display();
} else {
    echo $OUTPUT->single_button($list, get_string('back'), 'get');
}

echo $OUTPUT->footer();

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
 * The transfers of the current user.
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\exception\moodle_exception;
use core\output\notification;
use paygw_transfer\local\claims\claim;
use paygw_transfer\output\transfers;

require_once('../../../config.php');

require_login(null, false);
if (isguestuser()) {
    throw new moodle_exception('noguest');
}

$page = optional_param('page', 0, PARAM_INT);
$cancel = optional_param('cancel', 0, PARAM_INT);
$confirm = optional_param('confirm', false, PARAM_BOOL);

$url = new moodle_url('/payment/gateway/transfer/transfers.php');
$PAGE->set_context(context_user::instance($USER->id));
$PAGE->set_url(new moodle_url($url, ['page' => $page]));
$PAGE->set_pagelayout('standard');
$title = get_string('mytransfers', 'paygw_transfer');
$PAGE->set_title($title);
$PAGE->set_heading($title);

$confirmoutput = '';
if ($cancel) {
    $claim = new claim($cancel);
    // Only the owner, the staff refuses a request from the review page.
    if ((int)$claim->userid !== (int)$USER->id) {
        throw new moodle_exception('invalidaccess');
    }

    if ($confirm && data_submitted() && confirm_sesskey()) {
        try {
            $claim->cancel();
        } catch (moodle_exception $e) {
            redirect($url, $e->getMessage(), null, notification::NOTIFY_ERROR);
        }
        redirect($url, get_string('claimsaved_cancelled', 'paygw_transfer'), null, notification::NOTIFY_SUCCESS);
    }

    $a = ['amount' => format_float((float)$claim->amount, 2), 'sender' => s($claim->sender)];
    $confirmoutput = $OUTPUT->confirm(
        get_string('cancelclaimconfirm', 'paygw_transfer', $a),
        new moodle_url($url, ['cancel' => $cancel, 'confirm' => 1, 'sesskey' => sesskey()]),
        $url
    );
}

echo $OUTPUT->header();

if ($confirmoutput !== '') {
    echo $confirmoutput;
} else {
    $renderable = new transfers((int)$USER->id, max(0, $page));
    echo $OUTPUT->render_from_template('paygw_transfer/transfers', $renderable->export_for_template($OUTPUT));
}

echo $OUTPUT->footer();

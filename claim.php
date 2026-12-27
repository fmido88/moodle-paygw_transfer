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
 * Add a screenshot to a transfer request.
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\exception\moodle_exception;
use core\output\notification;
use paygw_transfer\form\proof;
use paygw_transfer\local\claims\claim;

require_once('../../../config.php');

require_login(null, false);
if (isguestuser()) {
    throw new moodle_exception('noguest');
}

$id = required_param('id', PARAM_INT);

$url = new moodle_url('/payment/gateway/transfer/claim.php', ['id' => $id]);
$return = new moodle_url('/payment/gateway/transfer/transfers.php');
$PAGE->set_context(context_user::instance($USER->id));
$PAGE->set_url($url);
$PAGE->set_pagelayout('standard');
$title = get_string('addproof', 'paygw_transfer');
$PAGE->set_title($title);
$PAGE->set_heading($title);

$claim = new claim($id);
if ((int)$claim->userid !== (int)$USER->id) {
    throw new moodle_exception('invalidaccess');
}
if (!$claim->is_editable()) {
    redirect($return, get_string('claimclosed', 'paygw_transfer'), null, notification::NOTIFY_ERROR);
}

$systemcontext = context_system::instance();
$options = proof::get_file_options();
$mform = new proof($url);

if ($mform->is_cancelled()) {
    redirect($return);
}

if ($data = $mform->get_data()) {
    file_save_draft_area_files(
        $data->proof,
        $systemcontext->id,
        'paygw_transfer',
        claim::FILEAREA,
        (int)$claim->id,
        $options
    );
    try {
        // It deletes the file if the request is closed meanwhile.
        $claim->proof_added();
    } catch (moodle_exception $e) {
        redirect($return, $e->getMessage(), null, notification::NOTIFY_ERROR);
    }
    redirect($return, get_string('proofsaved', 'paygw_transfer'), null, notification::NOTIFY_SUCCESS);
}

$draftid = file_get_submitted_draft_itemid('proof');
file_prepare_draft_area($draftid, $systemcontext->id, 'paygw_transfer', claim::FILEAREA, (int)$claim->id, $options);
$mform->set_data(['id' => $id, 'proof' => $draftid]);

echo $OUTPUT->header();
$mform->display();
echo $OUTPUT->footer();

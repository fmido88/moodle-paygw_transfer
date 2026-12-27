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
 * Test the saved formats of the messages, and read again the messages that could not be read.
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\html_writer;
use core\output\notification;
use paygw_transfer\local\messages\message;
use paygw_transfer\local\utils\utils;
use paygw_transfer\local\webhook\webhook;

require_once('../../../config.php');
require_login(null, false);

$context = context_system::instance();
require_capability('moodle/site:config', $context);

$url = new moodle_url('/payment/gateway/transfer/testpatterns.php');
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_pagelayout('admin');

$title = get_string('testpatterns', 'paygw_transfer');
$PAGE->set_title($title);
$PAGE->set_heading($title);

if (optional_param('reread', false, PARAM_BOOL) && data_submitted() && confirm_sesskey()) {
    core_php_time_limit::raise();

    // The text of old messages may be deleted, reading it again would lose the amount and the sender.
    $select = 'COALESCE(done, 0) = 0 AND state = :state AND ' . $DB->sql_isnotempty(message::TABLE, 'message', false, true);
    // Reading a message changes its time, so the next run starts with the others.
    $records = $DB->get_recordset_select(
        message::TABLE,
        $select,
        ['state' => webhook::STATE_UNREAD],
        'timemodified, id',
        'id',
        0,
        500
    );
    $ids = [];
    foreach ($records as $record) {
        $ids[] = (int)$record->id;
    }
    $records->close();

    $read = 0;
    foreach ($ids as $id) {
        try {
            $read += (new message($id))->reread() ? 1 : 0;
        } catch (Throwable $e) {
            debugging("The message $id cannot be read again: " . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    $a = ['read' => $read, 'total' => count($ids)];
    redirect($url, get_string('rereadresult', 'paygw_transfer', $a), null, notification::NOTIFY_INFO);
}

$text = optional_param('message', '', PARAM_RAW);
$result = null;
if ($text !== '' && data_submitted() && confirm_sesskey()) {
    // The same cleaning as the webhook.
    $cleaned = trim(clean_param($text, PARAM_TEXT));
    if ($cleaned !== '') {
        $result = new webhook($cleaned, false, false);
    }
}

echo $OUTPUT->header();
echo html_writer::tag('p', get_string('testpatterns_desc', 'paygw_transfer'));

echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'mb-4']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::label(get_string('testmessage', 'paygw_transfer'), 'id_message');
echo html_writer::tag('textarea', s($text), [
    'id' => 'id_message',
    'name' => 'message',
    'rows' => 6,
    'class' => 'form-control mb-2',
    'dir' => 'auto',
]);
echo html_writer::empty_tag('input', [
    'type' => 'submit',
    'class' => 'btn btn-primary',
    'value' => get_string('testrun', 'paygw_transfer'),
]);
echo html_writer::end_tag('form');

if ($result) {
    $states = [
        webhook::STATE_READ => 'state_read',
        webhook::STATE_UNREAD => 'state_unread',
        webhook::STATE_OTHER => 'state_other',
    ];
    $sender = $result->get_sender();
    $gateway = '-';
    if ($sender !== '') {
        $isinstapay = !utils::validate_wallet_number($sender);
        $gateway = get_string($isinstapay ? 'instapay' : 'wallet', 'paygw_transfer');
    }

    $rows = [
        'messagestate'     => get_string($states[$result->get_state()], 'paygw_transfer'),
        'amount'           => $result->get_amount() > 0 ? format_float($result->get_amount(), 2) : '-',
        'sender'           => $sender === '' ? '-' : s($sender),
        'gateway'          => $gateway,
        'pattern_reference' => $result->get_reference() === '' ? '-' : s($result->get_reference()),
        'testcleanmessage' => html_writer::tag('div', nl2br(s($result->get_message())), ['dir' => 'auto']),
    ];

    $table = new html_table();
    foreach ($rows as $identifier => $value) {
        $label = new html_table_cell(get_string($identifier, 'paygw_transfer'));
        $label->header = true;
        $table->data[] = [$label, $value];
    }
    echo html_writer::table($table);
}

echo $OUTPUT->single_button(
    new moodle_url($url, ['reread' => 1, 'sesskey' => sesskey()]),
    get_string('rereadbutton', 'paygw_transfer'),
    'post'
);

echo $OUTPUT->footer();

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
 * Plugin functions.
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Serve stored files.
 * @param ?stdClass $course
 * @param ?stdClass $cm
 * @param core\context $context
 * @param string $filearea
 * @param array $args
 * @param bool $forcedownload
 * @param array $options
 * @return void
 */
function paygw_transfer_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {

    if ($context->contextlevel != CONTEXT_SYSTEM) {
        send_file_not_found();
    }

    if ($filearea === \paygw_transfer\local\claims\claim::FILEAREA) {
        paygw_transfer_send_proof($context, $args, $options);
    }

    if (!in_array($filearea, ['walletnumbers', 'instapayaddresses'])) {
        send_file_not_found();
    }

    $itemid = array_shift($args);

    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';

    $fs = get_file_storage();
    $file = $fs->get_file($context->id, 'paygw_transfer', $filearea, $itemid, $filepath, $filename);

    if (!$file || $file->is_directory()) {
        send_file_not_found();
    }

    send_stored_file($file);
}

/**
 * Serve the screenshot of a transfer request, only to its owner and the staff.
 * @param core\context\system $context
 * @param array $args the claim id then the file path.
 * @param array $options
 * @return never
 */
function paygw_transfer_send_proof($context, array $args, array $options = []) {
    global $USER;

    require_login(null, false);

    $itemid = (int)array_shift($args);
    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';

    try {
        $claim = new \paygw_transfer\local\claims\claim($itemid);
    } catch (dml_missing_record_exception $e) {
        send_file_not_found();
    }

    if (isguestuser() || !$claim->can_view((int)$USER->id)) {
        send_file_not_found();
    }

    $file = get_file_storage()->get_file(
        $context->id,
        'paygw_transfer',
        \paygw_transfer\local\claims\claim::FILEAREA,
        $itemid,
        $filepath,
        $filename
    );
    if (!$file || $file->is_directory()) {
        send_file_not_found();
    }

    // Never cached by proxies, and only a real image is shown in the browser.
    $options['cacheability'] = 'private';
    send_stored_file($file, 0, 0, !$file->is_valid_image(), $options);
    die;
}

/**
 * Add a link to the transfers of the user in their own profile.
 * @param core_user\output\myprofile\tree $tree
 * @param stdClass $user
 * @param bool $iscurrentuser
 * @param ?stdClass $course
 * @return void
 */
function paygw_transfer_myprofile_navigation(\core_user\output\myprofile\tree $tree, $user, $iscurrentuser, $course) {
    if (!$iscurrentuser || !isloggedin() || isguestuser()) {
        return;
    }

    $tree->add_node(new \core_user\output\myprofile\node(
        'miscellaneous',
        'paygw_transfer_transfers',
        get_string('mytransfers', 'paygw_transfer'),
        null,
        new \core\url('/payment/gateway/transfer/transfers.php')
    ));
}

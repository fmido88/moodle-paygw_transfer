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
 * Section links block
 *
 * @package    paygw_transfer
 * @copyright  2023 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use paygw_transfer\admin\admin_setting_confightmleditorwithimages;
use paygw_transfer\admin\admin_setting_othersites;
use paygw_transfer\admin\admin_setting_patterns;
use paygw_transfer\local\webhook\patterns;

defined('MOODLE_INTERNAL') || die;

if ($ADMIN->fulltree) {
    // Enable or disable self-credit.
    $settings->add(new admin_setting_configcheckbox('paygw_transfer/enablecredit',
                                                    get_string('enablecredit', 'paygw_transfer'),
                                                    get_string('enablecredit_desc', 'paygw_transfer'), 0));
    // Define limitation between successive tries.
    $settings->add(new admin_setting_configduration('paygw_transfer/limitbetween',
                                                    get_string('limitbetween', 'paygw_transfer'),
                                                    get_string('limitbetween_desc', 'paygw_transfer'),
                                                    12 * HOURSECS,
                                                    HOURSECS));
    $settings->add(new admin_setting_configtext('paygw_transfer/maxtries',
                                                get_string('maxtries', 'paygw_transfer'),
                                                get_string('maxtries_desc', 'paygw_transfer'), 3, '/^[1-9]\d?$/', 5));
    $settings->add(new admin_setting_configduration('paygw_transfer/expiry',
                                                    get_string('expiry', 'paygw_transfer'),
                                                    get_string('expiry_desc', 'paygw_transfer'),
                                                    WEEKSECS,
                                                    DAYSECS));
    $settings->add(new admin_setting_configcheckbox('paygw_transfer/autodeliver',
                                                    get_string('autodeliver', 'paygw_transfer'),
                                                    get_string('autodeliver_desc', 'paygw_transfer'), 0));
    $settings->add(new admin_setting_configduration('paygw_transfer/silentperiod',
                                                    get_string('silentperiod', 'paygw_transfer'),
                                                    get_string('silentperiod_desc', 'paygw_transfer'),
                                                    WEEKSECS,
                                                    DAYSECS));
    $settings->add(new admin_setting_configduration('paygw_transfer/keeptext',
                                                    get_string('keeptext', 'paygw_transfer'),
                                                    get_string('keeptext_desc', 'paygw_transfer'),
                                                    0,
                                                    DAYSECS));

    $settings->add(new admin_setting_othersites('paygw_transfer/othersites',
                                                get_string('othersites', 'paygw_transfer'),
                                                get_string('othersites_desc', 'paygw_transfer'),
                                                '',
                                                PARAM_RAW_TRIMMED));
    if ($failedsync = \paygw_transfer\local\sync\sync::count_failed()) {
        $settings->add(new admin_setting_description('paygw_transfer/failedsync', '',
                                                     html_writer::div(get_string('syncfailedcount', 'paygw_transfer', $failedsync),
                                                                      'alert alert-warning')));
    }

    if (!get_config('paygw_transfer', 'secret')) {
        // Without it anyone can send a fake message to the webhook.
        $settings->add(new admin_setting_description('paygw_transfer/nosecret', '',
                                                     html_writer::div(get_string('nosecretwarning', 'paygw_transfer'),
                                                                      'alert alert-danger')));
    }
    $settings->add(new admin_setting_configtext('paygw_transfer/secret',
                                                get_string('secretkey', 'paygw_transfer'),
                                                get_string('secretkey_desc', 'paygw_transfer'), '', PARAM_TEXT));

    $settings->add(new admin_setting_confightmleditorwithimages('paygw_transfer/walletnumbers',
                                                      get_string('walletnumbers_config', 'paygw_transfer'),
                                                      get_string('walletnumbers_config_desc', 'paygw_transfer'),
                                                      ''));
    $settings->add(new admin_setting_confightmleditorwithimages('paygw_transfer/instapayaddresses',
                                                      get_string('instapayaddresses_config', 'paygw_transfer'),
                                                      get_string('instapayaddresses_config_desc', 'paygw_transfer'),
                                                      ''));

    $testurl = new moodle_url('/payment/gateway/transfer/testpatterns.php');
    $settings->add(new admin_setting_heading('paygw_transfer/patterns',
                                             get_string('patterns', 'paygw_transfer'),
                                             get_string('patterns_desc', 'paygw_transfer', $testurl->out())));
    foreach (array_keys(patterns::TYPES) as $type) {
        $settings->add(new admin_setting_patterns($type));
    }

    \core_payment\helper::add_common_gateway_settings($settings, 'paygw_transfer');
}

$url = new moodle_url('/payment/gateway/transfer/orders.php');
$report = new admin_externalpage('paygw_transfer_orders',
                                get_string('orders_report', 'paygw_transfer'),
                                $url, 'paygw/transfer:viewreport');
$ADMIN->add('reports', $report);

$url = new moodle_url('/payment/gateway/transfer/result.php');
$report = new admin_externalpage('paygw_transfer_messages',
                                get_string('messages_report', 'paygw_transfer'),
                                $url, 'paygw/transfer:viewsms');
$ADMIN->add('reports', $report);

$url = new moodle_url('/payment/gateway/transfer/claims.php');
$report = new admin_externalpage('paygw_transfer_claims',
                                get_string('claims', 'paygw_transfer'),
                                $url, 'paygw/transfer:markdone');
$ADMIN->add('reports', $report);

$url = new moodle_url('/payment/gateway/transfer/saved_senders.php');
$report = new admin_externalpage('paygw_transfer_senders',
                                get_string('saved_senders', 'paygw_transfer'),
                                $url, 'paygw/transfer:markdone');
$ADMIN->add('reports', $report);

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
 * The transfer requests that the staff handles.
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core_reportbuilder\system_report_factory;
use paygw_transfer\reportbuilder\claims;

require_once('../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$all = optional_param('all', false, PARAM_BOOL);
$context = context_system::instance();
$url = new moodle_url('/payment/gateway/transfer/claims.php', $all ? ['all' => 1] : []);

require_login(null, false);
require_capability('paygw/transfer:markdone', $context);

// The settings of payment gateways, with this page, are loaded only for who can configure the site.
if (has_capability('moodle/site:config', $context)) {
    admin_externalpage_setup('paygw_transfer_claims', '', null, $url);
} else {
    $PAGE->set_context($context);
    $PAGE->set_url($url);
    $PAGE->set_pagelayout('admin');
}

$title = get_string('claims', 'paygw_transfer');
$PAGE->set_title($title);
$PAGE->set_heading($title);

$report = system_report_factory::create(claims::class, $context, parameters: ['all' => (int)$all]);

$tabs = [
    new tabobject('review', new moodle_url($url, ['all' => 0]), get_string('onlyreview', 'paygw_transfer')),
    new tabobject('all', new moodle_url($url, ['all' => 1]), get_string('allclaims', 'paygw_transfer')),
];

echo $OUTPUT->header();
echo $OUTPUT->tabtree($tabs, $all ? 'all' : 'review');
echo $report->output();
echo $OUTPUT->footer();

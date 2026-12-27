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

namespace paygw_transfer\output;

use core\output\paging_bar;
use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use core\url;
use paygw_transfer\form\credit;
use paygw_transfer\local\claims\claim;
use paygw_transfer\local\messages\message;
use paygw_transfer\local\order\order;
use paygw_transfer\local\utils\utils;
use Throwable;

/**
 * The transfers of a user: the transfer requests and the completed transfers.
 *
 * Nothing here contains the text of a message.
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class transfers implements renderable, templatable {
    /** The completed transfers in one page. */
    public const PERPAGE = 20;

    /**
     * Constructor.
     * @param int $userid the owner of the transfers, the caller checks that it is the current user.
     * @param int $page the page of the completed transfers.
     */
    public function __construct(
        /** @var int The owner of the transfers. */
        protected int $userid,
        /** @var int The page of the completed transfers. */
        protected int $page = 0
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        global $DB;

        $claims = [];
        foreach (claim::get_by_user($this->userid) as $claim) {
            $claims[] = $this->export_claim($claim);
        }

        // The message of a request that is not completed stays used, but the user got nothing for it.
        $select = 'receiverid = :userid AND done = 1 AND NOT EXISTS (
            SELECT 1 FROM {' . claim::TABLE . '} c WHERE c.messageid = {' . message::TABLE . '}.id AND c.status <> :completed)';
        $params = ['userid' => $this->userid, 'completed' => claim::COMPLETED];
        $total = $DB->count_records_select(message::TABLE, $select, $params);
        $records = $DB->get_records_select(
            message::TABLE,
            $select,
            $params,
            'COALESCE(timesent, timecreated) DESC, id DESC',
            'id, amount, sender, timesent, timecreated',
            $this->page * self::PERPAGE,
            self::PERPAGE
        );

        $transfers = [];
        foreach ($records as $record) {
            $transfers[] = [
                'date'   => $this->format_time((int)($record->timesent ?: $record->timecreated)),
                'amount' => format_float((float)$record->amount, 2),
                'sender' => (string)$record->sender,
            ];
        }

        $url = new url('/payment/gateway/transfer/transfers.php');
        return [
            'claims'       => $claims,
            'hasclaims'    => !empty($claims),
            'transfers'    => $transfers,
            'hastransfers' => !empty($transfers),
            'pagingbar'    => $output->render(new paging_bar($total, $this->page, self::PERPAGE, $url)),
        ];
    }

    /**
     * Get the data of one transfer request.
     * @param claim $claim
     * @return array
     */
    protected function export_claim(claim $claim): array {
        $badges = [
            claim::WAITING    => 'text-bg-info',
            claim::PROCESSING => 'text-bg-primary',
            claim::REVIEW     => 'text-bg-warning',
            claim::COMPLETED  => 'text-bg-success',
            claim::REJECTED   => 'text-bg-danger',
        ];
        $gateway = (int)$claim->gateway === utils::GATEWAY_INSTAPAY ? 'instapay' : 'wallet';
        $editable = $claim->is_editable();
        $proofurl = $claim->get_proof_url();

        return [
            'date'     => $this->format_time((int)$claim->timecreated),
            'amount'   => format_float((float)$claim->amount, 2),
            'sender'   => $claim->sender,
            'gateway'  => get_string($gateway, 'paygw_transfer'),
            'status'   => get_string('claimstatus_' . $claim->status, 'paygw_transfer'),
            'badge'    => $badges[$claim->status] ?? 'text-bg-secondary',
            // In any other status the reason is internal and is never shown to the user.
            'reason'   => $claim->status === claim::REJECTED ? (string)$claim->reason : '',
            'proofurl' => $proofurl ? $proofurl->out(false) : '',
            'editable' => $editable,
            'proofadd' => $editable ? $this->page_url('claim.php', ['id' => $claim->id]) : '',
            'cancel'   => $editable ? $this->page_url('transfers.php', ['cancel' => $claim->id]) : '',
        ] + $this->export_item($claim);
    }

    /**
     * Get what a transfer request pays for.
     * @param claim $claim
     * @return array with the keys item and itemurl.
     */
    protected function export_item(claim $claim): array {
        global $DB;

        if ($claim->type === credit::WALLET) {
            return ['item' => get_string('wallettopup', 'paygw_transfer'), 'itemurl' => ''];
        }

        try {
            $order = new order((int)$claim->orderid);
            $component = $order->get_component();
            $item = get_string_manager()->string_exists('pluginname', $component)
                ? get_string('pluginname', $component) : $component;
            $url = '';

            $area = $component . '/' . $order->get_paymentarea();
            if ($area === 'enrol_fee/fee' || $area === 'enrol_wallet/enrol') {
                $sql = 'SELECT c.id, c.fullname
                          FROM {enrol} e
                          JOIN {course} c ON c.id = e.courseid
                         WHERE e.id = :id';
                if ($course = $DB->get_record_sql($sql, ['id' => $order->get_itemid()])) {
                    $context = \core\context\course::instance($course->id);
                    $item = format_string($course->fullname, true, ['context' => $context, 'escape' => false]);
                    $url = (new url('/course/view.php', ['id' => $course->id]))->out(false);
                }
            }

            return ['item' => $item, 'itemurl' => $url];
        } catch (Throwable $e) {
            // The item may be deleted.
            return ['item' => '-', 'itemurl' => ''];
        }
    }

    /**
     * Get the link of a page of this plugin.
     * @param string $page
     * @param array $params
     * @return string
     */
    protected function page_url(string $page, array $params): string {
        return (new url("/payment/gateway/transfer/$page", $params))->out(false);
    }

    /**
     * Format a time.
     * @param int $time
     * @return string
     */
    protected function format_time(int $time): string {
        return userdate($time, get_string('strftimedatetimeshort', 'langconfig'));
    }
}

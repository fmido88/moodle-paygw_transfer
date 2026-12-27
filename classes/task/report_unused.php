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

namespace paygw_transfer\task;

use core\task\scheduled_task;
use core\url;
use core_user\fields;
use paygw_transfer\local\messages\message;
use paygw_transfer\local\messages\notifier;
use paygw_transfer\local\webhook\webhook;

/**
 * Weekly report to the staff of the transfers that nobody used.
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_unused extends scheduled_task {
    /** The transfers listed in the notification. */
    public const MAX_LINES = 30;

    /** Only the transfers received within this number of days. */
    public const DAYS = 30;

    #[\Override]
    public function get_name(): string {
        return get_string('reportunused', 'paygw_transfer');
    }

    #[\Override]
    public function execute(): void {
        $messages = $this->get_unused();
        if (!$messages) {
            mtrace('No unused transfers.');
            return;
        }

        $count = \count($messages);
        $total = array_sum(array_column($messages, 'amount'));
        $listed = \array_slice($messages, 0, self::MAX_LINES);
        $owners = $this->get_owners(array_column($listed, 'sender'));
        $expiry = message::get_expiry();
        $now = time();

        notifier::send_to_staff(
            'unused',
            'notify_unused',
            ['count' => $count],
            new url('/payment/gateway/transfer/result.php'),
            function () use ($listed, $owners, $expiry, $now, $count, $total) {
                $lines = [];
                foreach ($listed as $message) {
                    $line = get_string('notify_unused_line', 'paygw_transfer', [
                        'date'   => userdate((int)($message->timesent ?: $message->timecreated)),
                        'amount' => format_float($message->amount, 2),
                        'sender' => $message->sender,
                    ]);
                    if ($expiry && max((int)$message->timecreated, (int)$message->timerenewed) < $now - $expiry) {
                        $line .= ' ' . get_string('notify_unused_expired', 'paygw_transfer');
                    }
                    if (isset($owners[$message->sender])) {
                        $line .= ' ' . get_string('notify_unused_owner', 'paygw_transfer', $owners[$message->sender]);
                    }
                    $lines[] = $line;
                }
                if ($count > \count($listed)) {
                    $lines[] = get_string('notify_unused_more', 'paygw_transfer', $count - \count($listed));
                }

                return ['total' => format_float($total, 2), 'list' => implode("\n", $lines)];
            }
        );

        mtrace("Reported $count unused transfers.");
    }

    /**
     * The unused transfers that are still valid or expired within the last week, the newest first.
     * @return \stdClass[]
     */
    private function get_unused(): array {
        global $DB;
        $select = 'COALESCE(done, 0) = 0 AND state = :state AND amount > 0 AND timecreated >= :since';
        $params = ['state' => webhook::STATE_READ, 'since' => time() - self::DAYS * DAYSECS];

        if ($expiry = message::get_expiry()) {
            $select .= ' AND (timecreated >= :valid1 OR timerenewed >= :valid2)';
            $params['valid1'] = $params['valid2'] = time() - $expiry - WEEKSECS;
        }

        $fields = 'id, amount, sender, timecreated, timesent, timerenewed';
        return array_values($DB->get_records_select(message::TABLE, $select, $params, 'timecreated DESC, id DESC', $fields));
    }

    /**
     * The last user that used each sender.
     * @param array $senders
     * @return string[] the full names keyed by the sender.
     */
    private function get_owners(array $senders): array {
        global $DB;
        $senders = array_unique(array_filter($senders, fn($sender) => (string)$sender !== ''));
        if (!$senders) {
            return [];
        }

        [$in, $params] = $DB->get_in_or_equal(array_map('strval', $senders), SQL_PARAMS_NAMED);
        $names = fields::for_name()->get_sql('u')->selects;
        $sql = "SELECT m.sender AS transfersender $names
                  FROM {" . message::TABLE . "} m
                  JOIN (SELECT MAX(id) AS id
                          FROM {" . message::TABLE . "}
                         WHERE receiverid > 0 AND sender $in
                      GROUP BY sender) latest ON latest.id = m.id
                  JOIN {user} u ON u.id = m.receiverid AND u.deleted = 0";

        $owners = [];
        foreach ($DB->get_records_sql($sql, $params) as $record) {
            $owners[$record->transfersender] = fullname($record);
        }

        return $owners;
    }
}

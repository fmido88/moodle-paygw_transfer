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
use paygw_transfer\local\messages\notifier;

/**
 * Tell the staff if no message is received for a long time, the SMS forwarder may be stopped.
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class check_silent extends scheduled_task {
    #[\Override]
    public function get_name(): string {
        return get_string('checksilent', 'paygw_transfer');
    }

    #[\Override]
    public function execute(): void {
        $period = (int)get_config('paygw_transfer', 'silentperiod');
        $last = (int)get_config('paygw_transfer', 'lastreceived');
        if ($period <= 0 || $last <= 0 || time() - $last <= $period) {
            return;
        }

        // Only once for each silence.
        if ((string)get_config('paygw_transfer', 'silentalerted') === (string)$last) {
            return;
        }

        $days = (int)floor((time() - $last) / DAYSECS);
        notifier::send_to_staff(
            'silent',
            'notify_silent',
            ['days' => $days],
            new url('/payment/gateway/transfer/result.php'),
            fn() => ['time' => userdate($last)]
        );
        set_config('silentalerted', $last, 'paygw_transfer');

        mtrace("No message is received for $days days, the staff is told.");
    }
}

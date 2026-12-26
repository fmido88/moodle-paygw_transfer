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

use core\exception\moodle_exception;
use core\task\adhoc_task;
use paygw_transfer\local\messages\message;
use paygw_transfer\local\sync\sync;

/**
 * Tell another site that a message is used in this one. If it fails it is repeated later by the tasks manager.
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_message extends adhoc_task {
    /** Stop looking for a message that the other site did not receive after this time. */
    public const WAIT = DAYSECS;

    /**
     * Get the name of the task.
     * @return string
     */
    public function get_name(): string {
        return get_string('syncmessage', 'paygw_transfer');
    }

    /**
     * Execute the task.
     * @return void
     */
    public function execute(): void {
        global $DB;
        $data = $this->get_custom_data();

        $token = sync::get_sites()[$data->site] ?? null;
        if ($token === null) {
            mtrace("{$data->site} is not in the list of the other sites anymore.");
            return;
        }

        $exists = $DB->record_exists(message::TABLE, ['id' => $data->messageid]);
        $message = $exists ? new message($data->messageid) : null;
        if ($message && !$message->is_done()) {
            mtrace("The message {$data->messageid} is not used anymore.");
            return;
        }

        $status = sync::send($data->site, $token, $data, self::get_subject($message));
        mtrace("{$data->site}: $status");

        if ($status === sync::NOTFOUND) {
            if (time() - $this->get_time_used($message, $data) < self::WAIT) {
                // The forwarder may send the message to the other site later.
                throw new moodle_exception('syncfailed', 'paygw_transfer', '', ['site' => $data->site, 'reason' => $status]);
            }
            return;
        }

        if ($status === sync::USEDBEFORE && $message) {
            // The same transfer paid twice, a manager has to check it.
            $warning = get_string('syncusedtwice', 'paygw_transfer', $data->site);
            if (strpos($message->subject, $warning) === false) {
                $message->subject = sync::cut_subject("$warning $message->subject");
                $message->update();
            }
        }
    }

    /**
     * Get the subject stored in the other site: who used the message and in which site.
     * @param message|null $message null if it is deleted.
     * @return string
     */
    public static function get_subject(?message $message): string {
        global $SITE;
        $sitename = format_string($SITE->fullname, true, ['context' => \context_system::instance()]);

        return sync::cut_subject(trim(($message ? $message->subject : '') . " in $sitename"));
    }

    /**
     * Get the time of using the message.
     * @param message|null $message
     * @param \stdClass $data
     * @return int
     */
    private function get_time_used(?message $message, \stdClass $data): int {
        return (int)($message ? $message->timemodified : $data->timecreated);
    }
}

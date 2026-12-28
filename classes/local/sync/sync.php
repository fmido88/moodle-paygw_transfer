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

namespace paygw_transfer\local\sync;

use core\exception\moodle_exception;
use core\task\manager;
use core_text;
use curl;
use paygw_transfer\local\messages\message;
use paygw_transfer\task\sync_message;

/**
 * Tell the other sites that receive the same messages that a transfer is used.
 *
 * Every site has a list of all the others. The site where the transfer is used tells each one of them,
 * the one that is told never tells the others.
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync {
    /** The other site marked its copy of the message as used. */
    public const DONE = 'done';

    /** The other site does not have this message, may be not received yet. */
    public const NOTFOUND = 'notfound';

    /** The message is already used for something else in the other site. */
    public const USEDBEFORE = 'usedbefore';

    /** The web service function. */
    public const FUNCTION = 'paygw_transfer_other_mark_done';

    /** Messages without a reference number are matched if received within this time. */
    public const PERIOD = 12 * HOURSECS;

    /**
     * Parse the list of sites, one in each line: the url then the token.
     * @param string $text
     * @return array{sites: string[], errors: int[]} the tokens keyed by the url, and the numbers of the lines not valid.
     */
    public static function parse_sites(string $text): array {
        $sites = $errors = [];
        foreach (preg_split('/\R/u', $text) as $index => $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            $parts = preg_split('/\s+/', $line);
            $url = rtrim($parts[0], '/');
            if (
                \count($parts) !== 2
                || !preg_match('~^https?://~i', $url)
                || clean_param($url, PARAM_URL) !== $url
                || !preg_match('/^[a-z0-9]+$/i', $parts[1])
            ) {
                // The line itself may hold a token, so it must not be displayed.
                $errors[] = $index + 1;
                continue;
            }
            $sites[$url] = $parts[1];
        }

        return ['sites' => $sites, 'errors' => $errors];
    }

    /**
     * Get the other sites.
     * @return string[] the tokens keyed by the url.
     */
    public static function get_sites(): array {
        global $CFG;
        $sites = self::parse_sites((string)get_config('paygw_transfer', 'othersites'))['sites'];
        unset($sites[rtrim($CFG->wwwroot, '/')]);

        return $sites;
    }

    /**
     * Queue telling all the other sites that this message is used.
     * @param message $message
     * @return void
     */
    public static function queue(message $message): void {
        foreach (array_keys(self::get_sites()) as $url) {
            $task = new sync_message();
            $task->set_component('paygw_transfer');
            $task->set_custom_data(self::get_data($url, $message));
            // The message may be marked more than one time in the same request.
            manager::queue_adhoc_task($task, true);
        }
    }

    /**
     * The data of a used message to be sent to another site.
     * @param string $url
     * @param message $message
     * @return \stdClass
     */
    private static function get_data(string $url, message $message): \stdClass {
        return (object)[
            'site'        => $url,
            'messageid'   => (int)$message->id,
            'sender'      => (string)$message->sender,
            'amount'      => $message->get_amount(),
            'reference'   => $message->get_reference(),
            'timecreated' => $message->get_time(),
        ];
    }

    /**
     * Tell the other sites now and check that none of them used the same transfer before.
     * The message must be already marked as used here, without holding its lock: if two sites do that
     * at the same time at least one of them knows about the other.
     * A site that does not answer does not stop the payment, the task queued before tells it later.
     * @param message $message
     * @return string[] the sites that used it before.
     */
    public static function get_sites_used(message $message): array {
        $used = [];
        foreach (self::get_sites() as $url => $token) {
            try {
                $status = self::send($url, $token, self::get_data($url, $message), sync_message::get_subject($message));
            } catch (moodle_exception $e) {
                // A user may be waiting for the page, the task queued before shows the same error.
                if (CLI_SCRIPT) {
                    mtrace($e->getMessage());
                }
                continue;
            }
            if ($status === self::USEDBEFORE) {
                $used[] = $url;
            }
        }

        return $used;
    }

    /**
     * The identifier of a message of this site in the other sites.
     * @param int $messageid
     * @return string
     */
    public static function get_origin(int $messageid): string {
        global $CFG;
        return sha1("{$CFG->wwwroot}|{$messageid}");
    }

    /**
     * Tell one site that a message is used.
     * @param string $url
     * @param string $token
     * @param \stdClass $data the custom data of the task.
     * @param string $subject where the message is used.
     * @throws moodle_exception if the site did not give a valid answer.
     * @return string one of DONE, NOTFOUND or USEDBEFORE.
     */
    public static function send(string $url, string $token, \stdClass $data, string $subject): string {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $curl = new curl();
        $response = $curl->post($url . '/webservice/rest/server.php', [
            'wstoken'            => $token,
            'wsfunction'         => self::FUNCTION,
            'moodlewsrestformat' => 'json',
            'sender'             => $data->sender,
            'amount'             => $data->amount,
            'timefrom'           => $data->timecreated - self::PERIOD,
            'timeto'             => $data->timecreated + self::PERIOD,
            'subject'            => $subject,
            'reference'          => $data->reference,
            'origin'             => self::get_origin($data->messageid),
        ], ['CURLOPT_CONNECTTIMEOUT' => 10, 'CURLOPT_TIMEOUT' => 30]);

        // Moodle answers with code 200 even if the token is wrong, so only a known status is a success.
        $answer = json_decode((string)$response);
        $status = \is_object($answer) ? ($answer->status ?? '') : '';
        if ($curl->get_errno() || !\in_array($status, [self::DONE, self::NOTFOUND, self::USEDBEFORE], true)) {
            $code = $curl->get_info()['http_code'] ?? 0;
            $reason = $curl->get_errno() ? $curl->error : ($answer->message ?? $answer->msg ?? "HTTP $code");
            throw new moodle_exception('syncfailed', 'paygw_transfer', '', ['site' => $url, 'reason' => s($reason)]);
        }

        return $status;
    }

    /**
     * Mark a message as used because another site used its own copy.
     * @param string $sender
     * @param float $amount
     * @param int $timefrom
     * @param int $timeto
     * @param string $subject
     * @param string $reference the reference number of the transfer, if any.
     * @param string $origin the identifier of the message in the other site.
     * @return string one of DONE, NOTFOUND or USEDBEFORE.
     */
    public static function receive(
        string $sender,
        float $amount,
        int $timefrom,
        int $timeto,
        string $subject,
        string $reference = '',
        string $origin = ''
    ): string {
        global $DB;

        // The same call may be repeated if its answer was lost, it must not use another transfer.
        if ($origin !== '' && $DB->record_exists(message::TABLE, ['origin' => $origin])) {
            return self::DONE;
        }

        [$where, $params] = message::get_same_sql($sender, $amount, $reference);
        $records = $DB->get_records_select(message::TABLE, $where, $params, 'id',
                                    'id, message, reference, done, timecreated, timesent');
        $gettime = fn($record) => (int)($record->timesent ?: $record->timecreated);
        if ($reference !== '') {
            $records = array_filter($records, fn($record) => message::reference_of($record) === $reference);
        } else {
            $records = array_filter($records, fn($record) => $gettime($record) >= $timefrom && $gettime($record) <= $timeto);
        }

        if (!$records) {
            return self::NOTFOUND;
        }

        // The nearest in time is the same transfer.
        $time = ($timefrom + $timeto) / 2;
        usort($records, fn($a, $b) => abs($gettime($a) - $time) <=> abs($gettime($b) - $time) ?: $a->id <=> $b->id);

        foreach ($records as $record) {
            if ($record->done) {
                continue;
            }
            try {
                message::use_once($record->id, fn(message $message) => $message->used_in_other_site($subject, $origin), true);
                return self::DONE;
            } catch (moodle_exception $e) {
                if ($e->errorcode !== 'usedbefore') {
                    throw $e;
                }
                // Used just now by another request.
            }
        }

        return self::USEDBEFORE;
    }

    /**
     * Cut a text to be stored as a subject.
     * @param string $subject
     * @return string
     */
    public static function cut_subject(string $subject): string {
        return core_text::substr($subject, 0, 255);
    }

    /**
     * Count the calls that failed and wait to be repeated, or stopped after many tries.
     * @return int
     */
    public static function count_failed(): int {
        global $DB;
        return $DB->count_records_select('task_adhoc', 'classname = :classname AND faildelay > 0',
                                         ['classname' => '\\' . sync_message::class]);
    }
}

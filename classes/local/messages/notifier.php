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

namespace paygw_transfer\local\messages;

use core\context\system;
use core\message\message as notification;
use core\url;
use core\user;
use paygw_transfer\local\claims\claim;

/**
 * Notifications to the users and to the staff.
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notifier {
    /**
     * Tell the user that the claim is finished.
     * @param claim $claim
     * @return void
     */
    public static function claim_closed(claim $claim): void {
        $user = user::get_user($claim->userid);
        if (!$user || $user->deleted || $user->suspended) {
            return;
        }

        $a = [
            'amount' => format_float($claim->amount, 2),
            'sender' => $claim->sender,
            'reason' => $claim->status === claim::REJECTED ? (string)$claim->reason : '',
        ];
        self::send($user, 'claimclosed', "notify_claim_{$claim->status}", $a, self::get_user_url());
    }

    /**
     * Tell the staff that a claim needs a decision.
     * @param claim $claim
     * @return void
     */
    public static function claim_needs_review(claim $claim): void {
        $user = user::get_user($claim->userid);
        $a = [
            'user'   => $user ? fullname($user) : '',
            'amount' => format_float($claim->amount, 2),
            'sender' => $claim->sender,
        ];
        $url = new url('/payment/gateway/transfer/review.php', ['id' => $claim->id]);
        self::send_to_staff('claimreview', 'notify_review', $a, $url, fn() => [
            'reason' => get_string('claimreason_' . $claim->reason, 'paygw_transfer'),
        ]);
    }

    /**
     * Send a notification to the staff who can use the transfers.
     * @param string $provider
     * @param string $string the identifier of the subject, the body has the suffix _body.
     * @param array $a
     * @param url $url
     * @param callable|null $localised returns more values of $a in the language of the current receiver.
     * @return void
     */
    public static function send_to_staff(string $provider, string $string, array $a, url $url, ?callable $localised = null): void {
        $fields = 'u.*';
        $staff = get_users_by_capability(system::instance(), 'paygw/transfer:markdone', $fields);
        foreach ($staff ?: get_admins() as $user) {
            self::send($user, $provider, $string, $a, $url, $localised);
        }
    }

    /**
     * The page of the transfers of the user.
     * @return url
     */
    private static function get_user_url(): url {
        return new url('/payment/gateway/transfer/transfers.php');
    }

    /**
     * Send one notification in the language of its receiver.
     * @param \stdClass $user
     * @param string $provider
     * @param string $string
     * @param array $a
     * @param url $url
     * @param callable|null $localised
     * @return void
     */
    private static function send(
        \stdClass $user,
        string $provider,
        string $string,
        array $a,
        url $url,
        ?callable $localised = null
    ): void {
        $oldlang = force_current_language($user->lang);
        try {
            if ($localised) {
                $a = array_merge($a, $localised());
            }
            $body = get_string("{$string}_body", 'paygw_transfer', $a);

            $message = new notification();
            $message->component         = 'paygw_transfer';
            $message->name              = $provider;
            $message->userfrom          = user::get_noreply_user();
            $message->userto            = $user;
            $message->subject           = get_string($string, 'paygw_transfer', $a);
            $message->fullmessage       = $body;
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml   = text_to_html(s($body), false, false);
            $message->smallmessage      = $message->subject;
            $message->notification      = 1;
            $message->contexturl        = $url->out(false);
            $message->contexturlname    = get_string('claims', 'paygw_transfer');
        } finally {
            force_current_language($oldlang);
        }

        message_send($message);
    }
}

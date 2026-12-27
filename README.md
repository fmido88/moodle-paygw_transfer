# Transfer to Mobile Wallet or InstaPay (paygw_transfer)

A Moodle payment gateway for transfers to a mobile wallet or an InstaPay address. An SMS forwarder
application on your phone sends the transfer messages to the site. The payer writes the sender, the
amount and the day of the transfer, and the plugin delivers the order or tops up the wallet of
`enrol_wallet`.

## Requirements

- Moodle 5.0 or later.
- The plugin `enrol_wallet`, to top up wallets.
- Working cron, every minute.
- A phone with an SMS forwarder application that can send a POST request.

## Setup

1. Put the plugin in `payment/gateway/transfer` and complete the installation from
   _Site administration > Notifications_.
2. In the settings of the plugin set a long **secret key**. Without it, anyone who knows the address
   can send a fake message.
3. Write your **wallet numbers** and **InstaPay addresses**, for the whole site or for each payment
   account in the gateway settings of that account.
4. Enable the gateway for a payment account.
5. In the forwarder application send each message to
   `https://your.site/payment/gateway/transfer/webhook.php`.

### Data sent by the forwarder

Send it in the request body, as form fields or as JSON. Never in the URL, it is stored in logs.

| Field       | Required | Meaning |
|-------------|----------|---------|
| `message`   | yes      | The text of the SMS. |
| `secret`    | yes, if it is set | The secret key. The `Authorization` header works too. |
| `time`      | no       | When the SMS was sent: a date, or a timestamp in seconds or milliseconds. |
| `accountid` | no       | The id of the only payment account that can use this message. |

A message with an unknown `accountid` is saved, but only the staff can use it.

## How a transfer is used

- If the message is already received, the payer gets the item at once.
- If not, the request waits and is completed when the message arrives. The payer sees it in
  _My transfers_, and can cancel it or add a screenshot.
- The staff decides in _Reports > Transfer requests_ when there is a doubt: more than one message
  fits, two users ask for the same transfer, the sender is known for another user, another site used
  the transfer, or the payer added a screenshot. The screenshot is deleted after the decision.
- An unused transfer expires after 7 days. The period is in the settings. Only a user with the
  capability `paygw/transfer:unexpire` can make it valid again. No role has it by default.

## When the format of the messages changes

Add a regular expression in _Formats of the messages_ in the settings, then use the link there to
test a message and to read again those that could not be read. The built-in formats are always kept.

## More than one site

If several sites receive the same messages, a transfer used in one site is marked as used in the others.

1. Install the same version in all of them.
2. In each site enable web services and the REST protocol, and create a token for the service
   `paygw_transfer_other_sites`. Its user needs `paygw/transfer:markdone` and `webservice/rest:use`.
3. In each site write all the others in **Other sites**, one in each line: the address, a space, the token.

## License

2026 Mohammad Farouk <phun.for.physics@gmail.com>

This program is free software: you can redistribute it and/or modify it under
the terms of the GNU General Public License as published by the Free Software
Foundation, either version 3 of the License, or (at your option) any later
version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY
WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A
PARTICULAR PURPOSE.  See the GNU General Public License for more details.

You should have received a copy of the GNU General Public License along with
this program.  If not, see <https://www.gnu.org/licenses/>.

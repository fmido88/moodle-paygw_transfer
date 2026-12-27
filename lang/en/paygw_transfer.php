<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Plugin strings are defined here.
 *
 * @package     paygw_transfer
 * @category    string
 * @copyright   2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();
$string['acceptclaim'] = 'Accept';
$string['acceptwithreason'] = 'To accept, leave the reason empty. To refuse, press Refuse.';
$string['account_instapayaddresses'] = 'InstaPay addresses of this account';
$string['account_instapayaddresses_help'] = 'The addresses that users of this account transfer to. Leave it empty to use those in the settings of the plugin.';
$string['account_walletnumbers'] = 'Wallet numbers of this account';
$string['account_walletnumbers_help'] = 'The numbers that users of this account transfer to. Leave it empty to use those in the settings of the plugin.';
$string['accountid'] = 'Payment account id';
$string['accountid_desc'] = '{$a} - to receive messages for this account only, add <code>accountid={$a}</code> to the data that the SMS forwarder sends. A message without it can be used by any account.';
$string['addproof'] = 'Add a screenshot';

$string['address_required'] = 'Address is required, InstaPay payment address without @instapay';
$string['agree'] = 'I Agree and aware';
$string['allclaims'] = 'All requests';
$string['alreadyused'] = 'Already used before';
$string['amount'] = 'Amount';
$string['amount_invalid'] = 'This amount is invalid it should be a positive whole number.';
$string['autodeliver'] = 'Pay automatically for saved senders';
$string['autodeliver_desc'] = 'When a message comes from a saved sender, and its owner has a single unpaid order with exactly the same amount, pay this order without asking. It works only if the secret key is set.';
$string['cancelclaim'] = 'Cancel request';
$string['cancelclaimconfirm'] = 'Do you want to cancel your transfer request of {$a->amount} from {$a->sender}?';

$string['cannotusenow'] = 'Cannot use this feature now, you can retry in {$a->hours} hours : {$a->min} minutes : {$a->sec} seconds';
$string['charger'] = 'Charger';
$string['checksilent'] = 'Check that transfer messages are still received';
$string['claimamounterror'] = 'The amount of this transfer is less than the cost of the order.';
$string['claimapproved'] = 'The request is accepted and completed.';
$string['claimclosed'] = 'This transfer request is already finished.';
$string['claimexists'] = 'You already told us about this transfer, we are waiting for its message.';
$string['claimfor'] = 'For';
$string['claimnotcompleted'] = 'The request is accepted but it is not completed. Its status now is: {$a}.';
$string['claimordererror'] = 'The item of this transfer request cannot be paid any more.';
$string['claimreason'] = 'Reason';
$string['claimreason_disputed'] = 'Another user asked for the same transfer';
$string['claimreason_failed'] = 'The delivery failed, check the user before accepting it again';
$string['claimreason_multiple'] = 'More than one message fits this data';
$string['claimreason_order'] = 'The order is paid, deleted or costs more';
$string['claimreason_othersite'] = 'The same transfer is used in another site';
$string['claimreason_otheruser'] = 'The sender is known for another user';
$string['claimreason_proof'] = 'The user added a proof';
$string['claimrefused'] = 'The request is refused.';
$string['claims'] = 'Transfer requests';
$string['claimsaved_cancelled'] = 'This transfer request is cancelled.';
$string['claimsaved_completed'] = 'Your transfer is received and used successfully.';
$string['claimsaved_expired'] = 'This transfer request is expired.';
$string['claimsaved_processing'] = 'Your transfer is received, we are completing your request.';
$string['claimsaved_rejected'] = 'This transfer request is refused.';
$string['claimsaved_review'] = 'We saved your data, a member of our staff will review it.';
$string['claimsaved_waiting'] = 'We did not receive the message of this transfer yet. We saved your data and it will be completed automatically when the message arrives.';
$string['claimsopen'] = 'Transfers that you told us about and are not completed yet: {$a}.';
$string['claimstatus_cancelled'] = 'Cancelled';
$string['claimstatus_completed'] = 'Completed';
$string['claimstatus_expired'] = 'Expired';
$string['claimstatus_processing'] = 'In progress';
$string['claimstatus_rejected'] = 'Refused';
$string['claimstatus_review'] = 'Under review';
$string['claimstatus_waiting'] = 'Waiting for the message';
$string['claimstoomany'] = 'You already have {$a} transfers that are not completed yet. Cancel a wrong one or wait until they are completed.';
$string['claimsubject'] = 'Used by the transfer request {$a}';
$string['cleanclaims'] = 'Clean up transfer requests, proofs and old messages';
$string['cleanorphanedorders'] = 'Delete unpaid orders of deleted items';
$string['completed'] = 'Completed';
$string['completedtransfers'] = 'Completed transfers';
$string['component'] = 'Component';
$string['confirm_save_msg'] = 'It is appear that you have been using this identifier {$a} for a while, we can save it in our database so you will be automatically charged whenever you send again from it with no need to confirm the sending details again. PLEASE NOTE THAT this identifier should be belonging to you and only you to avoid any mistakes.';
$string['confirmdeletemessage'] = 'Are you sure you want to delete this message: {$a}';
$string['confirmdeleteorder'] = 'Are you sure you want to delete this order?';
$string['confirmreceived'] = 'I checked that this money is really received';
$string['confirmreceivedrequired'] = 'To accept without a message, tick this box.';
$string['created'] = 'Created';
$string['creditsuccess'] = 'Transaction complete and you wallet charged by {$a->amount}. Your balance before was: {$a->before} And net amount {$a->credit} added. Your balance now is: {$a->after}';
$string['creditwarning'] = 'Please make sure that the data is absolute correct to be able to credit correctly.<br>If the data is wrong you cannot retry immediately.';

$string['declined'] = 'Declined';
$string['deletemessage'] = 'Delete message';
$string['deleteorder'] = 'Delete order';
$string['deletesender'] = 'Delete sender';
$string['deletesenderconfirm'] = 'Are you sure that you want to delete this saved sender?';
$string['done'] = 'done';
$string['dontsave'] = 'No don\'t save it';

$string['editsender'] = 'Edit sender';
$string['enablecredit'] = 'Enable self-credit';
$string['enablecredit_desc'] = 'If enabled users can credit themselves according to the data in the sms table.';
$string['error_donewithnovalue'] = 'Please select a record to mark as done before charging a user\'s wallet';
$string['event_claim_reviewed'] = 'Transfer request reviewed';
$string['event_message_deleted'] = 'Transfer message deleted';
$string['event_message_reopened'] = 'Transfer message marked as not used';
$string['event_message_unexpired'] = 'Expired transfer message made valid again';
$string['event_message_used'] = 'Transfer message used';
$string['exact_amount'] = 'Exact Amount';
$string['exact_amount_help'] = 'The exact amount sent. (for example if you sent 51, don\'t write 50)';
$string['exact_day'] = 'Exact Day';
$string['exact_day_help'] = 'Select the day at which the payment sent.';
$string['expired'] = 'Expired';
$string['expiry'] = 'Validity of unused transfers';
$string['expiry_desc'] = 'A transfer that is not used within this time after receiving its message expires, and nobody can use it. Only a user with the capability paygw/transfer:unexpire can make it valid again. The requests that wait for a message expire after the same time. Use 0 to never expire.';

$string['failed'] = 'Failed';
$string['from'] = 'From';

$string['gateway'] = 'Gateway';
$string['gatewaydescription'] = 'Transfer the fee to a mobile wallet or InstaPay, complete your payment by entering the exact data of the transfer process or contact administration for help.';
$string['gatewayname'] = 'Transfer';

$string['instapay'] = 'InstaPay';
$string['instapay_address'] = 'InstaPay Address (without @instapay)';
$string['instapay_address_help'] = 'Your instapay account address only if you send to our instapay, if you sent to wallet please use wallet option.';
$string['instapay_description_body'] = 'After sending credit to our InstaPay account<br>{$a}<br>You can enter here the precise data (the exact amount sent, the InstaPay address without @instapay) then the payment will be processed automatically';
$string['instapay_description_label'] = 'Pay by transfer to InstaPay';
$string['instapayaddresses_config'] = 'Instapay Addresses';
$string['instapayaddresses_config_desc'] = 'Add a clear list of instapay number or address that the user should send the fee to. (could include qr code images)';
$string['insufficentamount'] = 'Insufficient amount {$a->amount}, the required amount for this item is {$a->cost}.';
$string['invalidsender'] = 'Invalid sender, it should be small letters, numbers and may be containing ( . , - , _ )';
$string['itemid'] = 'Item id';
$string['keeptext'] = 'Keep the text of old messages';
$string['keeptext_desc'] = 'Delete the text of the used and expired messages after this time, the other data is kept. Use 0 to keep it for ever.';

$string['lastupdate'] = 'Last update';
$string['limitbetween'] = 'Duration between two successive tries';
$string['limitbetween_desc'] = 'Users cannot try to credit themselves multiple time withing this period.';

$string['markdone'] = 'Mark as completed payment';
$string['markmessagedone'] = 'Mark message as done';
$string['markmessageundone'] = 'Mark message as undone';
$string['maxtries'] = 'Number of tries';
$string['maxtries_desc'] = 'How many wrong or not received transfers a user can enter within the duration above, from 1 to 99.';
$string['message'] = 'Message';
$string['messageexpired'] = 'This transfer is expired because it was not used in time, contact support for further information.';
$string['messageid'] = 'Message id';
$string['messageprovider:claimclosed'] = 'Your transfer request is finished';
$string['messageprovider:claimreview'] = 'A transfer request needs a review';
$string['messageprovider:silent'] = 'No transfer messages are received';
$string['messageprovider:unused'] = 'Unused transfers';
$string['messagereserved'] = 'The message with id {$a} is reserved for this request. If you refuse the request it stays used, you can mark it as unused from the messages report.';
$string['messages'] = 'Messages';
$string['messages_report'] = 'Transfer messages';
$string['messagestate'] = 'Reading result';
$string['multiplemsgs'] = 'Multiple messages stored with the same data, cannot credit you without manual verification, please contact support.';
$string['mytransfers'] = 'My transfers';

$string['new'] = 'New';
$string['noclaims'] = 'You have no transfer requests.';
$string['nofuture'] = 'Sorry, we didn\'t invent something to make us able to receive message from the future yet, make sure that day  didn\'t pass the current day';
$string['nomatchdata'] = 'No messages in with this data.';
$string['noproof'] = 'There is no screenshot.';
$string['nosmss'] = 'There is no sms\'s in this period of time, try change another period';
$string['nosecretwarning'] = 'The secret key is empty, so anyone who knows the address of the webhook can send a fake transfer message and pay with it. Set a long secret key here and the same one in the SMS forwarder application.';
$string['notexpired'] = 'This message is not expired.';
$string['notify_claim_completed'] = 'Your transfer of {$a->amount} is accepted';
$string['notify_claim_completed_body'] = 'We received your transfer of {$a->amount} from {$a->sender} and completed your request.';
$string['notify_claim_expired'] = 'Your transfer of {$a->amount} is not received';
$string['notify_claim_expired_body'] = 'We did not receive the message of your transfer of {$a->amount} from {$a->sender} in time. If you sent it, contact support.';
$string['notify_claim_rejected'] = 'Your transfer of {$a->amount} is refused';
$string['notify_claim_rejected_body'] = 'Your transfer of {$a->amount} from {$a->sender} is refused. {$a->reason}';
$string['notify_review'] = 'A transfer of {$a->amount} needs a review';
$string['notify_review_body'] = '{$a->user} asked for a transfer of {$a->amount} from {$a->sender}. {$a->reason}.';
$string['notify_silent'] = 'No transfer messages for {$a->days} days';
$string['notify_silent_body'] = 'No transfer message is received since {$a->time} ({$a->days} days). Check that the SMS forwarder is working.';
$string['notify_unused'] = '{$a->count} transfers are not used';
$string['notify_unused_body'] = '{$a->count} transfers with a total of {$a->total} are not used:

{$a->list}';
$string['notify_unused_expired'] = '(expired)';
$string['notify_unused_line'] = '{$a->date} | {$a->amount} | {$a->sender}';
$string['notify_unused_more'] = 'and {$a} more.';
$string['notify_unused_owner'] = '- probably {$a}';
$string['notransfers'] = 'You have no completed transfers.';
$string['notused'] = 'Not used';
$string['onlyreview'] = 'Under review';

$string['orderalreadypaid'] = 'This order is already paid. Your transfer was not used.';
$string['orderentity'] = 'Order';
$string['orderid'] = 'Order id';
$string['ordernotavailable'] = 'The order cannot be loaded, its item may be deleted.';
$string['orders'] = 'Orders';
$string['orders_report'] = 'Transfer payment gateway orders';
$string['otheraccount'] = 'This transfer was sent to another account, it cannot pay for this item. Contact support for further information.';

$string['othersites'] = 'Other sites';
$string['othersites_desc'] = 'All the other sites that receive the same messages, one in each line: the url, a space, then the web service token. A transfer used in one site is marked as used in all of them.<br>Example: https://example.com 0123456789abcdef0123456789abcdef<br>Each site must have this same version of the plugin and all the others in its own list. In each site enable web services and the REST protocol, then create a token for the service "paygw_transfer_other_sites" to a user that has the capabilities paygw/transfer:markdone and webservice/rest:use.';
$string['othersites_invalid'] = 'Each line must be a url then a token, separated by a space. Check line: {$a}';
$string['pattern_amount'] = 'Amount';
$string['pattern_amount_desc'] = 'The amount must be in the first group. Example: <code>You got (\\d[\\d,.]*) EGP</code>';
$string['pattern_balance'] = 'Balance to be removed';
$string['pattern_balance_desc'] = 'The whole matched text is removed from the message before saving it. Example: <code>Your credit is [\\d,.]+</code>';
$string['pattern_ignore'] = 'Messages that are not transfers';
$string['pattern_ignore_desc'] = 'A message that matches is saved but no one can use it. Example: <code>special offer</code>';
$string['pattern_instapay'] = 'InstaPay sender';
$string['pattern_instapay_desc'] = 'The address of the sender must be in the first group. Example: <code>by ([\\w.-]+)@</code>';
$string['pattern_invalid'] = 'Not a valid pattern, or it matches any text. Check line: {$a}';
$string['pattern_invalidgroup'] = 'Not a valid pattern, it matches any text, or it has no group ( ) for the value. Check line: {$a}';
$string['pattern_reference'] = 'Operation number';
$string['pattern_reference_desc'] = 'The number must be in the first group. Example: <code>Operation (\\d{6,})</code>';
$string['pattern_wallet'] = 'Wallet sender';
$string['pattern_wallet_desc'] = 'The mobile number of the sender must be in the first group. Example: <code>sender (01\\d{9})</code>';
$string['patterns'] = 'Formats of the messages';
$string['patterns_desc'] = 'The plugin knows the usual messages of the wallets and InstaPay. If the format of the messages changes, add here a regular expression for the new one, one in each line. They are tried before the built-in ones, which are always kept. A line is a full pattern such as <code>/from (\\d+)/i</code> or only its content. After saving, <a href="{$a}">test a message</a>.';
$string['paybytransfer_title'] = 'Pay by transfer to mobile wallet or instapay';
$string['payment_successful'] = 'Payment successful';
$string['paymentarea'] = 'Payment Area';
$string['paymentid'] = 'Payment Id';
$string['pending'] = 'Pending';
$string['pluginname'] = 'Transfer to Mobile Wallet or InstaPay';
$string['privacy:metadata:core_files'] = 'The proofs of transfers that users upload.';
$string['privacy:metadata:othersites'] = 'Used transfers are told to the other sites that receive the same messages.';
$string['privacy:metadata:othersites:amount'] = 'The amount of the transfer.';
$string['privacy:metadata:othersites:sender'] = 'The sender of the transfer.';
$string['privacy:metadata:othersites:subject'] = 'Who used it and where, may contain the name of a user.';
$string['privacy:metadata:othersites:timecreated'] = 'The time of the transfer.';
$string['privacy:metadata:paygw_transfer_claims'] = 'The transfers that users told about.';
$string['privacy:metadata:paygw_transfer_claims:amount'] = 'The amount of the transfer.';
$string['privacy:metadata:paygw_transfer_claims:day'] = 'The day of the transfer.';
$string['privacy:metadata:paygw_transfer_claims:reason'] = 'Why it needs a review or is refused.';
$string['privacy:metadata:paygw_transfer_claims:reviewerid'] = 'The user who reviewed the request.';
$string['privacy:metadata:paygw_transfer_claims:sender'] = 'The mobile number or InstaPay address of the sender.';
$string['privacy:metadata:paygw_transfer_claims:status'] = 'The status of the request.';
$string['privacy:metadata:paygw_transfer_claims:timecreated'] = 'When the request is made.';
$string['privacy:metadata:paygw_transfer_claims:timemodified'] = 'When the request is changed.';
$string['privacy:metadata:paygw_transfer_claims:userid'] = 'The user who made the request.';
$string['privacy:metadata:paygw_transfer_messages'] = 'The messages of the received transfers.';
$string['privacy:metadata:paygw_transfer_messages:amount'] = 'The amount of the transfer.';
$string['privacy:metadata:paygw_transfer_messages:chargerid'] = 'The user who marked it as used.';
$string['privacy:metadata:paygw_transfer_messages:message'] = 'The text of the message.';
$string['privacy:metadata:paygw_transfer_messages:receiverid'] = 'The user who used the transfer.';
$string['privacy:metadata:paygw_transfer_messages:reference'] = 'The operation number.';
$string['privacy:metadata:paygw_transfer_messages:sender'] = 'The mobile number or InstaPay address of the sender.';
$string['privacy:metadata:paygw_transfer_messages:subject'] = 'Who and where the message is used.';
$string['privacy:metadata:paygw_transfer_messages:timecreated'] = 'When the message is received.';
$string['privacy:metadata:paygw_transfer_messages:timemodified'] = 'When the message is changed.';
$string['privacy:metadata:paygw_transfer_messages:timesent'] = 'When the message is sent.';
$string['privacy:metadata:paygw_transfer_orders'] = 'The orders paid by transfer.';
$string['privacy:metadata:paygw_transfer_orders:component'] = 'The component of the item.';
$string['privacy:metadata:paygw_transfer_orders:itemid'] = 'The item.';
$string['privacy:metadata:paygw_transfer_orders:paymentid'] = 'The payment.';
$string['privacy:metadata:paygw_transfer_orders:status'] = 'The status of the order.';
$string['privacy:metadata:paygw_transfer_orders:timecreated'] = 'When the order is made.';
$string['privacy:metadata:paygw_transfer_orders:timemodified'] = 'When the order is changed.';
$string['privacy:metadata:paygw_transfer_orders:userid'] = 'The user of the order.';
$string['privacy:metadata:paygw_transfer_saved'] = 'The saved senders of users.';
$string['privacy:metadata:paygw_transfer_saved:sender'] = 'The mobile number or InstaPay address.';
$string['privacy:metadata:paygw_transfer_saved:timecreated'] = 'When it is saved.';
$string['privacy:metadata:paygw_transfer_saved:timemodified'] = 'When it is changed.';
$string['privacy:metadata:paygw_transfer_saved:userid'] = 'The owner of the sender.';
$string['privacy:metadata:paygw_transfer_tries'] = 'The tries of users to enter a transfer.';
$string['privacy:metadata:paygw_transfer_tries:timecreated'] = 'The time of the try.';
$string['privacy:metadata:paygw_transfer_tries:userid'] = 'The user.';
$string['processmessage'] = 'Look for the request of a new transfer';
$string['proof'] = 'Screenshot';
$string['proofattached'] = 'Screenshot added';
$string['proofinstructions'] = 'Upload one clear screenshot of the transfer (JPG, PNG or WebP, up to 5 MB).';
$string['proofinvalid'] = 'This file is not a valid JPG, PNG or WebP image.';
$string['proofrequired'] = 'Add one image.';
$string['proofsaved'] = 'Your screenshot is saved.';

$string['receiveat'] = 'Received at';
$string['receiver'] = 'Receiver';
$string['redirecting'] = 'Redirecting to <a href="{$a}">{$a}</a>';
$string['refuseclaim'] = 'Refuse';
$string['refusereason'] = 'Reason of refusing (the user sees it)';
$string['refusereasonrequired'] = 'Write why you refuse it.';
$string['refusereasontoolong'] = 'Use 255 characters or less.';
$string['replaceproof'] = 'Replace the screenshot';
$string['reportunused'] = 'Report the unused transfers';
$string['rereadbutton'] = 'Read again the messages that could not be read';
$string['rereadresult'] = '{$a->read} of {$a->total} messages are read now.';
$string['reviewclaim'] = 'Review transfer request';
$string['reviewer'] = 'Reviewed by';
$string['round_amount'] = 'Round Amount';

$string['saved_senders'] = 'Payment gateway transfer saved senders';
$string['savesender'] = 'Save sender id';
$string['savingpayment'] = 'Confirm Saving payment Method';
$string['secretkey'] = 'Secret key';
$string['secretkey_desc'] = 'A unique secret key that should be matched with that in the message to ensure secure webhook if needed';
$string['selectmessage'] = 'Select message';
$string['sender'] = 'Sender';
$string['sender_invalid'] = 'Sender data is invalid, mobile number in case of wallet transfer should start with 01 and contain 11 numbers in total';
$string['sender_required'] = 'Sender is required, mobile number in case of wallet transfer';
$string['sendernumber'] = 'Sender number';
$string['sendernumber_help'] = 'Write down the mobile number from which the amount has been sent.';
$string['silentperiod'] = 'Alert if no messages are received';
$string['silentperiod_desc'] = 'Tell the staff if no message is received for this time, the SMS forwarder may be stopped. Use 0 to disable it.';
$string['state_other'] = 'Not a transfer';
$string['state_read'] = 'Read';
$string['state_unread'] = 'Cannot be read';
$string['status'] = 'Status';
$string['subject'] = 'Status';
$string['submit_filter'] = 'Filter';
$string['success'] = 'Success';

$string['syncfailed'] = 'Cannot mark the transfer as used in {$a->site}: {$a->reason}';
$string['syncfailedcount'] = '{$a} transfers are not yet marked as used in the other sites. They are retried automatically, check the site address, the token and the ad hoc tasks if this continues.';
$string['syncmessage'] = 'Mark a transfer as used in the other sites';
$string['syncusedtwice'] = '[Used also in {$a}]';
$string['testcleanmessage'] = 'Text after removing the balance';
$string['testmessage'] = 'Message text';
$string['testpatterns'] = 'Test the formats of the messages';
$string['testpatterns_desc'] = 'Paste one message to see what the saved formats read from it. Nothing is saved.';
$string['testrun'] = 'Test';
$string['timecreated'] = 'Time Created';
$string['timemodified'] = 'Time Modified';
$string['to'] = 'To';
$string['toomanymessagestoshow'] = 'Too many messages to show';
$string['topup_desc'] = 'Self-credit by the user.';
$string['topupbytransfer'] = 'Topup your site wallet by transfer';
$string['topupdisabled'] = 'Topping up the wallet by transfer is not enabled.';
$string['transfer:delete'] = 'Delete transfer messages';
$string['transfer:markdone'] = 'Mark transfer messages as done';
$string['transfer:unexpire'] = 'Make expired transfers valid again';
$string['transfer:viewreport'] = 'View orders report';
$string['transfer:viewsms'] = 'view messages table';
$string['transferday'] = 'Day of the transfer';

$string['undoneonly'] = 'Show undone only';
$string['unexpire'] = 'Make valid again';
$string['unexpireconfirm'] = 'Do you want to make the expired transfer of {$a->amount} from {$a->sender} valid again?';
$string['unexpired'] = 'The transfer is valid again.';
$string['unknownaccount'] = 'Unknown account';
$string['used'] = 'Used';
$string['usedbefore'] = 'This transaction has been used before, contact support for further information.';

$string['vc_transactions'] = 'Vodafone Cash Transactions';

$string['wallet'] = 'Mobile Wallet';
$string['wallet_description_body'] = 'After sending credit to number <br>{$a}<br>from any wallet, you can enter here the precise data (the exact amount sent, the mobile number from which you sent this amount) then the payment will be processed automatically';
$string['wallet_description_label'] = 'Pay by transfer to mobile wallet';
$string['walletnumbers_config'] = 'Wallet numbers';
$string['walletnumbers_config_desc'] = 'Add a clear list of wallet number that the user could transfer to';
$string['wallettopup'] = 'Wallet top-up';
$string['yourclaims'] = 'Your transfer requests';

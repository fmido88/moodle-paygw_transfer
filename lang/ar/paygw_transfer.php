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
$string['acceptclaim'] = 'قبول';
$string['acceptwithreason'] = 'للقبول، اترك خانة السبب فارغة. للرفض، اضغط على رفض.';
$string['account_instapayaddresses'] = 'عناوين إنستاباي الخاصة بهذا الحساب';
$string['account_instapayaddresses_help'] = 'العناوين التي يحوّل إليها مستخدمو هذا الحساب. اتركها فارغة لاستخدام العناوين الموجودة في إعدادات الإضافة.';
$string['account_walletnumbers'] = 'أرقام المحافظ الخاصة بهذا الحساب';
$string['account_walletnumbers_help'] = 'الأرقام التي يحوّل إليها مستخدمو هذا الحساب. اتركها فارغة لاستخدام الأرقام الموجودة في إعدادات الإضافة.';
$string['accountid'] = 'معرّف حساب الدفع';
$string['accountid_desc'] = '{$a} - لاستقبال الرسائل الخاصة بهذا الحساب فقط، أضف <code>accountid={$a}</code> إلى البيانات التي يرسلها تطبيق إعادة توجيه الرسائل. الرسالة التي لا تحتويه يمكن لأي حساب استخدامها.';
$string['addproof'] = 'إضافة صورة التحويل';

$string['address_required'] = 'العنوان مطلوب، وهو عنوان الدفع في إنستاباي بدون @instapay';
$string['agree'] = 'أوافق وأدرك ذلك';
$string['allclaims'] = 'كل الطلبات';
$string['alreadyused'] = 'سبق استخدامه';
$string['amount'] = 'المبلغ';
$string['amount_invalid'] = 'هذا المبلغ غير صحيح، ويجب أن يكون عددًا صحيحًا موجبًا.';
$string['autodeliver'] = 'الدفع تلقائيًا للمرسلين المحفوظين';
$string['autodeliver_desc'] = 'عندما تأتي رسالة من مرسل محفوظ، ولدى صاحبها طلب واحد غير مدفوع بنفس المبلغ تمامًا، يُدفع هذا الطلب دون سؤال. يعمل هذا فقط إذا كان المفتاح السري مضبوطًا.';
$string['cancelclaim'] = 'إلغاء الطلب';
$string['cancelclaimconfirm'] = 'هل تريد إلغاء طلب التحويل البالغ {$a->amount} من {$a->sender}؟';

$string['cannotusenow'] = 'لا يمكن استخدام هذه الميزة الآن، يمكنك المحاولة مرة أخرى بعد {$a->hours} ساعة و{$a->min} دقيقة و{$a->sec} ثانية';
$string['charger'] = 'المسؤول عن الشحن';
$string['checksilent'] = 'التحقق من أن رسائل التحويل ما زالت تصل';
$string['claimamounterror'] = 'مبلغ هذا التحويل أقل من تكلفة الطلب.';
$string['claimapproved'] = 'تم قبول الطلب وإتمامه.';
$string['claimclosed'] = 'تم إغلاق طلب التحويل هذا من قبل.';
$string['claimexists'] = 'لقد أخبرتنا بهذا التحويل من قبل، ونحن في انتظار رسالته.';
$string['claimfor'] = 'مقابل';
$string['claimnotcompleted'] = 'تم قبول الطلب لكنه لم يكتمل. حالته الآن: {$a}.';
$string['claimordererror'] = 'لا يمكن دفع العنصر الخاص بطلب التحويل هذا بعد الآن.';
$string['claimreason'] = 'السبب';
$string['claimreason_disputed'] = 'طلب مستخدم آخر نفس التحويل';
$string['claimreason_failed'] = 'فشل التسليم، تحقق من المستخدم قبل قبوله مرة أخرى';
$string['claimreason_multiple'] = 'أكثر من رسالة تطابق هذه البيانات';
$string['claimreason_order'] = 'الطلب مدفوع أو محذوف أو تكلفته أكبر';
$string['claimreason_othersite'] = 'نفس التحويل مستخدم في موقع آخر';
$string['claimreason_otheruser'] = 'المرسل معروف لمستخدم آخر';
$string['claimreason_proof'] = 'أضاف المستخدم صورة التحويل';
$string['claimrefused'] = 'تم رفض الطلب.';
$string['claims'] = 'طلبات التحويل';
$string['claimsaved_cancelled'] = 'تم إلغاء طلب التحويل هذا.';
$string['claimsaved_completed'] = 'تم استلام تحويلك واستخدامه بنجاح.';
$string['claimsaved_expired'] = 'طلب التحويل هذا منتهي الصلاحية.';
$string['claimsaved_processing'] = 'تم استلام تحويلك، ونحن نُكمل طلبك.';
$string['claimsaved_rejected'] = 'تم رفض طلب التحويل هذا.';
$string['claimsaved_review'] = 'حفظنا بياناتك، وسيراجعها أحد أفراد فريق العمل لدينا.';
$string['claimsaved_waiting'] = 'لم نستلم رسالة هذا التحويل بعد. حفظنا بياناتك، وسيكتمل الطلب تلقائيًا عند وصول الرسالة.';
$string['claimsopen'] = 'التحويلات التي أخبرتنا بها ولم تكتمل بعد: {$a}.';
$string['claimstatus_cancelled'] = 'ملغى';
$string['claimstatus_completed'] = 'مكتمل';
$string['claimstatus_expired'] = 'منتهي الصلاحية';
$string['claimstatus_processing'] = 'قيد التنفيذ';
$string['claimstatus_rejected'] = 'مرفوض';
$string['claimstatus_review'] = 'قيد المراجعة';
$string['claimstatus_waiting'] = 'في انتظار الرسالة';
$string['claimstoomany'] = 'لديك بالفعل {$a} من التحويلات غير المكتملة. ألغِ التحويل الخاطئ أو انتظر حتى تكتمل.';
$string['claimsubject'] = 'مستخدم بواسطة طلب التحويل {$a}';
$string['cleanclaims'] = 'تنظيف طلبات التحويل وصور التحويل والرسائل القديمة';
$string['cleanorphanedorders'] = 'حذف الطلبات غير المدفوعة للعناصر المحذوفة';
$string['completed'] = 'مكتمل';
$string['completedtransfers'] = 'التحويلات المكتملة';
$string['component'] = 'المكوّن';
$string['confirm_save_msg'] = 'يبدو أنك تستخدم هذا المعرّف {$a} منذ فترة. يمكننا حفظه في قاعدة بياناتنا، فيتم الدفع تلقائيًا كلما أرسلت منه مرة أخرى دون الحاجة إلى تأكيد تفاصيل الإرسال من جديد. يرجى ملاحظة أن هذا المعرّف يجب أن يكون ملكًا لك وحدك لتجنب أي أخطاء.';
$string['confirmdeletemessage'] = 'هل أنت متأكد من أنك تريد حذف هذه الرسالة: {$a}';
$string['confirmdeleteorder'] = 'هل أنت متأكد من أنك تريد حذف هذا الطلب؟';
$string['confirmreceived'] = 'تحققت من أن هذا المبلغ وصل فعلًا';
$string['confirmreceivedrequired'] = 'للقبول دون رسالة، حدّد هذا المربع.';
$string['created'] = 'تاريخ الإنشاء';
$string['creditsuccess'] = 'تمت العملية وشُحنت محفظتك بمبلغ {$a->amount}. كان رصيدك قبلها: {$a->before} وأُضيف المبلغ الصافي {$a->credit}. رصيدك الآن: {$a->after}';
$string['creditwarning'] = 'يرجى التأكد من أن البيانات صحيحة تمامًا حتى يتم الشحن بشكل صحيح.<br>إذا كانت البيانات خاطئة فلا يمكنك إعادة المحاولة فورًا.';

$string['declined'] = 'مرفوض';
$string['deletemessage'] = 'حذف الرسالة';
$string['deleteorder'] = 'حذف الطلب';
$string['deletesender'] = 'حذف المرسل';
$string['deletesenderconfirm'] = 'هل أنت متأكد من أنك تريد حذف هذا المرسل المحفوظ؟';
$string['done'] = 'تم';
$string['dontsave'] = 'لا، لا تحفظه';

$string['editsender'] = 'تعديل المرسل';
$string['enablecredit'] = 'تفعيل الشحن الذاتي';
$string['enablecredit_desc'] = 'عند التفعيل، يمكن للمستخدمين شحن أرصدتهم بأنفسهم حسب البيانات الموجودة في جدول الرسائل.';
$string['error_donewithnovalue'] = 'يرجى اختيار سجل لتحديده كمستخدم قبل شحن محفظة المستخدم';
$string['event_claim_reviewed'] = 'تمت مراجعة طلب التحويل';
$string['event_message_deleted'] = 'تم حذف رسالة التحويل';
$string['event_message_reopened'] = 'تم تحديد رسالة التحويل كغير مستخدمة';
$string['event_message_unexpired'] = 'أُعيدت الصلاحية لرسالة تحويل منتهية';
$string['event_message_used'] = 'تم استخدام رسالة التحويل';
$string['exact_amount'] = 'المبلغ بالضبط';
$string['exact_amount_help'] = 'المبلغ المرسل بالضبط. (مثلًا إذا أرسلت 51، فلا تكتب 50)';
$string['exact_day'] = 'اليوم بالضبط';
$string['exact_day_help'] = 'اختر اليوم الذي تم فيه الإرسال.';
$string['expired'] = 'منتهي الصلاحية';
$string['expiry'] = 'صلاحية التحويلات غير المستخدمة';
$string['expiry_desc'] = 'التحويل الذي لا يُستخدم خلال هذه المدة بعد وصول رسالته ينتهي، ولا يستطيع أحد استخدامه. فقط المستخدم الذي لديه الصلاحية paygw/transfer:unexpire يمكنه إعادة صلاحيته. والطلبات التي تنتظر رسالة تنتهي بعد المدة نفسها. استخدم 0 لعدم انتهاء الصلاحية أبدًا.';

$string['failed'] = 'فشل';
$string['from'] = 'من';

$string['gateway'] = 'بوابة الدفع';
$string['gatewaydescription'] = 'حوّل الرسوم إلى محفظة الهاتف أو إنستاباي، ثم أكمل دفعك بإدخال البيانات الدقيقة لعملية التحويل، أو تواصل مع الإدارة للمساعدة.';
$string['gatewayname'] = 'تحويل';

$string['instapay'] = 'إنستاباي';
$string['instapay_address'] = 'عنوان إنستاباي (بدون @instapay)';
$string['instapay_address_help'] = 'عنوان حسابك في إنستاباي فقط إذا أرسلت إلى إنستاباي الخاص بنا. وإذا أرسلت إلى محفظة فاستخدم خيار المحفظة.';
$string['instapay_description_body'] = 'بعد إرسال الرصيد إلى حساب إنستاباي الخاص بنا<br>{$a}<br>يمكنك إدخال البيانات الدقيقة هنا (المبلغ المرسل بالضبط، وعنوان إنستاباي بدون @instapay)، وستتم معالجة الدفع تلقائيًا';
$string['instapay_description_label'] = 'الدفع بالتحويل إلى إنستاباي';
$string['instapayaddresses_config'] = 'عناوين إنستاباي';
$string['instapayaddresses_config_desc'] = 'أضف قائمة واضحة بأرقام أو عناوين إنستاباي التي يجب على المستخدم إرسال الرسوم إليها. (يمكن أن تتضمن صور رمز QR)';
$string['insufficentamount'] = 'المبلغ غير كافٍ {$a->amount}، والمبلغ المطلوب لهذا العنصر هو {$a->cost}.';
$string['invalidsender'] = 'المرسل غير صحيح، ويجب أن يكون بالحروف الصغيرة والأرقام، ويجوز أن يحتوي على ( . , - , _ )';
$string['itemid'] = 'معرّف العنصر';
$string['keeptext'] = 'الاحتفاظ بنص الرسائل القديمة';
$string['keeptext_desc'] = 'احذف نص الرسائل المستخدمة والمنتهية بعد هذه المدة، وتبقى البيانات الأخرى. استخدم 0 للاحتفاظ به إلى الأبد.';

$string['lastupdate'] = 'آخر تحديث';
$string['limitbetween'] = 'المدة بين محاولتين متتاليتين';
$string['limitbetween_desc'] = 'لا يستطيع المستخدمون محاولة شحن أرصدتهم بأنفسهم أكثر من مرة خلال هذه المدة.';

$string['markdone'] = 'تحديد كدفعة مكتملة';
$string['markmessagedone'] = 'تحديد الرسالة كمستخدمة';
$string['markmessageundone'] = 'تحديد الرسالة كغير مستخدمة';
$string['maxtries'] = 'عدد المحاولات';
$string['maxtries_desc'] = 'عدد التحويلات الخاطئة أو غير المستلمة التي يمكن للمستخدم إدخالها خلال المدة أعلاه، من 1 إلى 99.';
$string['message'] = 'الرسالة';
$string['messageexpired'] = 'هذا التحويل منتهي الصلاحية لأنه لم يُستخدم في الوقت المحدد. تواصل مع الدعم للحصول على مزيد من المعلومات.';
$string['messageid'] = 'معرّف الرسالة';
$string['messageprovider:claimclosed'] = 'تم إغلاق طلب التحويل الخاص بك';
$string['messageprovider:claimreview'] = 'طلب تحويل يحتاج إلى مراجعة';
$string['messageprovider:silent'] = 'لا تصل رسائل تحويل';
$string['messageprovider:unused'] = 'تحويلات غير مستخدمة';
$string['messagereserved'] = 'الرسالة ذات المعرّف {$a} محجوزة لهذا الطلب. إذا رفضت الطلب تبقى الرسالة مستخدمة، ويمكنك تحديدها كغير مستخدمة من تقرير الرسائل.';
$string['messages'] = 'الرسائل';
$string['messages_report'] = 'رسائل التحويل';
$string['messagestate'] = 'نتيجة القراءة';
$string['multiplemsgs'] = 'توجد رسائل متعددة محفوظة بنفس البيانات، ولا يمكن شحن رصيدك دون تحقق يدوي، يرجى التواصل مع الدعم.';
$string['mytransfers'] = 'تحويلاتي';

$string['new'] = 'جديد';
$string['noclaims'] = 'ليس لديك طلبات تحويل.';
$string['nofuture'] = 'عذرًا، لم نبتكر بعد طريقة نستقبل بها رسائل من المستقبل. تأكد من أن هذا اليوم ليس بعد اليوم الحالي.';
$string['nomatchdata'] = 'لا توجد رسائل بهذه البيانات.';
$string['noproof'] = 'لا توجد صورة تحويل.';
$string['nosmss'] = 'لا توجد رسائل في هذه الفترة الزمنية، جرّب اختيار فترة أخرى';
$string['nosecretwarning'] = 'المفتاح السري فارغ، لذلك يستطيع أي شخص يعرف عنوان استقبال الرسائل (webhook) إرسال رسالة تحويل مزيفة والدفع بها. ضع مفتاحًا سريًا طويلًا هنا، وضع المفتاح نفسه في تطبيق إعادة توجيه الرسائل.';
$string['notexpired'] = 'هذه الرسالة غير منتهية الصلاحية.';
$string['notify_claim_completed'] = 'تم قبول تحويلك البالغ {$a->amount}';
$string['notify_claim_completed_body'] = 'استلمنا تحويلك البالغ {$a->amount} من {$a->sender} وأكملنا طلبك.';
$string['notify_claim_expired'] = 'لم يتم استلام تحويلك البالغ {$a->amount}';
$string['notify_claim_expired_body'] = 'لم نستلم رسالة تحويلك البالغ {$a->amount} من {$a->sender} في الوقت المحدد. إذا كنت قد أرسلته فتواصل مع الدعم.';
$string['notify_claim_rejected'] = 'تم رفض تحويلك البالغ {$a->amount}';
$string['notify_claim_rejected_body'] = 'تم رفض تحويلك البالغ {$a->amount} من {$a->sender}. {$a->reason}';
$string['notify_review'] = 'تحويل بقيمة {$a->amount} يحتاج إلى مراجعة';
$string['notify_review_body'] = '{$a->user} طلب تحويلًا بقيمة {$a->amount} من {$a->sender}. {$a->reason}.';
$string['notify_silent'] = 'لا توجد رسائل تحويل (عدد الأيام: {$a->days})';
$string['notify_silent_body'] = 'لم تصل أي رسالة تحويل منذ {$a->time} (عدد الأيام: {$a->days}). تحقق من أن تطبيق إعادة توجيه الرسائل يعمل.';
$string['notify_unused'] = 'التحويلات غير المستخدمة: {$a->count}';
$string['notify_unused_body'] = '{$a->count} تحويلات بإجمالي {$a->total} غير مستخدمة:

{$a->list}';
$string['notify_unused_expired'] = '(منتهي الصلاحية)';
$string['notify_unused_line'] = '{$a->date} | {$a->amount} | {$a->sender}';
$string['notify_unused_more'] = 'و{$a} أخرى.';
$string['notify_unused_owner'] = '- غالبًا {$a}';
$string['notransfers'] = 'ليس لديك تحويلات مكتملة.';
$string['notused'] = 'غير مستخدم';
$string['onlyreview'] = 'قيد المراجعة';

$string['orderalreadypaid'] = 'هذا الطلب مدفوع بالفعل. لم يتم استخدام تحويلك.';
$string['orderentity'] = 'الطلب';
$string['orderid'] = 'معرّف الطلب';
$string['ordernotavailable'] = 'لا يمكن تحميل الطلب، فربما تم حذف عنصره.';
$string['orders'] = 'الطلبات';
$string['orders_report'] = 'تقرير طلبات بوابة التحويل';
$string['otheraccount'] = 'أُرسل هذا التحويل إلى حساب آخر، لذلك لا يمكنه دفع ثمن هذا العنصر. تواصل مع الدعم للحصول على مزيد من المعلومات.';

$string['othersites'] = 'المواقع الأخرى';
$string['othersites_desc'] = 'كل المواقع الأخرى التي تستقبل نفس الرسائل، كل واحد في سطر: الرابط، ثم مسافة، ثم رمز خدمة الويب (token). التحويل المستخدم في موقع واحد يُعلَّم كمستخدم في كل المواقع.<br>مثال: https://example.com 0123456789abcdef0123456789abcdef<br>يجب أن يكون لكل موقع نفس إصدار الإضافة، وأن تكون المواقع الأخرى في قائمته الخاصة. في كل موقع فعّل خدمات الويب وبروتوكول REST، ثم أنشئ رمزًا للخدمة "paygw_transfer_other_sites" لمستخدم لديه الصلاحيتان paygw/transfer:markdone و webservice/rest:use.';
$string['othersites_invalid'] = 'يجب أن يكون كل سطر رابطًا ثم رمزًا، مفصولين بمسافة. تحقق من السطر: {$a}';
$string['pattern_amount'] = 'المبلغ';
$string['pattern_amount_desc'] = 'يجب أن يكون المبلغ في المجموعة الأولى. مثال: <code>You got (\\d[\\d,.]*) EGP</code>';
$string['pattern_balance'] = 'الرصيد المراد حذفه';
$string['pattern_balance_desc'] = 'يُحذف النص المطابق بالكامل من الرسالة قبل حفظها. مثال: <code>Your credit is [\\d,.]+</code>';
$string['pattern_ignore'] = 'رسائل ليست تحويلات';
$string['pattern_ignore_desc'] = 'الرسالة التي تطابقه تُحفظ لكن لا يستطيع أحد استخدامها. مثال: <code>special offer</code>';
$string['pattern_instapay'] = 'مرسل إنستاباي';
$string['pattern_instapay_desc'] = 'يجب أن يكون عنوان المرسل في المجموعة الأولى. مثال: <code>by ([\\w.-]+)@</code>';
$string['pattern_invalid'] = 'تعبير غير صالح، أو أنه يطابق أي نص. تحقق من السطر: {$a}';
$string['pattern_invalidgroup'] = 'تعبير غير صالح، أو أنه يطابق أي نص، أو ليس فيه مجموعة ( ) للقيمة. تحقق من السطر: {$a}';
$string['pattern_reference'] = 'رقم العملية';
$string['pattern_reference_desc'] = 'يجب أن يكون الرقم في المجموعة الأولى. مثال: <code>Operation (\\d{6,})</code>';
$string['pattern_wallet'] = 'مرسل المحفظة';
$string['pattern_wallet_desc'] = 'يجب أن يكون رقم هاتف المرسل في المجموعة الأولى. مثال: <code>sender (01\\d{9})</code>';
$string['patterns'] = 'صيغ الرسائل';
$string['patterns_desc'] = 'تعرف الإضافة الرسائل المعتادة للمحافظ وإنستاباي. إذا تغيّرت صيغة الرسائل، فأضف هنا تعبيرًا منتظمًا (regular expression) للصيغة الجديدة، واحدًا في كل سطر. تُجرَّب هذه الصيغ قبل الصيغ المدمجة، والصيغ المدمجة تبقى دائمًا. السطر هو تعبير كامل مثل <code>/from (\\d+)/i</code> أو محتواه فقط. بعد الحفظ، <a href="{$a}">اختبر رسالة</a>.';
$string['paybytransfer_title'] = 'الدفع بالتحويل إلى محفظة الهاتف أو إنستاباي';
$string['payment_successful'] = 'تم الدفع بنجاح';
$string['paymentarea'] = 'منطقة الدفع';
$string['paymentid'] = 'معرّف الدفع';
$string['pending'] = 'قيد الانتظار';
$string['pluginname'] = 'تحويل إلى محفظة الهاتف أو إنستاباي';
$string['privacy:metadata:core_files'] = 'صور التحويلات التي يرفعها المستخدمون.';
$string['privacy:metadata:othersites'] = 'تُبلَّغ التحويلات المستخدمة إلى المواقع الأخرى التي تستقبل نفس الرسائل.';
$string['privacy:metadata:othersites:amount'] = 'مبلغ التحويل.';
$string['privacy:metadata:othersites:sender'] = 'مرسل التحويل.';
$string['privacy:metadata:othersites:subject'] = 'من استخدمه وأين، وقد يحتوي على اسم مستخدم.';
$string['privacy:metadata:othersites:timecreated'] = 'وقت التحويل.';
$string['privacy:metadata:paygw_transfer_claims'] = 'التحويلات التي أخبر عنها المستخدمون.';
$string['privacy:metadata:paygw_transfer_claims:amount'] = 'مبلغ التحويل.';
$string['privacy:metadata:paygw_transfer_claims:day'] = 'يوم التحويل.';
$string['privacy:metadata:paygw_transfer_claims:reason'] = 'سبب الحاجة إلى مراجعته أو رفضه.';
$string['privacy:metadata:paygw_transfer_claims:reviewerid'] = 'المستخدم الذي راجع الطلب.';
$string['privacy:metadata:paygw_transfer_claims:sender'] = 'رقم هاتف المرسل أو عنوان إنستاباي الخاص به.';
$string['privacy:metadata:paygw_transfer_claims:status'] = 'حالة الطلب.';
$string['privacy:metadata:paygw_transfer_claims:timecreated'] = 'وقت تقديم الطلب.';
$string['privacy:metadata:paygw_transfer_claims:timemodified'] = 'وقت تعديل الطلب.';
$string['privacy:metadata:paygw_transfer_claims:userid'] = 'المستخدم الذي قدّم الطلب.';
$string['privacy:metadata:paygw_transfer_messages'] = 'رسائل التحويلات المستلمة.';
$string['privacy:metadata:paygw_transfer_messages:amount'] = 'مبلغ التحويل.';
$string['privacy:metadata:paygw_transfer_messages:chargerid'] = 'المستخدم الذي حدّدها كمستخدمة.';
$string['privacy:metadata:paygw_transfer_messages:message'] = 'نص الرسالة.';
$string['privacy:metadata:paygw_transfer_messages:receiverid'] = 'المستخدم الذي استخدم التحويل.';
$string['privacy:metadata:paygw_transfer_messages:reference'] = 'رقم العملية.';
$string['privacy:metadata:paygw_transfer_messages:sender'] = 'رقم هاتف المرسل أو عنوان إنستاباي الخاص به.';
$string['privacy:metadata:paygw_transfer_messages:subject'] = 'من يستخدم الرسالة وأين.';
$string['privacy:metadata:paygw_transfer_messages:timecreated'] = 'وقت استلام الرسالة.';
$string['privacy:metadata:paygw_transfer_messages:timemodified'] = 'وقت تعديل الرسالة.';
$string['privacy:metadata:paygw_transfer_messages:timesent'] = 'وقت إرسال الرسالة.';
$string['privacy:metadata:paygw_transfer_orders'] = 'الطلبات المدفوعة بالتحويل.';
$string['privacy:metadata:paygw_transfer_orders:component'] = 'مكوّن العنصر.';
$string['privacy:metadata:paygw_transfer_orders:itemid'] = 'العنصر.';
$string['privacy:metadata:paygw_transfer_orders:paymentid'] = 'الدفعة.';
$string['privacy:metadata:paygw_transfer_orders:status'] = 'حالة الطلب.';
$string['privacy:metadata:paygw_transfer_orders:timecreated'] = 'وقت إنشاء الطلب.';
$string['privacy:metadata:paygw_transfer_orders:timemodified'] = 'وقت تعديل الطلب.';
$string['privacy:metadata:paygw_transfer_orders:userid'] = 'مستخدم الطلب.';
$string['privacy:metadata:paygw_transfer_saved'] = 'المرسلون المحفوظون للمستخدمين.';
$string['privacy:metadata:paygw_transfer_saved:sender'] = 'رقم الهاتف أو عنوان إنستاباي.';
$string['privacy:metadata:paygw_transfer_saved:timecreated'] = 'وقت حفظه.';
$string['privacy:metadata:paygw_transfer_saved:timemodified'] = 'وقت تعديله.';
$string['privacy:metadata:paygw_transfer_saved:userid'] = 'مالك المرسل.';
$string['privacy:metadata:paygw_transfer_tries'] = 'محاولات المستخدمين لإدخال تحويل.';
$string['privacy:metadata:paygw_transfer_tries:timecreated'] = 'وقت المحاولة.';
$string['privacy:metadata:paygw_transfer_tries:userid'] = 'المستخدم.';
$string['processmessage'] = 'البحث عن طلب تحويل جديد';
$string['proof'] = 'صورة التحويل';
$string['proofattached'] = 'تمت إضافة صورة التحويل';
$string['proofinstructions'] = 'ارفع صورة واضحة واحدة للتحويل (JPG أو PNG أو WebP، بحد أقصى 5 ميغابايت).';
$string['proofinvalid'] = 'هذا الملف ليس صورة JPG أو PNG أو WebP صالحة.';
$string['proofrequired'] = 'أضف صورة واحدة.';
$string['proofsaved'] = 'تم حفظ صورة التحويل.';

$string['receiveat'] = 'تاريخ الاستلام';
$string['receiver'] = 'المستلم';
$string['redirecting'] = 'جارٍ الانتقال إلى <a href="{$a}">{$a}</a>';
$string['refuseclaim'] = 'رفض';
$string['refusereason'] = 'سبب الرفض (يراه المستخدم)';
$string['refusereasonrequired'] = 'اكتب سبب الرفض.';
$string['refusereasontoolong'] = 'استخدم 255 حرفًا أو أقل.';
$string['replaceproof'] = 'استبدال صورة التحويل';
$string['reportunused'] = 'الإبلاغ عن التحويلات غير المستخدمة';
$string['rereadbutton'] = 'إعادة قراءة الرسائل التي تعذّرت قراءتها';
$string['rereadresult'] = 'تمت الآن قراءة {$a->read} من {$a->total} رسالة.';
$string['reviewclaim'] = 'مراجعة طلب التحويل';
$string['reviewer'] = 'تمت المراجعة بواسطة';
$string['round_amount'] = 'تقريب المبلغ';

$string['saved_senders'] = 'المرسلون المحفوظون لبوابة التحويل';
$string['savesender'] = 'حفظ معرّف المرسل';
$string['savingpayment'] = 'تأكيد حفظ طريقة الدفع';
$string['secretkey'] = 'المفتاح السري';
$string['secretkey_desc'] = 'مفتاح سري فريد يجب أن يطابق المفتاح الموجود في الرسالة، لضمان أمان عنوان استقبال الرسائل (webhook) عند الحاجة.';
$string['selectmessage'] = 'اختر الرسالة';
$string['sender'] = 'المرسل';
$string['sender_invalid'] = 'بيانات المرسل غير صحيحة، ويجب أن يبدأ رقم الهاتف في حالة تحويل المحفظة بـ 01 ويتكون من 11 رقمًا في المجمل.';
$string['sender_required'] = 'المرسل مطلوب، ورقم الهاتف في حالة تحويل المحفظة';
$string['sendernumber'] = 'رقم المرسل';
$string['sendernumber_help'] = 'اكتب رقم الهاتف الذي أُرسل منه المبلغ.';
$string['silentperiod'] = 'تنبيه إذا لم تصل رسائل';
$string['silentperiod_desc'] = 'أبلغ فريق العمل إذا لم تصل أي رسالة خلال هذه المدة، فقد يكون تطبيق إعادة توجيه الرسائل متوقفًا. استخدم 0 لتعطيل هذا التنبيه.';
$string['state_other'] = 'ليس تحويلًا';
$string['state_read'] = 'مقروءة';
$string['state_unread'] = 'تعذّرت قراءتها';
$string['status'] = 'الحالة';
$string['subject'] = 'الحالة';
$string['submit_filter'] = 'تصفية';
$string['success'] = 'نجاح';

$string['syncfailed'] = 'تعذّر تعليم التحويل كمستخدم في {$a->site}: {$a->reason}';
$string['syncfailedcount'] = 'لم يُعلَّم {$a} من التحويلات بعد كمستخدمة في المواقع الأخرى. تُعاد المحاولة تلقائيًا. تحقق من عنوان الموقع والرمز والمهام المخصصة (ad hoc) إذا استمرت المشكلة.';
$string['syncmessage'] = 'تعليم التحويل كمستخدم في المواقع الأخرى';
$string['syncusedtwice'] = '[مستخدم أيضًا في {$a}]';
$string['testcleanmessage'] = 'النص بعد حذف الرصيد';
$string['testmessage'] = 'نص الرسالة';
$string['testpatterns'] = 'اختبار صيغ الرسائل';
$string['testpatterns_desc'] = 'الصق رسالة واحدة لترى ما تقرؤه منها الصيغ المحفوظة. لا يتم حفظ أي شيء.';
$string['testrun'] = 'اختبار';
$string['timecreated'] = 'وقت الإنشاء';
$string['timemodified'] = 'وقت التعديل';
$string['to'] = 'إلى';
$string['toomanymessagestoshow'] = 'عدد الرسائل كبير جدًا للعرض';
$string['topup_desc'] = 'شحن الرصيد ذاتيًا من قبل المستخدم.';
$string['topupbytransfer'] = 'شحن رصيد محفظة الموقع بالتحويل';
$string['topupdisabled'] = 'شحن المحفظة بالتحويل غير مفعّل.';
$string['transfer:delete'] = 'حذف رسائل التحويل';
$string['transfer:markdone'] = 'تحديد رسائل التحويل كمستخدمة ومراجعة الطلبات';
$string['transfer:unexpire'] = 'إعادة صلاحية التحويلات المنتهية';
$string['transfer:viewreport'] = 'عرض تقرير الطلبات';
$string['transfer:viewsms'] = 'عرض جدول الرسائل';
$string['transferday'] = 'يوم التحويل';

$string['undoneonly'] = 'عرض غير المستخدمة فقط';
$string['unexpire'] = 'إعادة الصلاحية';
$string['unexpireconfirm'] = 'هل تريد إعادة صلاحية التحويل المنتهي البالغ {$a->amount} من {$a->sender}؟';
$string['unexpired'] = 'أُعيدت صلاحية التحويل.';
$string['unknownaccount'] = 'حساب غير معروف';
$string['used'] = 'مستخدم';
$string['usedbefore'] = 'سبق استخدام هذه العملية، تواصل مع الدعم للحصول على مزيد من المعلومات.';

$string['vc_transactions'] = 'عمليات فودافون كاش';

$string['wallet'] = 'محفظة الهاتف';
$string['wallet_description_body'] = 'بعد إرسال الرصيد إلى الرقم <br>{$a}<br>من أي محفظة، يمكنك إدخال البيانات الدقيقة هنا (المبلغ المرسل بالضبط، ورقم الهاتف الذي أرسلت منه هذا المبلغ)، وستتم معالجة الدفع تلقائيًا';
$string['wallet_description_label'] = 'الدفع بالتحويل إلى محفظة الهاتف';
$string['walletnumbers_config'] = 'أرقام المحافظ';
$string['walletnumbers_config_desc'] = 'أضف قائمة واضحة بأرقام المحافظ التي يمكن للمستخدم التحويل إليها';
$string['wallettopup'] = 'شحن المحفظة';
$string['yourclaims'] = 'طلبات التحويل الخاصة بك';

<?php

/**
 * Example: send one SMS, one MMS and one email to an existing contact, without creating a campaign
 *
 * @license MIT
 * @copyright 2025 CloudContactAI LLC
 */

require_once __DIR__ . '/../vendor/autoload.php';

use CloudContactAI\CCAI\CCAI;

$ccai = new CCAI([
    'clientId' => getenv('CCAI_CLIENT_ID') ?: 'YOUR_CLIENT_ID',
    'apiKey' => getenv('CCAI_API_KEY') ?: 'YOUR_API_KEY'
]);

// The id of an existing contact, as the contact endpoints return it
$contactId = getenv('CCAI_TEST_CONTACT_ID') ?: 'CONTACT-ID';

try {
    // The message goes out from the number the contact already texts with.
    // The SMS is queued: its status is PENDING until it is sent.
    $sms = $ccai->sms->sendToContact($contactId, 'Hi ${firstName}, your table is ready!');
    echo "SMS {$sms->id}: {$sms->status}\n";

    // With the file key of an uploaded image (see $ccai->mms->getSignedUploadUrl) it is sent as an MMS
    $mms = $ccai->sms->sendToContact($contactId, 'Here is the menu', 'YOUR-CLIENT-ID/campaign/menu.jpg');
    echo "MMS {$mms->id}: {$mms->status}\n";

    // The senders the client can use; the default one comes first
    $senders = $ccai->email->getSenders();
    print_r($senders);

    // Without a sender the client's default sender is used; the name and the reply-to are the sender's own
    // unless given here, for this email only
    $email = $ccai->email->sendToContact(
        $contactId,
        'Your appointment on Friday',
        '<p>Hi ${firstName}, we look forward to seeing you on Friday.</p>',
        $senders[0]['senderEmail'] ?? null,
        'Your Company Support',
        'help@yourcompany.com'
    );
    echo "Email {$email['messageId']} to {$email['email']}: {$email['status']}\n";
} catch (\RuntimeException $e) {
    // 404 unknown contact; 400 no phone or email, do-not-text, unsubscribed, bounced, spam, no provider,
    // unknown sender; 403 or 400 untrusted account; 426 plan limit; 423 account locked from sending today
    echo 'Error: ' . $e->getMessage() . "\n";
}

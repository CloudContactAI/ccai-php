<?php

/**
 * Email.php - A PHP module for sending email campaigns via CloudContactAI
 *
 * @license MIT
 * @copyright 2025 CloudContactAI LLC
 */

declare(strict_types=1);

namespace CloudContactAI\CCAI\Email;

use CloudContactAI\CCAI\CCAI;

/**
 * Email service for sending campaigns through the CloudContactAI platform
 */
class Email
{
    private CCAI $ccai;

    public function __construct(CCAI $ccai)
    {
        $this->ccai = $ccai;
    }

    /**
     * Send an email campaign to multiple recipients
     *
     * @param EmailAccount[] $accounts List of recipient accounts
     * @param string $subject Email subject
     * @param string $htmlContent HTML body of the email
     * @param string $senderEmail Sender email address
     * @param string $replyEmail Reply-to email address
     * @param string $senderName Sender display name
     * @param string|null $title Campaign title (defaults to subject)
     * @return array API response
     */
    public function send(
        array $accounts,
        string $subject,
        string $htmlContent,
        string $senderEmail,
        string $replyEmail,
        string $senderName,
        ?string $title = null
    ): array {
        $payload = [
            'accounts'     => array_map(fn(EmailAccount $a) => $a->toArray(), $accounts),
            'subject'      => $subject,
            'title'        => $title ?? $subject,
            'message'      => $htmlContent,
            'senderEmail'  => $senderEmail,
            'replyEmail'   => $replyEmail,
            'senderName'   => $senderName,
            'campaignType' => 'EMAIL',
            'addToList'    => 'noList',
            'contactInput' => 'accounts',
            'fromType'     => 'single',
            'senders'      => [],
        ];

        return $this->ccai->emailRequest('POST', '/campaigns', $payload);
    }

    /**
     * Send an email campaign with a full campaign configuration array
     *
     * @param array $campaign Campaign configuration
     * @return array API response
     */
    public function sendCampaign(array $campaign): array
    {
        $payload = [
            'accounts'     => $campaign['accounts']     ?? [],
            'subject'      => $campaign['subject']      ?? '',
            'title'        => $campaign['title']        ?? ($campaign['subject'] ?? ''),
            'message'      => $campaign['message']      ?? '',
            'senderEmail'  => $campaign['senderEmail']  ?? '',
            'replyEmail'   => $campaign['replyEmail']   ?? '',
            'senderName'   => $campaign['senderName']   ?? '',
            'campaignType' => $campaign['campaignType'] ?? 'EMAIL',
            'addToList'    => $campaign['addToList']    ?? 'noList',
            'contactInput' => $campaign['contactInput'] ?? 'accounts',
            'fromType'     => $campaign['fromType']     ?? 'single',
            'senders'      => $campaign['senders']      ?? [],
        ];

        return $this->ccai->emailRequest('POST', '/campaigns', $payload);
    }

    /**
     * Send one email to one existing contact, without creating a campaign
     *
     * The subject and the message can include personalization tags such as ${firstName}. The message is HTML and
     * can't include an unsubscribe link. The sender, when given, must be one of the client's senders (see
     * getSenders()); without it the client's default sender is used. The sender name and the reply-to are the
     * sender's own unless given, for this email only.
     *
     * @param string      $contactId   The id of an existing contact
     * @param string      $subject     Email subject
     * @param string      $htmlContent HTML body of the email
     * @param string|null $senderEmail Optional sender email address
     * @param string|null $senderName  Optional sender display name
     * @param string|null $replyEmail  Optional reply-to email address
     *
     * @return array The email that was saved, queued as PENDING: messageId, campaignId, contactId, email, subject,
     *               senderEmail, senderName, replyEmail and status
     *
     * @throws \InvalidArgumentException If the contact id, the subject or the message is empty
     * @throws \RuntimeException With "API Error: <status> - <body>" when the API refuses the request: 404 (unknown
     *                           contact), 400 (no email address, unsubscribed, bounced, marked as spam, no email
     *                           provider, unknown sender, unsubscribe link), 403 (untrusted account) or 423
     *                           (account locked from sending today)
     */
    public function sendToContact(
        string $contactId,
        string $subject,
        string $htmlContent,
        ?string $senderEmail = null,
        ?string $senderName = null,
        ?string $replyEmail = null
    ): array {
        if ($contactId === '') {
            throw new \InvalidArgumentException('Contact ID is required');
        }

        if ($subject === '') {
            throw new \InvalidArgumentException('Subject is required');
        }

        if ($htmlContent === '') {
            throw new \InvalidArgumentException('Message content is required');
        }

        $payload = ['subject' => $subject, 'message' => $htmlContent];
        if ($senderEmail !== null && $senderEmail !== '') {
            $payload['senderEmail'] = $senderEmail;
        }
        if ($senderName !== null && $senderName !== '') {
            $payload['senderName'] = $senderName;
        }
        if ($replyEmail !== null && $replyEmail !== '') {
            $payload['replyEmail'] = $replyEmail;
        }

        return $this->ccai->emailRequest('POST', '/contacts/' . rawurlencode($contactId) . '/send', $payload);
    }

    /**
     * The senders the client can send single emails from, the default one first
     *
     * @return array[] Each sender: senderEmail, senderName, replyEmail and default; empty when the client has no
     *                 email provider
     */
    public function getSenders(): array
    {
        return $this->ccai->emailRequest('GET', '/contacts/senders');
    }

    /**
     * Send an email to a single recipient
     *
     * @param string $firstName Recipient first name
     * @param string $lastName Recipient last name
     * @param string $email Recipient email address
     * @param string $subject Email subject
     * @param string $htmlContent HTML body of the email
     * @param string $senderEmail Sender email address
     * @param string $replyEmail Reply-to email address
     * @param string $senderName Sender display name
     * @param string|null $title Campaign title (defaults to subject)
     * @return array API response
     */
    public function sendSingle(
        string $firstName,
        string $lastName,
        string $email,
        string $subject,
        string $htmlContent,
        ?string $textContent = null,
        string $senderEmail = 'noreply@cloudcontactai.com',
        string $replyEmail = 'noreply@cloudcontactai.com',
        string $senderName = 'CloudContactAI',
        ?string $title = null
    ): array {
        $payload = [
            'accounts'     => [['firstName' => $firstName, 'lastName' => $lastName, 'email' => $email, 'phone' => '']],
            'subject'      => $subject,
            'title'        => $title ?? $subject,
            'message'      => $htmlContent,
            'senderEmail'  => $senderEmail,
            'replyEmail'   => $replyEmail,
            'senderName'   => $senderName,
            'campaignType' => 'EMAIL',
            'addToList'    => 'noList',
            'contactInput' => 'accounts',
            'fromType'     => 'single',
            'senders'      => [],
        ];

        if ($textContent !== null && $textContent !== '') {
            $payload['textContent'] = $textContent;
        }

        return $this->ccai->emailRequest('POST', '/campaigns', $payload);
    }

}

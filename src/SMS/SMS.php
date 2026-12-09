<?php

/**
 * SMS.php - SMS service for the CCAI API
 * Handles sending SMS messages through the Cloud Contact AI platform.
 *
 * @license MIT
 * @copyright 2025 CloudContactAI LLC
 */

declare(strict_types=1);

namespace CloudContactAI\CCAI\SMS;

use CloudContactAI\CCAI\CCAI;
use InvalidArgumentException;

/**
 * SMS service for sending messages through the CCAI API
 */
class SMS
{
    /**
     * @var CCAI The parent CCAI instance
     */
    private CCAI $ccai;

    /**
     * Create a new SMS service instance
     *
     * @param CCAI $ccai The parent CCAI instance
     */
    public function __construct(CCAI $ccai)
    {
        $this->ccai = $ccai;
    }

    /**
     * Send an SMS message to one or more recipients
     *
     * @param array $accounts Array of Account objects or arrays
     * @param string $message Message content (can include ${firstName} and ${lastName} variables)
     * @param string $title Campaign title
     * @param string|null $senderPhone Optional sender phone number override
     * @param SMSOptions|null $options Optional settings for the SMS send operation
     * 
     * @return SMSResponse API response
     * 
     * @throws InvalidArgumentException If required parameters are missing or invalid
     */
    public function send(array $accounts, string $message, string $title, ?string $senderPhone = null, ?SMSOptions $options = null, ?int $templateId = null): SMSResponse
    {
        // Validate inputs
        if (empty($accounts)) {
            throw new InvalidArgumentException('At least one account is required');
        }

        if (empty($message) && $templateId === null) {
            throw new InvalidArgumentException('Message is required');
        }

        if (empty($title)) {
            throw new InvalidArgumentException('Campaign title is required');
        }

        // Create options if not provided
        $options = $options ?? new SMSOptions();

        // Normalize accounts
        $normalizedAccounts = [];
        foreach ($accounts as $index => $account) {
            if ($account instanceof Account) {
                $normalizedAccounts[] = $account;
            } elseif (is_array($account)) {
                try {
                    $normalizedAccounts[] = Account::fromArray($account);
                } catch (InvalidArgumentException $e) {
                    throw new InvalidArgumentException(
                        sprintf('Invalid account at index %d: %s', $index, $e->getMessage())
                    );
                }
            } else {
                throw new InvalidArgumentException(
                    sprintf('Invalid account at index %d: must be an Account object or array', $index)
                );
            }
        }

        // Notify progress if callback provided
        $options->notifyProgress('Preparing to send SMS');

        // Prepare the endpoint and data
        $endpoint = '/clients/' . $this->ccai->getClientId() . '/campaigns/direct';

        // Convert Account objects to arrays for API compatibility
        $accountsData = array_map(
            fn(Account $account) => $account->toArray(),
            $normalizedAccounts
        );

        $campaignData = [
            'accounts' => $accountsData,
            'message' => $message,
            'title' => $title
        ];
        if ($senderPhone !== null) {
            $campaignData['senderPhone'] = $senderPhone;
        }
        if ($templateId !== null) {
            $campaignData['templateId'] = $templateId;
        }

        try {
            // Notify progress if callback provided
            $options->notifyProgress('Sending SMS');

            // Make the API request
            $responseData = $this->ccai->request(
                'POST',
                $endpoint,
                $campaignData,
                $options->timeout ?? 30
            );

            // Notify progress if callback provided
            $options->notifyProgress('SMS sent successfully');

            // Convert response to SMSResponse object
            return new SMSResponse($responseData);
        } catch (\Exception $e) {
            // Notify progress if callback provided
            $options->notifyProgress('SMS sending failed');

            throw $e;
        }
    }

    /**
     * Send a single SMS message to one recipient
     *
     * @param string $firstName Recipient's first name
     * @param string $lastName Recipient's last name
     * @param string $phone Recipient's phone number (E.164 format)
     * @param string $message Message content (can include ${firstName} and ${lastName} variables)
     * @param string $title Campaign title
     * @param string|null $customData Optional custom data forwarded to webhook (sent as messageData)
     * @param string|null $senderPhone Optional sender phone number override
     * @param SMSOptions|null $options Optional settings for the SMS send operation
     * 
     * @return SMSResponse API response
     */
    public function sendSingle(
        string $firstName,
        string $lastName,
        string $phone,
        string $message,
        string $title,
        ?string $customData = null,
        ?string $senderPhone = null,
        ?SMSOptions $options = null
    ): SMSResponse {
        $account = new Account($firstName, $lastName, $phone, null, $customData);

        return $this->send([$account], $message, $title, $senderPhone, $options);
    }

    /**
     * Send one SMS (or MMS, with a picture file key) to one existing contact, without creating a campaign.
     *
     * The message goes out from the number the contact already texts with, so the conversation continues
     * there. The contact id is the one the contact endpoints return (a contact's userClientId also works).
     *
     * @param string      $contactId      The id of an existing contact
     * @param string      $message        Message content (can include ${firstName} and ${lastName} variables)
     * @param string|null $pictureFileKey Optional file key of an uploaded image, to send an MMS
     *
     * @return SMSResponse The message that was sent, queued as PENDING (not delivered yet)
     *
     * @throws InvalidArgumentException If the contact id or the message is empty
     * @throws \RuntimeException With "API Error: <status> - <body>" when the API refuses the request: 404 (unknown
     *                           contact), 400 (no phone number, do-not-text, untrusted account) or 426 (plan limit)
     */
    public function sendToContact(string $contactId, string $message, ?string $pictureFileKey = null): SMSResponse
    {
        if ($contactId === '') {
            throw new InvalidArgumentException('Contact ID is required');
        }

        if ($message === '') {
            throw new InvalidArgumentException('Message is required');
        }

        $payload = ['message' => $message];
        if ($pictureFileKey !== null && $pictureFileKey !== '') {
            $payload['pictureFileKey'] = $pictureFileKey;
        }

        $responseData = $this->ccai->request(
            'POST',
            '/v2/messages/contact/' . rawurlencode($contactId) . '/send',
            $payload
        );

        return new SMSResponse($responseData);
    }

    /**
     * Send SMS using a pre-approved template (for template-controlled accounts).
     *
     * @param array       $accounts     Array of Account objects or arrays
     * @param int         $templateId   ID of the approved template
     * @param string      $title        Campaign title
     * @param string|null $senderPhone  Optional sender phone number
     * @param SMSOptions|null $options  Optional settings
     *
     * @return SMSResponse API response
     */
    public function sendWithTemplate(array $accounts, int $templateId, string $title, ?string $senderPhone = null, ?SMSOptions $options = null): SMSResponse
    {
        return $this->send($accounts, '', $title, $senderPhone, $options, $templateId);
    }

    /**
     * Send SMS to a single recipient using a pre-approved template.
     */
    public function sendSingleWithTemplate(string $firstName, string $lastName, string $phone, int $templateId, string $title, ?string $senderPhone = null, ?SMSOptions $options = null): SMSResponse
    {
        $account = new Account($firstName, $lastName, $phone);
        return $this->sendWithTemplate([$account], $templateId, $title, $senderPhone, $options);
    }

}

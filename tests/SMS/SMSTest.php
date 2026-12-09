<?php

/**
 * Tests for the SMS service
 *
 * @license MIT
 * @copyright 2025 CloudContactAI LLC
 */

declare(strict_types=1);

namespace CloudContactAI\CCAI\Tests\SMS;

use CloudContactAI\CCAI\CCAI;
use CloudContactAI\CCAI\SMS\Account;
use CloudContactAI\CCAI\SMS\SMS;
use CloudContactAI\CCAI\SMS\SMSOptions;
use InvalidArgumentException;
use Mockery;
use PHPUnit\Framework\TestCase;

class SMSTest extends TestCase
{
    /**
     * @var CCAI Mock CCAI client
     */
    private $ccai;

    /**
     * Set up test fixtures
     */
    protected function setUp(): void
    {
        $this->ccai = Mockery::mock(CCAI::class);
        $this->ccai->shouldReceive('getClientId')->andReturn('test-client-id');
        $this->ccai->sms = new SMS($this->ccai);
    }

    /**
     * Clean up after tests
     */
    protected function tearDown(): void
    {
        Mockery::close();
    }

    /**
     * Test sending SMS to multiple recipients
     */
    public function testSend(): void
    {
        // Sample account
        $account = new Account(
            'John',
            'Doe',
            '+15551234567'
        );

        // Sample message and title
        $message = 'Hello ${firstName}, this is a test message!';
        $title = 'Test Campaign';

        // Mock response
        $this->ccai->shouldReceive('request')
            ->once()
            ->with(
                'POST',
                '/clients/test-client-id/campaigns/direct',
                [
                    'accounts' => [
                        [
                            'firstName' => 'John',
                            'lastName' => 'Doe',
                            'phone' => '+15551234567'
                        ]
                    ],
                    'message' => $message,
                    'title' => $title
                ],
                30
            )
            ->andReturn([
                'id' => 'msg-123',
                'status' => 'sent',
                'campaignId' => 'camp-456',
                'messagesSent' => 1,
                'timestamp' => '2025-06-06T12:00:00Z'
            ]);

        // Send SMS
        $response = $this->ccai->sms->send(
            accounts: [$account],
            message: $message,
            title: $title
        );

        // Verify response
        $this->assertEquals('msg-123', $response->id);
        $this->assertEquals('sent', $response->status);
        $this->assertEquals('camp-456', $response->campaignId);
        $this->assertEquals(1, $response->messagesSent);
        $this->assertEquals('2025-06-06T12:00:00Z', $response->timestamp);
    }

    /**
     * Test sending SMS with array accounts
     */
    public function testSendWithArrayAccounts(): void
    {
        // Sample message and title
        $message = 'Hello ${firstName}, this is a test message!';
        $title = 'Test Campaign';

        // Mock response
        $this->ccai->shouldReceive('request')
            ->once()
            ->andReturn([
                'id' => 'msg-123',
                'status' => 'sent'
            ]);

        // Send SMS with array accounts
        $response = $this->ccai->sms->send(
            accounts: [
                [
                    'firstName' => 'John',
                    'lastName' => 'Doe',
                    'phone' => '+15551234567'
                ]
            ],
            message: $message,
            title: $title
        );

        // Verify response
        $this->assertEquals('msg-123', $response->id);
        $this->assertEquals('sent', $response->status);
    }

    /**
     * Test sending SMS to a single recipient
     */
    public function testSendSingle(): void
    {
        // Sample message and title
        $message = 'Hi ${firstName}, thanks for your interest!';
        $title = 'Single Message Test';

        // Mock response
        $this->ccai->shouldReceive('request')
            ->once()
            ->with(
                'POST',
                '/clients/test-client-id/campaigns/direct',
                [
                    'accounts' => [
                        [
                            'firstName' => 'Jane',
                            'lastName' => 'Smith',
                            'phone' => '+15559876543'
                        ]
                    ],
                    'message' => $message,
                    'title' => $title
                ],
                30
            )
            ->andReturn([
                'id' => 'msg-123',
                'status' => 'sent'
            ]);

        // Send SMS to a single recipient
        $response = $this->ccai->sms->sendSingle(
            firstName: 'Jane',
            lastName: 'Smith',
            phone: '+15559876543',
            message: $message,
            title: $title
        );

        // Verify response
        $this->assertEquals('msg-123', $response->id);
        $this->assertEquals('sent', $response->status);
    }

    /**
     * Test sending SMS with options
     */
    public function testSendWithOptions(): void
    {
        // Sample account
        $account = new Account(
            'John',
            'Doe',
            '+15551234567'
        );

        // Sample message and title
        $message = 'Hello ${firstName}, this is a test message!';
        $title = 'Test Campaign';

        // Create progress tracking callback
        $progressUpdates = [];
        $progressCallback = function (string $status) use (&$progressUpdates) {
            $progressUpdates[] = $status;
        };

        // Create options
        $options = new SMSOptions(
            timeout: 60,
            retries: 3,
            onProgress: $progressCallback
        );

        // Mock response
        $this->ccai->shouldReceive('request')
            ->once()
            ->with(
                'POST',
                '/clients/test-client-id/campaigns/direct',
                [
                    'accounts' => [
                        [
                            'firstName' => 'John',
                            'lastName' => 'Doe',
                            'phone' => '+15551234567'
                        ]
                    ],
                    'message' => $message,
                    'title' => $title
                ],
                60
            )
            ->andReturn([
                'id' => 'msg-123',
                'status' => 'sent'
            ]);

        // Send SMS with options
        $response = $this->ccai->sms->send(
            accounts: [$account],
            message: $message,
            title: $title,
            options: $options
        );

        // Verify response
        $this->assertEquals('msg-123', $response->id);
        $this->assertEquals('sent', $response->status);

        // Verify progress updates
        $this->assertEquals([
            'Preparing to send SMS',
            'Sending SMS',
            'SMS sent successfully'
        ], $progressUpdates);
    }

    /**
     * Test that data and customData are sent as data/messageData (API wire format)
     */
    public function testSendWithCustomFieldsAndCustomData(): void
    {
        $account = new Account(
            'John',
            'Doe',
            '+15551234567',
            ['city' => 'Miami', 'country' => 'USA', 'plan' => 'premium'],
            '{"source":"php-sdk-test"}'
        );

        $message = 'Hello ${firstName} from ${city}!';
        $title = 'Test data';

        $this->ccai->shouldReceive('request')
            ->once()
            ->with(
                'POST',
                '/clients/test-client-id/campaigns/direct',
                \Mockery::on(function ($payload) {
                    $acc = $payload['accounts'][0];
                    return $acc['firstName'] === 'John'
                        && $acc['phone'] === '+15551234567'
                        && $acc['data'] === ['city' => 'Miami', 'country' => 'USA', 'plan' => 'premium']
                        && $acc['messageData'] === '{"source":"php-sdk-test"}'
                        && !isset($acc['customData']);
                }),
                30
            )
            ->andReturn([
                'id' => 'msg-cf-123',
                'status' => 'sent',
                'message' => 'SMS sent successfully',
                'responseId' => 'resp-abc-456'
            ]);

        $response = $this->ccai->sms->send([$account], $message, $title);

        $this->assertEquals('msg-cf-123', $response->id);
        $this->assertEquals('SMS sent successfully', $response->message);
        $this->assertEquals('resp-abc-456', $response->responseId);
    }

    /**
     * Test that SMSResponse exposes message and responseId fields
     */
    public function testResponseMessageAndResponseId(): void
    {
        $this->ccai->shouldReceive('request')
            ->once()
            ->andReturn([
                'id' => 'msg-123',
                'status' => 'sent',
                'message' => 'SMS sent successfully',
                'responseId' => 'resp-id-xyz'
            ]);

        $response = $this->ccai->sms->send(
            accounts: [new Account('John', 'Doe', '+15551234567')],
            message: 'Hello ${firstName}!',
            title: 'Test'
        );

        $this->assertEquals('SMS sent successfully', $response->message);
        $this->assertEquals('resp-id-xyz', $response->responseId);
    }

    /**
     * Test input validation
     */
    public function testValidation(): void
    {
        // Test empty accounts
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('At least one account is required');
        $this->ccai->sms->send(
            accounts: [],
            message: 'Test message',
            title: 'Test Campaign'
        );

        // Test empty message
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Message is required');
        $this->ccai->sms->send(
            accounts: [new Account('John', 'Doe', '+15551234567')],
            message: '',
            title: 'Test Campaign'
        );

        // Test empty title
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Campaign title is required');
        $this->ccai->sms->send(
            accounts: [new Account('John', 'Doe', '+15551234567')],
            message: 'Test message',
            title: ''
        );
    }

    public function testSendWithTemplateId(): void
    {
        $this->ccai->shouldReceive('request')
            ->once()
            ->andReturn(['id' => 'msg-tpl-1', 'status' => 'sent', 'campaignId' => 'camp-tpl-1']);

        $accounts = [new Account('John', 'Doe', '+15551234567')];
        $response = $this->ccai->sms->sendWithTemplate(
            accounts: $accounts,
            templateId: 12345,
            title: 'Template Campaign'
        );

        $this->assertEquals('msg-tpl-1', $response->id);
    }

    public function testSendSingleWithTemplateId(): void
    {
        $this->ccai->shouldReceive('request')
            ->once()
            ->andReturn(['id' => 'msg-tpl-2', 'status' => 'sent']);

        $response = $this->ccai->sms->sendSingleWithTemplate(
            firstName: 'Jane',
            lastName: 'Smith',
            phone: '+15559876543',
            templateId: 99,
            title: 'Single Template Campaign'
        );

        $this->assertEquals('msg-tpl-2', $response->id);
    }

    /**
     * Test sending one SMS to an existing contact
     */
    public function testSendToContact(): void
    {
        $this->ccai->shouldReceive('request')
            ->once()
            ->with('POST', '/v2/messages/contact/c7f1/send', ['message' => 'Hi Jane'])
            ->andReturn(['id' => 98231, 'status' => 'PENDING', 'message' => 'Hi Jane', 'segments' => 1]);

        $response = $this->ccai->sms->sendToContact('c7f1', 'Hi Jane');

        $this->assertEquals(98231, $response->id);
        $this->assertEquals('PENDING', $response->status);
        $this->assertEquals('Hi Jane', $response->message);
        $this->assertEquals(1, $response->segments);
    }

    /**
     * Test that a picture file key makes it an MMS
     */
    public function testSendToContactWithPictureSendsAnMms(): void
    {
        $this->ccai->shouldReceive('request')
            ->once()
            ->with('POST', '/v2/messages/contact/c7f1/send', ['message' => 'Look', 'pictureFileKey' => 'clients/1/cat.png'])
            ->andReturn(['id' => 1, 'status' => 'PENDING']);

        $this->ccai->sms->sendToContact('c7f1', 'Look', 'clients/1/cat.png');

        $this->addToAssertionCount(1);
    }

    /**
     * Test that the contact id is encoded in the path
     */
    public function testSendToContactEncodesTheContactId(): void
    {
        $this->ccai->shouldReceive('request')
            ->once()
            ->with('POST', '/v2/messages/contact/a%20b%2Fc/send', Mockery::any())
            ->andReturn(['id' => 1]);

        $this->ccai->sms->sendToContact('a b/c', 'Hi');

        $this->addToAssertionCount(1);
    }

    /**
     * Test that nothing is sent without a contact id or a message
     */
    public function testSendToContactNeedsAContactAndAMessage(): void
    {
        $this->ccai->shouldNotReceive('request');

        foreach ([['', 'Hi', 'Contact ID is required'], ['c7f1', '', 'Message is required']] as [$contact, $message, $error]) {
            try {
                $this->ccai->sms->sendToContact($contact, $message);
                $this->fail('Expected an InvalidArgumentException: ' . $error);
            } catch (InvalidArgumentException $e) {
                $this->assertSame($error, $e->getMessage());
            }
        }
    }

    /**
     * Test that the API's refusal (unknown contact, no phone, plan limit) is raised
     */
    public function testSendToContactRaisesWhatTheApiRefusesWith(): void
    {
        $this->ccai->shouldReceive('request')
            ->once()
            ->andThrow(new \RuntimeException('API Error: 404 - {"message":"Contact not found."}'));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('API Error: 404');

        $this->ccai->sms->sendToContact('missing', 'Hi');
    }
}

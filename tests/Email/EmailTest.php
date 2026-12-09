<?php

/**
 * Tests for the Email service
 *
 * @license MIT
 * @copyright 2025 CloudContactAI LLC
 */

declare(strict_types=1);

namespace CloudContactAI\CCAI\Tests\Email;

use CloudContactAI\CCAI\CCAI;
use CloudContactAI\CCAI\Email\Email;
use CloudContactAI\CCAI\Email\EmailAccount;
use Mockery;
use PHPUnit\Framework\TestCase;

class EmailTest extends TestCase
{
    /**
     * @var CCAI Mock CCAI client
     */
    private $ccai;

    /**
     * @var Email Email service instance
     */
    private Email $email;

    protected function setUp(): void
    {
        $this->ccai = Mockery::mock(CCAI::class);
        $this->email = new Email($this->ccai);
    }

    protected function tearDown(): void
    {
        Mockery::close();
    }

    /**
     * Test sending an email campaign to multiple recipients
     */
    public function testSend(): void
    {
        $accounts = [
            new EmailAccount('John', 'Doe', 'john@example.com'),
            new EmailAccount('Jane', 'Smith', 'jane@example.com'),
        ];

        $this->ccai->shouldReceive('emailRequest')
            ->once()
            ->with(
                'POST',
                '/campaigns',
                [
                    'accounts'     => [
                        ['firstName' => 'John', 'lastName' => 'Doe', 'email' => 'john@example.com'],
                        ['firstName' => 'Jane', 'lastName' => 'Smith', 'email' => 'jane@example.com'],
                    ],
                    'subject'      => 'Hello from CCAI',
                    'title'        => 'Hello from CCAI',
                    'message'      => '<p>Hello!</p>',
                    'senderEmail'  => 'sender@example.com',
                    'replyEmail'   => 'reply@example.com',
                    'senderName'   => 'CCAI Team',
                    'campaignType' => 'EMAIL',
                    'addToList'    => 'noList',
                    'contactInput' => 'accounts',
                    'fromType'     => 'single',
                    'senders'      => [],
                ]
            )
            ->andReturn(['campaignId' => 'camp-001', 'status' => 'queued']);

        $response = $this->email->send(
            $accounts,
            'Hello from CCAI',
            '<p>Hello!</p>',
            'sender@example.com',
            'reply@example.com',
            'CCAI Team'
        );

        $this->assertEquals('camp-001', $response['campaignId']);
        $this->assertEquals('queued', $response['status']);
    }

    /**
     * Test that customAccountId and data are sent as customAccountId/data (API wire format)
     */
    public function testSendWithCustomAccountIdAndCustomFields(): void
    {
        $account = new EmailAccount(
            'John',
            'Doe',
            'john@example.com',
            'ext-id-123',
            ['tier' => 'gold', 'locale' => 'en-US']
        );

        $this->ccai->shouldReceive('emailRequest')
            ->once()
            ->with(
                'POST',
                '/campaigns',
                \Mockery::on(function ($payload) {
                    $acc = $payload['accounts'][0];
                    return $acc['firstName'] === 'John'
                        && $acc['email'] === 'john@example.com'
                        && $acc['customAccountId'] === 'ext-id-123'
                        && $acc['data'] === ['tier' => 'gold', 'locale' => 'en-US'];
                })
            )
            ->andReturn([
                'id' => '123',
                'status' => 'PENDING',
                'message' => 'Email sent',
                'responseId' => 'resp-xyz'
            ]);

        $response = $this->email->send(
            [$account],
            'Test Subject',
            '<p>Test</p>',
            'sender@example.com',
            'reply@example.com',
            'Sender'
        );

        $this->assertEquals('123', $response['id']);
        $this->assertEquals('Email sent', $response['message']);
        $this->assertEquals('resp-xyz', $response['responseId']);
    }

    /**
     * Test sending an email to a single recipient
     */
    public function testSendSingle(): void
    {
        $this->ccai->shouldReceive('emailRequest')
            ->once()
            ->with(
                'POST',
                '/campaigns',
                [
                    'accounts'     => [
                        ['firstName' => 'Alice', 'lastName' => 'Wonder', 'email' => 'alice@example.com', 'phone' => ''],
                    ],
                    'subject'      => 'Welcome',
                    'title'        => 'Welcome',
                    'message'      => '<p>Welcome Alice!</p>',
                    'senderEmail'  => 'no-reply@example.com',
                    'replyEmail'   => 'support@example.com',
                    'senderName'   => 'Support Team',
                    'campaignType' => 'EMAIL',
                    'addToList'    => 'noList',
                    'contactInput' => 'accounts',
                    'fromType'     => 'single',
                    'senders'      => [],
                ]
            )
            ->andReturn(['campaignId' => 'camp-002', 'status' => 'queued']);

        $response = $this->email->sendSingle(
            'Alice',
            'Wonder',
            'alice@example.com',
            'Welcome',
            '<p>Welcome Alice!</p>',
            null,
            'no-reply@example.com',
            'support@example.com',
            'Support Team'
        );

        $this->assertEquals('camp-002', $response['campaignId']);
    }

    /**
     * Test sending one email to an existing contact
     */
    public function testSendToContact(): void
    {
        $saved = [
            'messageId'   => 98231,
            'campaignId'  => 4410,
            'contactId'   => 'c7f1',
            'email'       => 'jane@example.com',
            'subject'     => 'Your appointment on Friday',
            'senderEmail' => 'support@acme.com',
            'senderName'  => 'Acme Support',
            'replyEmail'  => 'help@acme.com',
            'status'      => 'PENDING',
        ];

        $this->ccai->shouldReceive('emailRequest')
            ->once()
            ->with(
                'POST',
                '/contacts/c7f1/send',
                ['subject' => 'Your appointment on Friday', 'message' => '<p>Hi ${firstName}</p>']
            )
            ->andReturn($saved);

        $response = $this->email->sendToContact('c7f1', 'Your appointment on Friday', '<p>Hi ${firstName}</p>');

        $this->assertSame($saved, $response);
        $this->assertSame('PENDING', $response['status']);
    }

    /**
     * Test that the sender, the sender name and the reply-to are sent only when given
     */
    public function testSendToContactWithSender(): void
    {
        $this->ccai->shouldReceive('emailRequest')
            ->once()
            ->with(
                'POST',
                '/contacts/c7f1/send',
                [
                    'subject'     => 'Subject',
                    'message'     => '<p>Hi</p>',
                    'senderEmail' => 'support@acme.com',
                    'senderName'  => 'Acme Support',
                    'replyEmail'  => 'help@acme.com',
                ]
            )
            ->andReturn(['messageId' => 1, 'status' => 'PENDING']);

        $response = $this->email->sendToContact(
            'c7f1',
            'Subject',
            '<p>Hi</p>',
            'support@acme.com',
            'Acme Support',
            'help@acme.com'
        );

        $this->assertSame(1, $response['messageId']);
    }

    /**
     * Test that the contact id is encoded in the path
     */
    public function testSendToContactEncodesTheContactId(): void
    {
        $this->ccai->shouldReceive('emailRequest')
            ->once()
            ->with('POST', '/contacts/a%20b%2Fc/send', Mockery::any())
            ->andReturn(['messageId' => 1]);

        $this->email->sendToContact('a b/c', 'Subject', '<p>Hi</p>');

        $this->addToAssertionCount(1);
    }

    /**
     * Test that nothing is sent without a contact id, a subject or a message
     */
    public function testSendToContactNeedsAContactASubjectAndAMessage(): void
    {
        $this->ccai->shouldNotReceive('emailRequest');

        foreach ([['', 'Subject', '<p>Hi</p>', 'Contact ID is required'],
                  ['c7f1', '', '<p>Hi</p>', 'Subject is required'],
                  ['c7f1', 'Subject', '', 'Message content is required']] as [$contact, $subject, $message, $error]) {
            try {
                $this->email->sendToContact($contact, $subject, $message);
                $this->fail('Expected an InvalidArgumentException: ' . $error);
            } catch (\InvalidArgumentException $e) {
                $this->assertSame($error, $e->getMessage());
            }
        }
    }

    /**
     * Test that the API's refusal (unsubscribed, untrusted, locked) is raised
     */
    public function testSendToContactRaisesWhatTheApiRefusesWith(): void
    {
        $this->ccai->shouldReceive('emailRequest')
            ->once()
            ->andThrow(new \RuntimeException('API Error: 400 - {"message":"This contact unsubscribed from emails."}'));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('This contact unsubscribed from emails.');

        $this->email->sendToContact('c7f1', 'Subject', '<p>Hi</p>');
    }

    /**
     * Test getting the client's senders
     */
    public function testGetSenders(): void
    {
        $senders = [
            ['senderEmail' => 'support@acme.com', 'senderName' => 'Acme Support', 'replyEmail' => 'help@acme.com', 'default' => true],
            ['senderEmail' => 'sales@acme.com', 'senderName' => null, 'replyEmail' => 'sales@acme.com', 'default' => false],
        ];

        $this->ccai->shouldReceive('emailRequest')
            ->once()
            ->with('GET', '/contacts/senders')
            ->andReturn($senders);

        $this->assertSame($senders, $this->email->getSenders());
    }

    /**
     * Test that a client without an email provider has no senders
     */
    public function testGetSendersOfAClientWithoutAnEmailProviderIsEmpty(): void
    {
        $this->ccai->shouldReceive('emailRequest')->once()->with('GET', '/contacts/senders')->andReturn([]);

        $this->assertSame([], $this->email->getSenders());
    }

    /**
     * Test that the API's error is raised when the senders can't be read
     */
    public function testGetSendersRaisesWhatTheApiRefusesWith(): void
    {
        $this->ccai->shouldReceive('emailRequest')
            ->once()
            ->andThrow(new \RuntimeException('API Error: 401 - {}'));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('API Error: 401');

        $this->email->getSenders();
    }

}

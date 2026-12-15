<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Service\SimulatedPasswordResetMailer;
use PHPUnit\Framework\TestCase;

final class SimulatedPasswordResetMailerTest extends TestCase
{
    private string $tempLogFile;
    private string $tempInboxFile;

    protected function setUp(): void
    {
        $suffix = uniqid('', true);
        $this->tempLogFile = sys_get_temp_dir() . '/magazineko_mail_test_' . $suffix . '.log';
        $this->tempInboxFile = sys_get_temp_dir() . '/magazineko_mail_test_' . $suffix . '.json';
    }

    protected function tearDown(): void
    {
        foreach ([$this->tempLogFile, $this->tempInboxFile] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    public function testSendResetLinkWritesFormattedEntryToLogFileAndInbox(): void
    {
        $mailer = new SimulatedPasswordResetMailer($this->tempLogFile, $this->tempInboxFile);
        $mailer->sendResetLink(
            'alice@example.com',
            'Alice',
            'http://localhost:8000/reset-password?token=first',
            '2026-12-15 10:30:00 UTC'
        );
        $mailer->sendResetLink(
            'bob@example.com',
            'Bob',
            'http://localhost:8000/reset-password?token=second',
            '2026-12-15 10:35:00 UTC'
        );

        self::assertFileExists($this->tempLogFile);
        $content = file_get_contents($this->tempLogFile);
        self::assertIsString($content);
        self::assertStringContainsString('To: alice@example.com', $content);
        self::assertStringContainsString('Bonjour Alice,', $content);
        self::assertStringContainsString('http://localhost:8000/reset-password?token=first', $content);
        self::assertStringContainsString('2026-12-15 10:30:00 UTC', $content);

        $inbox = $mailer->readInbox();
        self::assertCount(2, $inbox);
        self::assertSame('bob@example.com', $inbox[0]['to']);
        self::assertSame('http://localhost:8000/reset-password?token=second', $inbox[0]['reset_url']);
        self::assertSame('alice@example.com', $inbox[1]['to']);

        $mailer->clearInbox();
        self::assertSame([], $mailer->readInbox());
    }
}

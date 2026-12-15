<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Repository\PasswordResetRepository;
use App\Service\PasswordResetMailerInterface;
use App\Service\PasswordResetService;
use DateTimeImmutable;
use DateTimeZone;
use flight\database\SimplePdo;
use PDO;
use PHPUnit\Framework\TestCase;

final class PasswordResetServiceTest extends TestCase
{
    private SimplePdo $db;
    private DateTimeImmutable $currentTime;

    /** @var array<int, array{email: string, first_name: string, reset_url: string, expires_at: string}> */
    private array $sentMails = [];

    private PasswordResetService $service;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->db->exec('PRAGMA foreign_keys = ON');

        $this->db->exec(
            'CREATE TABLE role (id INTEGER PRIMARY KEY, name TEXT NOT NULL UNIQUE, description TEXT)'
        );
        $this->db->exec(
            'CREATE TABLE user (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                role_id INTEGER NOT NULL,
                username TEXT NOT NULL UNIQUE,
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                first_name TEXT NOT NULL,
                last_name TEXT NOT NULL,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL DEFAULT (datetime(\'now\')),
                updated_at TEXT NOT NULL DEFAULT (datetime(\'now\')),
                FOREIGN KEY (role_id) REFERENCES role(id)
            )'
        );
        $this->db->exec(
            'CREATE TABLE password_reset (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                email TEXT NOT NULL,
                token_hash TEXT NOT NULL UNIQUE,
                expires_at TEXT NOT NULL,
                used_at TEXT,
                created_at TEXT NOT NULL DEFAULT (datetime(\'now\')),
                FOREIGN KEY (user_id) REFERENCES user(id) ON DELETE CASCADE ON UPDATE CASCADE
            )'
        );
        $this->db->exec(
            'CREATE TABLE password_reset_attempt (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email TEXT NOT NULL,
                ip_address TEXT,
                created_at TEXT NOT NULL DEFAULT (datetime(\'now\'))
            )'
        );

        $this->db->exec("INSERT INTO role (id, name) VALUES (1, 'USER')");

        $insert = $this->db->prepare(
            'INSERT INTO user (id, role_id, username, email, password_hash, first_name, last_name, is_active)
             VALUES (:id, 1, :username, :email, :hash, :first, :last, :active)'
        );
        $insert->execute([
            'id' => 1,
            'username' => 'alice',
            'email' => 'alice@example.com',
            'hash' => password_hash('ancien-mdp-123', PASSWORD_DEFAULT),
            'first' => 'Alice',
            'last' => 'Martin',
            'active' => 1,
        ]);
        $insert->execute([
            'id' => 2,
            'username' => 'inactive',
            'email' => 'inactive@example.com',
            'hash' => password_hash('ancien-mdp-123', PASSWORD_DEFAULT),
            'first' => 'Inactif',
            'last' => 'Compte',
            'active' => 0,
        ]);

        $this->currentTime = new DateTimeImmutable('2026-12-15 10:00:00', new DateTimeZone('UTC'));
        $this->sentMails = [];

        $mailer = new class() implements PasswordResetMailerInterface {
            /** @var array<int, array{email: string, first_name: string, reset_url: string, expires_at: string}> */
            public array $mails = [];

            public function sendResetLink(
                string $email,
                string $firstName,
                string $resetUrl,
                string $expiresAt
            ): void {
                $this->mails[] = [
                    'email' => $email,
                    'first_name' => $firstName,
                    'reset_url' => $resetUrl,
                    'expires_at' => $expiresAt,
                ];
            }
        };

        $this->sentMails = &$mailer->mails;

        $clock = function (): DateTimeImmutable {
            return $this->currentTime;
        };

        $this->service = new PasswordResetService(
            new PasswordResetRepository($this->db),
            $mailer,
            $clock
        );
    }

    public function testRequestResetCreatesHashedTokenWithExpirationAndSendsLink(): void
    {
        $result = $this->service->requestReset(
            '  ALICE@Example.com ',
            'http://localhost:8000/reset-password',
            '127.0.0.1'
        );

        self::assertTrue($result['success']);
        self::assertFalse($result['rate_limited']);
        self::assertSame(PasswordResetService::GENERIC_REQUEST_MESSAGE, $result['message']);
        self::assertCount(1, $this->sentMails);
        self::assertSame('alice@example.com', $this->sentMails[0]['email']);
        self::assertSame('Alice', $this->sentMails[0]['first_name']);

        $token = $this->extractTokenFromUrl($this->sentMails[0]['reset_url']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);

        $stmt = $this->db->query('SELECT * FROM password_reset WHERE user_id = 1');
        self::assertNotFalse($stmt);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($row);
        self::assertSame(hash('sha256', $token), $row['token_hash']);
        self::assertNotSame($token, $row['token_hash']);
        self::assertSame('2026-12-15 10:30:00', $row['expires_at']);
        self::assertNull($row['used_at']);
    }

    public function testRequestResetReturnsIdenticalMessageWhetherAccountExistsOrNot(): void
    {
        $existing = $this->service->requestReset(
            'alice@example.com',
            'http://localhost:8000/reset-password',
            '127.0.0.1'
        );
        $missing = $this->service->requestReset(
            'inconnu@example.com',
            'http://localhost:8000/reset-password',
            '127.0.0.2'
        );
        $inactive = $this->service->requestReset(
            'inactive@example.com',
            'http://localhost:8000/reset-password',
            '127.0.0.3'
        );

        self::assertSame($existing['success'], $missing['success']);
        self::assertSame($existing['rate_limited'], $missing['rate_limited']);
        self::assertSame($existing['errors'], $missing['errors']);
        self::assertSame($existing['message'], $missing['message']);
        self::assertSame($existing['message'], $inactive['message']);
        self::assertIsString($existing['reset_url']);
        self::assertNull($missing['reset_url']);
        self::assertNull($inactive['reset_url']);
        self::assertCount(1, $this->sentMails);
    }

    public function testRequestResetRejectsEmptyOrInvalidEmail(): void
    {
        $emptyResult = $this->service->requestReset('', 'http://localhost:8000/reset-password', '127.0.0.1');
        $invalidResult = $this->service->requestReset('pas-un-email', 'http://localhost:8000/reset-password', '127.0.0.1');

        self::assertFalse($emptyResult['success']);
        self::assertArrayHasKey('email', $emptyResult['errors']);
        self::assertFalse($invalidResult['success']);
        self::assertArrayHasKey('email', $invalidResult['errors']);
        self::assertCount(0, $this->sentMails);
    }

    public function testRateLimitBlocksExcessiveRequestsPerEmailAndResetsAfterWindow(): void
    {
        for ($i = 0; $i < PasswordResetService::MAX_REQUESTS_PER_EMAIL; $i++) {
            $ok = $this->service->requestReset('alice@example.com', 'http://localhost:8000/reset-password', '10.0.0.1');
            self::assertTrue($ok['success']);
        }

        $blockedExisting = $this->service->requestReset(
            'alice@example.com',
            'http://localhost:8000/reset-password',
            '10.0.0.1'
        );
        self::assertFalse($blockedExisting['success']);
        self::assertTrue($blockedExisting['rate_limited']);
        self::assertSame(PasswordResetService::RATE_LIMIT_MESSAGE, $blockedExisting['message']);

        // Also identical for non-existing email
        for ($i = 0; $i < PasswordResetService::MAX_REQUESTS_PER_EMAIL; $i++) {
            $okMissing = $this->service->requestReset(
                'nobody@example.com',
                'http://localhost:8000/reset-password',
                '10.0.0.2'
            );
            self::assertTrue($okMissing['success']);
        }

        $blockedMissing = $this->service->requestReset(
            'nobody@example.com',
            'http://localhost:8000/reset-password',
            '10.0.0.2'
        );
        self::assertSame($blockedExisting, $blockedMissing);

        // Advance past the 15-minute window
        $this->currentTime = $this->currentTime->modify('+16 minutes');
        $allowedAgain = $this->service->requestReset(
            'alice@example.com',
            'http://localhost:8000/reset-password',
            '10.0.0.1'
        );
        self::assertTrue($allowedAgain['success']);
        self::assertFalse($allowedAgain['rate_limited']);
    }

    public function testRateLimitBlocksExcessiveRequestsPerIp(): void
    {
        for ($i = 0; $i < PasswordResetService::MAX_REQUESTS_PER_IP; $i++) {
            $ok = $this->service->requestReset(
                sprintf('user%d@example.com', $i),
                'http://localhost:8000/reset-password',
                '203.0.113.5'
            );
            self::assertTrue($ok['success']);
        }

        $blocked = $this->service->requestReset(
            'another@example.com',
            'http://localhost:8000/reset-password',
            '203.0.113.5'
        );
        self::assertFalse($blocked['success']);
        self::assertTrue($blocked['rate_limited']);
    }

    public function testResetPasswordUpdatesPasswordAndTokenIsSingleUse(): void
    {
        $this->service->requestReset('alice@example.com', 'http://localhost:8000/reset-password', '127.0.0.1');
        $token = $this->extractTokenFromUrl($this->sentMails[0]['reset_url']);

        self::assertTrue($this->service->validateToken($token)['valid']);

        $resetResult = $this->service->resetPassword($token, [
            'password' => 'nouveau-mdp-456',
            'password_confirmation' => 'nouveau-mdp-456',
        ]);

        self::assertTrue($resetResult['success']);
        self::assertTrue($resetResult['token_valid']);

        $stmt = $this->db->query('SELECT password_hash FROM user WHERE id = 1');
        self::assertNotFalse($stmt);
        $hash = $stmt->fetchColumn();
        self::assertIsString($hash);
        self::assertTrue(password_verify('nouveau-mdp-456', $hash));

        // Token is invalidated after single use
        self::assertFalse($this->service->validateToken($token)['valid']);

        $reuseResult = $this->service->resetPassword($token, [
            'password' => 'autre-mdp-789',
            'password_confirmation' => 'autre-mdp-789',
        ]);
        self::assertFalse($reuseResult['success']);
        self::assertFalse($reuseResult['token_valid']);
    }

    public function testExpiredTokenIsRejected(): void
    {
        $this->service->requestReset('alice@example.com', 'http://localhost:8000/reset-password', '127.0.0.1');
        $token = $this->extractTokenFromUrl($this->sentMails[0]['reset_url']);

        // Advance time beyond 30-minute TTL
        $this->currentTime = $this->currentTime->modify('+31 minutes');

        $validation = $this->service->validateToken($token);
        self::assertFalse($validation['valid']);

        $resetResult = $this->service->resetPassword($token, [
            'password' => 'nouveau-mdp-456',
            'password_confirmation' => 'nouveau-mdp-456',
        ]);
        self::assertFalse($resetResult['success']);
        self::assertFalse($resetResult['token_valid']);
    }

    public function testValidationErrorsKeepTokenUsableUntilSuccess(): void
    {
        $this->service->requestReset('alice@example.com', 'http://localhost:8000/reset-password', '127.0.0.1');
        $token = $this->extractTokenFromUrl($this->sentMails[0]['reset_url']);

        $shortResult = $this->service->resetPassword($token, [
            'password' => 'court',
            'password_confirmation' => 'court',
        ]);
        self::assertFalse($shortResult['success']);
        self::assertTrue($shortResult['token_valid']);
        self::assertArrayHasKey('password', $shortResult['errors']);

        $mismatchResult = $this->service->resetPassword($token, [
            'password' => 'motdepasse123',
            'password_confirmation' => 'different123',
        ]);
        self::assertFalse($mismatchResult['success']);
        self::assertTrue($mismatchResult['token_valid']);
        self::assertArrayHasKey('password_confirmation', $mismatchResult['errors']);

        $successResult = $this->service->resetPassword($token, [
            'password' => 'motdepasse123',
            'password_confirmation' => 'motdepasse123',
        ]);
        self::assertTrue($successResult['success']);
    }

    public function testNewResetRequestInvalidatesPreviousUnusedTokens(): void
    {
        $this->service->requestReset('alice@example.com', 'http://localhost:8000/reset-password', '127.0.0.1');
        $firstToken = $this->extractTokenFromUrl($this->sentMails[0]['reset_url']);

        $this->service->requestReset('alice@example.com', 'http://localhost:8000/reset-password', '127.0.0.1');
        $secondToken = $this->extractTokenFromUrl($this->sentMails[1]['reset_url']);

        self::assertNotSame($firstToken, $secondToken);
        self::assertFalse($this->service->validateToken($firstToken)['valid']);
        self::assertTrue($this->service->validateToken($secondToken)['valid']);
    }

    private function extractTokenFromUrl(string $url): string
    {
        $query = parse_url($url, PHP_URL_QUERY);
        self::assertIsString($query);
        parse_str($query, $params);
        $token = $params['token'] ?? '';
        self::assertIsString($token);

        return $token;
    }
}

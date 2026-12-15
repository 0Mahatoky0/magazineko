<?php

declare(strict_types=1);

namespace App\Service;

use RuntimeException;

/**
 * Simulated password reset mailer that appends reset messages to a private log file
 * and optionally maintains a structured JSON inbox for local development testing.
 */
class SimulatedPasswordResetMailer implements PasswordResetMailerInterface
{
    private const MAX_INBOX_ITEMS = 50;

    private string $logFilePath;
    private ?string $inboxFilePath;

    public function __construct(string $logFilePath, ?string $inboxFilePath = null)
    {
        $this->logFilePath = $logFilePath;
        $this->inboxFilePath = $inboxFilePath;
    }

    public function sendResetLink(
        string $email,
        string $firstName,
        string $resetUrl,
        string $expiresAt
    ): void {
        $directory = dirname($this->logFilePath);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Impossible de créer le dossier de logs pour les emails.');
        }

        $safeEmail = $this->sanitizeHeaderLine($email);
        $safeFirstName = $this->sanitizeHeaderLine($firstName);
        $safeResetUrl = $this->sanitizeHeaderLine($resetUrl);
        $safeExpiresAt = $this->sanitizeHeaderLine($expiresAt);
        $timestamp = gmdate('Y-m-d H:i:s') . ' UTC';
        $subject = 'Réinitialisation de votre mot de passe - Magazineko';

        $greeting = $safeFirstName !== '' ? "Bonjour {$safeFirstName}," : 'Bonjour,';

        $entry = sprintf(
            "[%s] SIMULATED EMAIL\n"
            . "To: %s\n"
            . "Subject: %s\n"
            . "Expires-At: %s\n"
            . "Reset-Link: %s\n"
            . "Body:\n"
            . "%s\n"
            . "Vous avez demandé la réinitialisation de votre mot de passe.\n"
            . "Cliquez sur le lien suivant : %s\n"
            . "Ce lien est à usage unique et expire le %s.\n"
            . "Si vous n'êtes pas à l'origine de cette demande, ignorez ce message.\n"
            . "%s\n",
            $timestamp,
            $safeEmail,
            $subject,
            $safeExpiresAt,
            $safeResetUrl,
            $greeting,
            $safeResetUrl,
            $safeExpiresAt,
            str_repeat('-', 80)
        );

        if (file_put_contents($this->logFilePath, $entry, FILE_APPEND | LOCK_EX) === false) {
            throw new RuntimeException('Impossible d\'enregistrer l\'email simulé.');
        }

        if ($this->inboxFilePath !== null) {
            $this->appendToInbox([
                'id' => bin2hex(random_bytes(8)),
                'sent_at' => $timestamp,
                'to' => $safeEmail,
                'first_name' => $safeFirstName,
                'subject' => $subject,
                'expires_at' => $safeExpiresAt,
                'reset_url' => $safeResetUrl,
            ]);
        }
    }

    /**
     * Returns stored simulated emails ordered from newest to oldest.
     *
     * @return array<int, array{
     *     id: string,
     *     sent_at: string,
     *     to: string,
     *     first_name: string,
     *     subject: string,
     *     expires_at: string,
     *     reset_url: string
     * }>
     */
    public function readInbox(): array
    {
        if ($this->inboxFilePath === null || !is_file($this->inboxFilePath)) {
            return [];
        }

        $raw = file_get_contents($this->inboxFilePath);
        if ($raw === false || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }

        $items = [];
        foreach ($decoded as $row) {
            if (!is_array($row)) {
                continue;
            }
            $items[] = [
                'id' => (string) ($row['id'] ?? ''),
                'sent_at' => (string) ($row['sent_at'] ?? ''),
                'to' => (string) ($row['to'] ?? ''),
                'first_name' => (string) ($row['first_name'] ?? ''),
                'subject' => (string) ($row['subject'] ?? ''),
                'expires_at' => (string) ($row['expires_at'] ?? ''),
                'reset_url' => (string) ($row['reset_url'] ?? ''),
            ];
        }

        return array_reverse($items);
    }

    public function clearInbox(): void
    {
        if ($this->inboxFilePath !== null && is_file($this->inboxFilePath)) {
            file_put_contents($this->inboxFilePath, "[]\n", LOCK_EX);
        }
    }

    /**
     * @param array{
     *     id: string,
     *     sent_at: string,
     *     to: string,
     *     first_name: string,
     *     subject: string,
     *     expires_at: string,
     *     reset_url: string
     * } $message
     */
    private function appendToInbox(array $message): void
    {
        if ($this->inboxFilePath === null) {
            return;
        }

        $directory = dirname($this->inboxFilePath);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Impossible de créer le dossier de la boîte simulée.');
        }

        $existing = [];
        if (is_file($this->inboxFilePath)) {
            $raw = file_get_contents($this->inboxFilePath);
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($decoded)) {
                $existing = $decoded;
            }
        }

        $existing[] = $message;
        if (count($existing) > self::MAX_INBOX_ITEMS) {
            $existing = array_slice($existing, -self::MAX_INBOX_ITEMS);
        }

        $encoded = json_encode($existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($encoded === false || file_put_contents($this->inboxFilePath, $encoded . "\n", LOCK_EX) === false) {
            throw new RuntimeException('Impossible de mettre à jour la boîte simulée.');
        }
    }

    private function sanitizeHeaderLine(string $value): string
    {
        return trim(str_replace(["\r", "\n"], ' ', $value));
    }
}

<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\PasswordResetRepository;
use DateTimeImmutable;
use DateTimeZone;

class PasswordResetService
{
    public const TOKEN_TTL_MINUTES = 30;
    public const RATE_LIMIT_WINDOW_MINUTES = 15;
    public const MAX_REQUESTS_PER_EMAIL = 3;
    public const MAX_REQUESTS_PER_IP = 10;
    public const PASSWORD_MIN_LENGTH = 8;

    public const GENERIC_REQUEST_MESSAGE = "Si un compte actif correspond à cette adresse email, un lien de réinitialisation vient d'être envoyé.";
    public const RATE_LIMIT_MESSAGE = 'Trop de demandes de réinitialisation ont été effectuées. Veuillez patienter quelques minutes avant de réessayer.';
    public const INVALID_TOKEN_MESSAGE = 'Ce lien de réinitialisation est invalide ou a expiré.';

    private PasswordResetRepository $repository;
    private PasswordResetMailerInterface $mailer;

    /** @var callable(): DateTimeImmutable */
    private $clock;

    /**
     * @param (callable(): DateTimeImmutable)|null $clock
     */
    public function __construct(
        PasswordResetRepository $repository,
        PasswordResetMailerInterface $mailer,
        ?callable $clock = null
    ) {
        $this->repository = $repository;
        $this->mailer = $mailer;
        $this->clock = $clock ?? static function (): DateTimeImmutable {
            return new DateTimeImmutable('now', new DateTimeZone('UTC'));
        };
    }

    /**
     * Handles a forgot-password request.
     *
     * Rate-limiting and the response message are identical whether the account
     * exists, is inactive, or does not exist.
     *
     * @return array{
     *     success: bool,
     *     rate_limited: bool,
     *     errors: array<string, string>,
     *     message: ?string,
     *     reset_url: ?string
     * }
     */
    public function requestReset(string $email, string $resetBaseUrl, ?string $ipAddress = null): array
    {
        $normalizedEmail = strtolower(trim($email));

        if ($normalizedEmail === '') {
            return [
                'success' => false,
                'rate_limited' => false,
                'errors' => ['email' => "L'adresse email est obligatoire."],
                'message' => null,
                'reset_url' => null,
            ];
        }

        if (filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL) === false) {
            return [
                'success' => false,
                'rate_limited' => false,
                'errors' => ['email' => "L'adresse email doit être valide."],
                'message' => null,
                'reset_url' => null,
            ];
        }

        $now = $this->now();
        $windowStart = $now
            ->modify(sprintf('-%d minutes', self::RATE_LIMIT_WINDOW_MINUTES))
            ->format('Y-m-d H:i:s');
        $nowFormatted = $now->format('Y-m-d H:i:s');

        $emailAttempts = $this->repository->countRecentAttemptsByEmail($normalizedEmail, $windowStart);
        $ipAttempts = ($ipAddress !== null && $ipAddress !== '')
            ? $this->repository->countRecentAttemptsByIp($ipAddress, $windowStart)
            : 0;

        if ($emailAttempts >= self::MAX_REQUESTS_PER_EMAIL || $ipAttempts >= self::MAX_REQUESTS_PER_IP) {
            return [
                'success' => false,
                'rate_limited' => true,
                'errors' => [],
                'message' => self::RATE_LIMIT_MESSAGE,
                'reset_url' => null,
            ];
        }

        $this->repository->recordAttempt($normalizedEmail, $ipAddress, $nowFormatted);

        $resetUrl = null;
        $user = $this->repository->findUserByEmail($normalizedEmail);
        if ($user !== null && $user['is_active'] === 1) {
            $this->repository->invalidateActiveTokensForUser($user['id'], $nowFormatted);

            $plainToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $plainToken);
            $expiresAt = $now
                ->modify(sprintf('+%d minutes', self::TOKEN_TTL_MINUTES))
                ->format('Y-m-d H:i:s');

            $this->repository->createToken(
                $user['id'],
                $user['email'],
                $tokenHash,
                $expiresAt,
                $nowFormatted
            );

            $separator = strpos($resetBaseUrl, '?') === false ? '?' : '&';
            $resetUrl = $resetBaseUrl . $separator . 'token=' . urlencode($plainToken);

            $this->mailer->sendResetLink(
                $user['email'],
                $user['first_name'],
                $resetUrl,
                $expiresAt . ' UTC'
            );
        }

        return [
            'success' => true,
            'rate_limited' => false,
            'errors' => [],
            'message' => self::GENERIC_REQUEST_MESSAGE,
            'reset_url' => $resetUrl,
        ];
    }

    /**
     * Validates a plain reset token without consuming it.
     *
     * @return array{
     *     valid: bool,
     *     error: ?string,
     *     record: ?array{
     *         id: int,
     *         user_id: int,
     *         email: string,
     *         token_hash: string,
     *         expires_at: string,
     *         used_at: ?string,
     *         is_active: int
     *     }
     * }
     */
    public function validateToken(string $plainToken): array
    {
        $trimmedToken = trim($plainToken);
        if (!preg_match('/^[a-f0-9]{64}$/i', $trimmedToken)) {
            return [
                'valid' => false,
                'error' => self::INVALID_TOKEN_MESSAGE,
                'record' => null,
            ];
        }

        $tokenHash = hash('sha256', strtolower($trimmedToken));
        $record = $this->repository->findByTokenHash($tokenHash);

        if ($record === null || $record['used_at'] !== null || $record['is_active'] !== 1) {
            return [
                'valid' => false,
                'error' => self::INVALID_TOKEN_MESSAGE,
                'record' => null,
            ];
        }

        $expiresAt = DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $record['expires_at'],
            new DateTimeZone('UTC')
        );

        if ($expiresAt === false || $expiresAt <= $this->now()) {
            return [
                'valid' => false,
                'error' => self::INVALID_TOKEN_MESSAGE,
                'record' => null,
            ];
        }

        return [
            'valid' => true,
            'error' => null,
            'record' => $record,
        ];
    }

    /**
     * Validates the token and input passwords, updates the password, and consumes the token.
     *
     * @param array<string, mixed> $data
     * @return array{
     *     success: bool,
     *     token_valid: bool,
     *     errors: array<string, string>
     * }
     */
    public function resetPassword(string $plainToken, array $data): array
    {
        $validation = $this->validateToken($plainToken);
        if (!$validation['valid'] || $validation['record'] === null) {
            return [
                'success' => false,
                'token_valid' => false,
                'errors' => ['general' => $validation['error'] ?? self::INVALID_TOKEN_MESSAGE],
            ];
        }

        $password = (string) ($data['password'] ?? '');
        $confirmation = (string) ($data['password_confirmation'] ?? '');
        $errors = [];

        if ($password === '') {
            $errors['password'] = 'Le nouveau mot de passe est obligatoire.';
        } elseif (mb_strlen($password) < self::PASSWORD_MIN_LENGTH) {
            $errors['password'] = sprintf(
                'Le nouveau mot de passe doit contenir au moins %d caractères.',
                self::PASSWORD_MIN_LENGTH
            );
        }

        if ($confirmation === '') {
            $errors['password_confirmation'] = 'La confirmation du mot de passe est obligatoire.';
        } elseif ($password !== $confirmation) {
            $errors['password_confirmation'] = 'La confirmation du mot de passe ne correspond pas.';
        }

        if ($errors !== []) {
            return [
                'success' => false,
                'token_valid' => true,
                'errors' => $errors,
            ];
        }

        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $nowFormatted = $this->now()->format('Y-m-d H:i:s');
        $record = $validation['record'];

        $consumed = $this->repository->markTokenAsUsedAndUpdatePassword(
            $record['id'],
            $record['user_id'],
            $newHash,
            $nowFormatted
        );

        if (!$consumed) {
            return [
                'success' => false,
                'token_valid' => false,
                'errors' => ['general' => self::INVALID_TOKEN_MESSAGE],
            ];
        }

        return [
            'success' => true,
            'token_valid' => true,
            'errors' => [],
        ];
    }

    private function now(): DateTimeImmutable
    {
        return ($this->clock)()->setTimezone(new DateTimeZone('UTC'));
    }
}

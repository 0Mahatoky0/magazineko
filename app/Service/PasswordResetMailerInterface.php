<?php

declare(strict_types=1);

namespace App\Service;

interface PasswordResetMailerInterface
{
    public function sendResetLink(
        string $email,
        string $firstName,
        string $resetUrl,
        string $expiresAt
    ): void;
}

<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final class PasswordResetViewsTest extends TestCase
{
    private Environment $twig;

    protected function setUp(): void
    {
        $viewsPath = dirname(__DIR__, 2) . '/app/views';
        $this->twig = new Environment(new FilesystemLoader($viewsPath));
    }

    public function testLoginViewContainsForgotPasswordLink(): void
    {
        $html = $this->twig->render('auth/login.twig', [
            'csrf_token' => 'test-csrf',
            'base_url' => '/',
            'csp_nonce' => 'test-nonce',
        ]);

        self::assertStringContainsString('href="/forgot-password"', $html);
        self::assertStringContainsString('Mot de passe oublié ?', $html);
    }

    public function testForgotPasswordViewRendersFormAndFieldError(): void
    {
        $html = $this->twig->render('auth/forgot_password.twig', [
            'csrf_token' => 'test-csrf',
            'base_url' => '/',
            'csp_nonce' => 'test-nonce',
            'show_simulated_inbox' => true,
            'dev_reset_url' => 'http://localhost:8000/reset-password?token=direct123',
            'flash_old' => ['email' => 'alice@example.com'],
            'flash_errors' => ['email' => "L'adresse email doit être valide."],
        ]);

        self::assertStringContainsString('action="/forgot-password"', $html);
        self::assertStringContainsString('name="csrf_token" value="test-csrf"', $html);
        self::assertStringContainsString('name="email"', $html);
        self::assertStringContainsString('value="alice@example.com"', $html);
        self::assertStringContainsString("L&#039;adresse email doit être valide.", $html);
        self::assertStringContainsString('href="http://localhost:8000/reset-password?token=direct123"', $html);
        self::assertStringContainsString('id="devResetLink"', $html);
        self::assertStringContainsString('href="/dev/emails"', $html);
        self::assertStringContainsString('href="/login"', $html);
    }

    public function testSimulatedInboxViewRendersEmailsAndEmptyState(): void
    {
        $emptyHtml = $this->twig->render('auth/simulated_inbox.twig', [
            'csrf_token' => 'test-csrf',
            'base_url' => '/',
            'csp_nonce' => 'test-nonce',
            'emails' => [],
        ]);
        self::assertStringContainsString('Aucun email simulé pour le moment.', $emptyHtml);

        $filledHtml = $this->twig->render('auth/simulated_inbox.twig', [
            'csrf_token' => 'test-csrf',
            'base_url' => '/',
            'csp_nonce' => 'test-nonce',
            'emails' => [[
                'id' => '1',
                'sent_at' => '2026-12-15 10:00:00 UTC',
                'to' => 'alice@example.com',
                'first_name' => 'Alice',
                'subject' => 'Réinitialisation de votre mot de passe - Magazineko',
                'expires_at' => '2026-12-15 10:30:00 UTC',
                'reset_url' => 'http://localhost:8000/reset-password?token=abc123',
            ]],
        ]);
        self::assertStringContainsString('alice@example.com', $filledHtml);
        self::assertStringContainsString('href="http://localhost:8000/reset-password?token=abc123"', $filledHtml);
        self::assertStringContainsString('action="/dev/emails/clear"', $filledHtml);
    }

    public function testResetPasswordViewRendersPasswordFormWhenTokenIsValid(): void
    {
        $html = $this->twig->render('auth/reset_password.twig', [
            'csrf_token' => 'test-csrf',
            'base_url' => '/',
            'csp_nonce' => 'test-nonce',
            'token_valid' => true,
            'token' => 'abc123',
        ]);

        self::assertStringContainsString('action="/reset-password"', $html);
        self::assertStringContainsString('name="token" value="abc123"', $html);
        self::assertStringContainsString('name="password"', $html);
        self::assertStringContainsString('name="password_confirmation"', $html);
    }

    public function testResetPasswordViewShowsErrorStateWhenTokenIsInvalid(): void
    {
        $html = $this->twig->render('auth/reset_password.twig', [
            'csrf_token' => 'test-csrf',
            'base_url' => '/',
            'csp_nonce' => 'test-nonce',
            'token_valid' => false,
            'token' => '',
            'token_error' => 'Ce lien de réinitialisation est invalide ou a expiré.',
        ]);

        self::assertStringNotContainsString('id="resetPasswordForm"', $html);
        self::assertStringContainsString('Ce lien de réinitialisation est invalide ou a expiré.', $html);
        self::assertStringContainsString('href="/forgot-password"', $html);
    }
}

<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\Csrf;
use App\Service\Flash;
use App\Service\PasswordResetService;
use App\Service\SimulatedPasswordResetMailer;
use App\Utils\Config;
use flight\Engine;
use flight\Session;

class PasswordResetController
{
    private const DEV_RESET_URL_SESSION_KEY = 'dev_password_reset_url';

    private Engine $app;
    private PasswordResetService $service;
    private Config $config;
    private Flash $flash;
    private Session $session;
    private ?SimulatedPasswordResetMailer $simulatedMailer;

    public function __construct(
        Engine $app,
        PasswordResetService $service,
        Config $config,
        Flash $flash,
        Session $session,
        ?SimulatedPasswordResetMailer $simulatedMailer = null
    ) {
        $this->app = $app;
        $this->service = $service;
        $this->config = $config;
        $this->flash = $flash;
        $this->session = $session;
        $this->simulatedMailer = $simulatedMailer;
    }

    /**
     * Affiche la page de demande de réinitialisation de mot de passe.
     */
    public function showForgotForm(): void
    {
        if ($this->redirectIfAuthenticated()) {
            return;
        }

        $devResetUrl = null;
        if ($this->config->isDebug()) {
            $storedUrl = $this->session->get(self::DEV_RESET_URL_SESSION_KEY);
            $this->session->delete(self::DEV_RESET_URL_SESSION_KEY);
            if (is_string($storedUrl) && $storedUrl !== '') {
                $devResetUrl = $storedUrl;
            }
        }

        $this->app->render('auth/forgot_password', [
            'csrf_token' => Csrf::token($this->session),
            'show_simulated_inbox' => $this->config->isDebug(),
            'dev_reset_url' => $devResetUrl,
        ]);
    }

    /**
     * Traite la demande de réinitialisation de mot de passe.
     */
    public function handleForgotForm(): void
    {
        if ($this->redirectIfAuthenticated()) {
            return;
        }

        $request = $this->app->request();
        $email = (string) ($request->data->email ?? '');
        $csrfToken = is_string($request->data->csrf_token ?? null)
            ? $request->data->csrf_token
            : null;

        if (!Csrf::verify($csrfToken, $this->session)) {
            $this->flash->error('Votre session a expiré. Veuillez réessayer.');
            $this->flash->setOld(['email' => $email]);
            $this->app->redirect($this->path('forgot-password'));

            return;
        }

        $ipAddress = (string) ($request->ip ?? '');
        $result = $this->service->requestReset(
            $email,
            $this->buildResetBaseUrl(),
            $ipAddress !== '' ? $ipAddress : null
        );

        if ($result['rate_limited']) {
            $this->flash->error((string) $result['message']);
            $this->flash->setOld(['email' => $email]);
            $this->app->redirect($this->path('forgot-password'));

            return;
        }

        if ($result['errors'] !== []) {
            $this->flash->setErrors($result['errors']);
            $this->flash->setOld(['email' => $email]);
            $this->flash->error('Veuillez corriger les erreurs du formulaire.');
            $this->app->redirect($this->path('forgot-password'));

            return;
        }

        if ($this->config->isDebug() && $result['reset_url'] !== null) {
            $this->session->set(self::DEV_RESET_URL_SESSION_KEY, $result['reset_url']);
        }

        $this->flash->success((string) $result['message']);
        $this->app->redirect($this->path('forgot-password'));
    }

    /**
     * Affiche la page de saisie du nouveau mot de passe si le jeton est valide.
     */
    public function showResetForm(): void
    {
        if ($this->redirectIfAuthenticated()) {
            return;
        }

        $token = (string) ($this->app->request()->query->token ?? '');
        $validation = $this->service->validateToken($token);

        $this->app->render('auth/reset_password', [
            'token_valid' => $validation['valid'],
            'token' => $validation['valid'] ? $token : '',
            'token_error' => $validation['error'],
            'csrf_token' => Csrf::token($this->session),
        ]);
    }

    /**
     * Traite la réinitialisation du mot de passe avec un jeton à usage unique.
     */
    public function handleResetForm(): void
    {
        if ($this->redirectIfAuthenticated()) {
            return;
        }

        $data = $this->app->request()->data;
        $token = (string) ($data->token ?? '');
        $password = (string) ($data->password ?? '');
        $passwordConfirmation = (string) ($data->password_confirmation ?? '');
        $csrfToken = is_string($data->csrf_token ?? null)
            ? $data->csrf_token
            : null;

        $resetPath = $this->path('reset-password');
        if ($token !== '') {
            $resetPath .= '?token=' . urlencode($token);
        }

        if (!Csrf::verify($csrfToken, $this->session)) {
            $this->flash->error('Votre session a expiré. Veuillez réessayer.');
            $this->app->redirect($resetPath);

            return;
        }

        $result = $this->service->resetPassword($token, [
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ]);

        if (!$result['token_valid']) {
            $this->flash->error(
                $result['errors']['general'] ?? PasswordResetService::INVALID_TOKEN_MESSAGE
            );
            $this->app->redirect($resetPath);

            return;
        }

        if (!$result['success']) {
            $this->flash->setErrors($result['errors']);
            $this->flash->error('Veuillez corriger les erreurs du formulaire.');
            $this->app->redirect($resetPath);

            return;
        }

        $this->flash->success(
            'Votre mot de passe a été réinitialisé avec succès. Vous pouvez maintenant vous connecter.'
        );
        $this->app->redirect($this->path('login'));
    }

    /**
     * Affiche la boîte mail simulée en mode développement/debug uniquement.
     */
    public function showSimulatedInbox(): void
    {
        if (!$this->config->isDebug()) {
            $this->app->halt(404, 'Page introuvable.');

            return;
        }

        $emails = $this->simulatedMailer !== null
            ? $this->simulatedMailer->readInbox()
            : [];

        $this->app->render('auth/simulated_inbox', [
            'emails' => $emails,
            'csrf_token' => Csrf::token($this->session),
        ]);
    }

    /**
     * Vide la boîte mail simulée en mode développement/debug uniquement.
     */
    public function clearSimulatedInbox(): void
    {
        if (!$this->config->isDebug()) {
            $this->app->halt(404, 'Page introuvable.');

            return;
        }

        $csrfToken = is_string($this->app->request()->data->csrf_token ?? null)
            ? $this->app->request()->data->csrf_token
            : null;

        if (!Csrf::verify($csrfToken, $this->session)) {
            $this->flash->error('Votre session a expiré. Veuillez réessayer.');
            $this->app->redirect($this->path('dev/emails'));

            return;
        }

        if ($this->simulatedMailer !== null) {
            $this->simulatedMailer->clearInbox();
        }

        $this->flash->success('La boîte mail simulée a été vidée.');
        $this->app->redirect($this->path('dev/emails'));
    }

    private function redirectIfAuthenticated(): bool
    {
        if ($this->session->get('user_id')) {
            $this->app->redirect($this->path('dashboard'));

            return true;
        }

        return false;
    }

    private function path(string $suffix): string
    {
        return $this->config->baseUrl() . ltrim($suffix, '/');
    }

    private function buildResetBaseUrl(): string
    {
        $configuredAppUrl = trim((string) $this->config->get('app.url', ''));
        if ($configuredAppUrl !== '') {
            return rtrim($configuredAppUrl, '/') . $this->path('reset-password');
        }

        $request = $this->app->request();
        $scheme = strtolower(trim((string) ($request->scheme ?? 'http')));
        if ($scheme !== 'http' && $scheme !== 'https') {
            $scheme = 'http';
        }

        $host = trim((string) ($request->host ?? ''));
        if ($host !== '' && preg_match('/^[a-zA-Z0-9.-]+(:\d{1,5})?$/', $host) === 1) {
            return $scheme . '://' . $host . $this->path('reset-password');
        }

        return $this->path('reset-password');
    }
}

<?php

namespace App\Controller;

use App\Service\ProfilService;
use flight\Engine;
use flight\Session;

class ProfilController
{
    private Engine $app;
    private ProfilService $service;
    private Session $session;

    public function __construct(Engine $app, ProfilService $service, Session $session)
    {
        $this->app = $app;
        $this->service = $service;
        $this->session = $session;
    }

    public function index(): void
    {
        $userId = $this->currentUserId();
        if ($userId === null) {
            return;
        }

        $this->renderIndex($userId);
    }

    public function edit(): void
    {
        $userId = $this->currentUserId();
        if ($userId === null) {
            return;
        }

        $profil = $this->loadProfil($userId);

        $this->app->render('profils/edit', [
            'title' => 'Modifier mon profil',
            'profil' => $profil,
            'values' => [
                'first_name' => $profil['first_name'],
                'last_name' => $profil['last_name'],
                'email' => $profil['email'],
            ],
            'errors' => [],
        ]);
    }

    public function updateProfil(): void
    {
        $userId = $this->currentUserId();
        if ($userId === null) {
            return;
        }

        $request = $this->app->request()->data;

        // Liste blanche explicite : aucun champ "rôle" n'est lu depuis la requête.
        $result = $this->service->updateProfil($userId, [
            'first_name' => (string) ($request->first_name ?? ''),
            'last_name' => (string) ($request->last_name ?? ''),
            'email' => (string) ($request->email ?? ''),
        ]);

        if (!$result['success']) {
            $this->app->render('profils/edit', [
                'title' => 'Modifier mon profil',
                'profil' => $this->loadProfil($userId),
                'values' => $result['values'],
                'errors' => $result['errors'],
            ]);

            return;
        }

        $this->renderIndex($userId, 'Profil mis à jour avec succès.');
    }

    public function editPassword(): void
    {
        $userId = $this->currentUserId();
        if ($userId === null) {
            return;
        }

        $this->app->render('profils/edit-password', [
            'title' => 'Changer le mot de passe',
            'errors' => [],
        ]);
    }

    public function changePassword(): void
    {
        $userId = $this->currentUserId();
        if ($userId === null) {
            return;
        }

        $request = $this->app->request()->data;

        $result = $this->service->changePassword($userId, [
            'current_password' => (string) ($request->current_password ?? ''),
            'new_password' => (string) ($request->new_password ?? ''),
            'confirm_new_password' => (string) ($request->confirm_new_password ?? ''),
        ]);

        if (!$result['success']) {
            $this->app->render('profils/edit-password', [
                'title' => 'Changer le mot de passe',
                'errors' => $result['errors'],
            ]);

            return;
        }

        $this->renderIndex($userId, 'Mot de passe modifié avec succès.');
    }

    /**
     * L'identifiant vient exclusivement de la session (jamais du formulaire).
     */
    private function currentUserId(): ?int
    {
        $userId = $this->session->get('user_id');

        if (!$userId) {
            $this->app->redirect('/login');

            return null;
        }

        return (int) $userId;
    }

    private function loadProfil(int $userId): array
    {
        $profil = $this->service->getProfil($userId);

        if ($profil === null) {
            $this->app->halt(404, 'Profil introuvable.');
        }

        return $profil;
    }

    private function renderIndex(int $userId, ?string $success = null): void
    {
        $this->app->render('profils/index', [
            'title' => 'Mon profil',
            'profil' => $this->loadProfil($userId),
            'success' => $success,
        ]);
    }
}

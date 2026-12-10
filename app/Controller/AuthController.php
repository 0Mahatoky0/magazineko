<?php

namespace App\Controller;

use App\Service\AuthService;
use App\Service\Csrf;
use App\Service\Flash;
use App\Service\ValidationException;
use Exception;
use Flight;

class AuthController
{
    private AuthService $authService;
    private Flash $flash;

    public function __construct(Flash $flash)
    {
        $this->flash = $flash;
        $this->authService = new AuthService(Flight::db(), $this->flash);
    }

    /**
     * Affiche la page de connexion.
     */
    public function login()
    {
        if (Flight::session()->get('user_id')) {
            Flight::redirect('/dashboard');
            return;
        }

        Flight::render('auth/login.twig', [
            'csrf_token' => Csrf::token(),
        ]);
    }

    /**
     * Traite la connexion.
     */
    public function authenticate()
    {
        $identifier = $_POST['identifier'] ?? '';

        if (!Csrf::verify($_POST['csrf_token'] ?? null)) {
            $this->flash->error(
                'Votre session a expiré. Veuillez réessayer.'
            );

            $this->flash->setOld([
                'identifier' => $identifier,
            ]);

            Flight::redirect('/login');
            return;
        }

        $password = $_POST['password'] ?? '';

        try {
            $user = $this->authService->login(
                $identifier,
                $password
            );

            $session = Flight::session();

            // Renouvellement de l'identifiant de session.
            $session->regenerate(true);

            $session->set('user_id', (int) $user->id);
            $session->set('username', $user->username);
            $session->set('role_id', (int) $user->role_id);

            Flight::redirect('/dashboard');
            return;
        } catch (Exception $e) {
            $this->flash->setOld([
                'identifier' => $identifier,
            ]);

            Flight::redirect('/login');
            return;
        }
    }

    /**
     * Affiche la page d'inscription.
     */
    public function register()
    {
        if (Flight::session()->get('user_id')) {
            Flight::redirect('/dashboard');
            return;
        }

        Flight::render('auth/register.twig', [
            'csrf_token' => Csrf::token(),
        ]);
    }

    /**
     * Traite l'inscription.
     */
    public function store()
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? null)) {
            $this->flash->error(
                'Votre session a expiré. Veuillez réessayer.'
            );

            $this->flash->setOld($this->getRegisterOldValues());

            Flight::redirect('/register');
            return;
        }

        try {
            $this->authService->register($_POST);

            Flight::redirect('/login');
            return;
        } catch (ValidationException $e) {
            Flight::redirect('/register');
            return;
        } catch (Exception $e) {
            Flight::redirect('/register');
            return;
        }
    }

    /**
     * Déconnecte l'utilisateur.
     */
    public function logout()
    {
        $session = Flight::session();

        $session->clear();
        $session->regenerate(true);

        $this->flash->success('Vous avez été déconnecté.');

        Flight::redirect('/login');
        return;
    }

    /**
     * Récupère les anciennes valeurs du formulaire d'inscription.
     */
    private function getRegisterOldValues(): array
    {
        return [
            'first_name' => $_POST['first_name'] ?? '',
            'last_name' => $_POST['last_name'] ?? '',
            'username' => $_POST['username'] ?? '',
            'email' => $_POST['email'] ?? '',
            'password' => $_POST['password'] ?? '',
            'password_confirmation' => $_POST['password_confirmation'] ?? '',
        ];
    }
}
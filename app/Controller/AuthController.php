<?php

namespace App\Controller;

use App\Service\AuthService;
use Flight;
use Exception;

class AuthController
{
    private AuthService $authService;

    public function __construct()
    {
        $this->authService = new AuthService(Flight::db());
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
            'csrf_token' => $this->generateCsrfToken(),
            'error' => null,
            'old' => []
        ]);
    }

    /**
     * Traite la connexion.
     */
    public function authenticate()
    {
        if (!$this->verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            $this->renderLogin(
                'Votre session a expiré. Veuillez réessayer.',
                ['identifier' => $_POST['identifier'] ?? '']
            );
            return;
        }

        $identifier = $_POST['identifier'] ?? '';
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
            $this->renderLogin(
                $e->getMessage(),
                ['identifier' => $identifier]
            );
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
            'csrf_token' => $this->generateCsrfToken(),
            'error' => null,
            'old' => []
        ]);
    }

    /**
     * Traite l'inscription.
     */
    public function store()
    {
        if (!$this->verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            $this->renderRegister(
                'Votre session a expiré. Veuillez réessayer.',
                $this->getRegisterOldValues()
            );
            return;
        }

        try {
            $this->authService->register($_POST);

            // Redirection après inscription réussie.
            Flight::redirect('/login');
            return;
        } catch (Exception $e) {
            $this->renderRegister(
                $e->getMessage(),
                $this->getRegisterOldValues()
            );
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

        Flight::redirect('/login');
        return;
    }

    /**
     * Affiche la vue de connexion avec une erreur.
     */
    private function renderLogin($error, $old = [])
    {
        Flight::render('auth/login.twig', [
            'csrf_token' => $this->generateCsrfToken(),
            'error' => $error,
            'old' => $old
        ]);
    }

    /**
     * Affiche la vue d'inscription avec une erreur.
     */
    private function renderRegister($error, $old = [])
    {
        Flight::render('auth/register.twig', [
            'csrf_token' => $this->generateCsrfToken(),
            'error' => $error,
            'old' => $old
        ]);
    }

    /**
     * Récupère les valeurs du formulaire d'inscription.
     */
    private function getRegisterOldValues()
    {
        return [
            'first_name' => $_POST['first_name'] ?? '',
            'last_name' => $_POST['last_name'] ?? '',
            'username' => $_POST['username'] ?? '',
            'email' => $_POST['email'] ?? ''
        ];
    }

    /**
     * Génère un token CSRF.
     */
    private function generateCsrfToken()
    {
        $session = Flight::session();

        $token = $session->get('csrf_token');

        if (!$token) {
            $token = bin2hex(random_bytes(32));
            $session->set('csrf_token', $token);
        }

        return $token;
    }

    /**
     * Vérifie le token CSRF.
     */
    private function verifyCsrfToken($token)
    {
        $sessionToken = Flight::session()->get('csrf_token');

        return is_string($token)
            && is_string($sessionToken)
            && hash_equals($sessionToken, $token);
    }
}

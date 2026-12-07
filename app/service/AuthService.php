<?php

namespace App\Service;

use App\Model\User;
use PDO;
use Exception;

class AuthService
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Authentifie un utilisateur avec son username ou son email.
     */
    public function login(string $identifier, string $password)
    {
        $identifier = trim($identifier);

        if ($identifier === '' || $password === '') {
            throw new Exception('Veuillez remplir tous les champs.');
        }

        $query = $this->db->prepare(
            'SELECT *
             FROM user
             WHERE username = :username
                OR email = :email
             LIMIT 1'
        );

        $query->execute([
            'username' => $identifier,
            'email' => $identifier
        ]);

        $userData = $query->fetch(PDO::FETCH_ASSOC);

        if (!$userData || !password_verify($password, $userData['password_hash'])) {
            throw new Exception('Identifiant ou mot de passe incorrect.');
        }

        if (!(int) $userData['is_active']) {
            throw new Exception('Ce compte est désactivé.');
        }

        // Retourner un objet User pour rester compatible
        // avec le contrôleur qui utilise $user->id, etc.
        $user = new User($this->db);

        foreach ($userData as $key => $value) {
            $user->$key = $value;
        }

        return $user;
    }

    /**
     * Crée un nouvel utilisateur.
     */
    public function register(array $data)
    {
        $firstName = trim($data['first_name'] ?? '');
        $lastName = trim($data['last_name'] ?? '');
        $username = trim($data['username'] ?? '');
        $email = trim($data['email'] ?? '');
        $password = $data['password'] ?? '';
        $confirmation = $data['password_confirmation'] ?? '';

        // Validation des champs obligatoires.
        if (
            $firstName === '' ||
            $lastName === '' ||
            $username === '' ||
            $email === '' ||
            $password === ''
        ) {
            throw new Exception('Tous les champs sont obligatoires.');
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Adresse email invalide.');
        }

        if (strlen($username) < 3) {
            throw new Exception(
                'Le nom d’utilisateur doit contenir au moins 3 caractères.'
            );
        }

        if (strlen($password) < 8) {
            throw new Exception(
                'Le mot de passe doit contenir au moins 8 caractères.'
            );
        }

        if ($password !== $confirmation) {
            throw new Exception('Les mots de passe ne correspondent pas.');
        }

        // Vérifier l'unicité du nom d'utilisateur.
        $usernameQuery = $this->db->prepare(
            'SELECT 1
             FROM user
             WHERE username = :username
             LIMIT 1'
        );

        $usernameQuery->execute([
            'username' => $username
        ]);

        if ($usernameQuery->fetchColumn() !== false) {
            throw new Exception('Ce nom d’utilisateur est déjà utilisé.');
        }

        // Vérifier l'unicité de l'adresse email.
        $emailQuery = $this->db->prepare(
            'SELECT 1
             FROM user
             WHERE email = :email
             LIMIT 1'
        );

        $emailQuery->execute([
            'email' => $email
        ]);

        if ($emailQuery->fetchColumn() !== false) {
            throw new Exception('Cette adresse email est déjà utilisée.');
        }

        // Récupérer le rôle USER.
        $roleQuery = $this->db->prepare(
            'SELECT id
             FROM role
             WHERE name = :name
             LIMIT 1'
        );

        $roleQuery->execute([
            'name' => 'USER'
        ]);

        $roleId = $roleQuery->fetchColumn();

        if ($roleId === false) {
            throw new Exception('Le rôle USER est introuvable.');
        }

        // Création du compte.
        $passwordHash = password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        if ($passwordHash === false) {
            throw new Exception(
                'Impossible de sécuriser le mot de passe.'
            );
        }

        $now = date('Y-m-d H:i:s');

        $insert = $this->db->prepare(
            'INSERT INTO user (
                role_id,
                first_name,
                last_name,
                username,
                email,
                password_hash,
                is_active,
                created_at,
                updated_at
            ) VALUES (
                :role_id,
                :first_name,
                :last_name,
                :username,
                :email,
                :password_hash,
                :is_active,
                :created_at,
                :updated_at
            )'
        );

        try {
            $insert->execute([
                'role_id' => (int) $roleId,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'username' => $username,
                'email' => $email,
                'password_hash' => $passwordHash,
                'is_active' => 1,
                'created_at' => $now,
                'updated_at' => $now
            ]);
        } catch (\PDOException $e) {
            // Gestion des contraintes UNIQUE en cas de requêtes simultanées.
            if (strpos($e->getMessage(), 'UNIQUE constraint failed') !== false) {
                throw new Exception(
                    'Ce nom d’utilisateur ou cette adresse email est déjà utilisé.'
                );
            }

            throw $e;
        }

        return (int) $this->db->lastInsertId();
    }
}

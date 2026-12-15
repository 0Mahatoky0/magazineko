<?php

namespace App\Service;

use App\Model\User;
use App\Model\AuditLog;
use Exception;
use PDO;
use PDOException;

class AuthService
{
    private PDO $db;
    private ?Flash $flash;
    private AuditLog $auditModel;

    public function __construct(PDO $db, ?Flash $flash = null)
    {
        $this->db = $db;
        $this->flash = $flash;
        $this->auditModel = new AuditLog($db);
    }

    /**
     * Authentifie un utilisateur avec son username ou son email.
     */
    /**
     * Authentifie un utilisateur avec son username ou son email.
     *
     * @param string $identifier L'identifiant de l'utilisateur (username ou email).
     * @param string $password Le mot de passe de l'utilisateur.
     * @return User L'utilisateur authentifié.
     * @throws ValidationException
     * @throws Exception
     */
    public function login(string $identifier, string $password): User
    {
        $validator = (new Validator([
            'identifier' => $identifier,
            'password' => $password,
        ], $this->db))
            ->required('identifier', 'L’identifiant')
            ->required('password', 'Le mot de passe');

        if ($validator->fails()) {

            $errors = $validator->errors();
            $this->flash?->setErrors($errors);
            $this->flash?->setOld(['identifier' => $identifier]);
            $this->flash?->error('Veuillez remplir tous les champs.');

            throw new ValidationException($errors);
        }

        $identifier = trim($identifier);

        $query = $this->db->prepare(
            'SELECT *
             FROM user
             WHERE username = :username
                OR email = :email
             LIMIT 1'
        );

        $query->execute([
            'username' => $identifier,
            'email' => $identifier,
        ]);

        $userData = $query->fetch(PDO::FETCH_ASSOC);

        if (!$userData || !password_verify($password, $userData['password_hash'])) {
            $message = 'Identifiant ou mot de passe incorrect.';
            $this->flash?->error($message);
            $this->auditModel->save([
                'user_id' => null,
                'action' => 'login_failed',
                'table_name' => 'user',
                'record_id' => null,
            ]);
            throw new Exception($message);
        }

        if (!(int) $userData['is_active']) {
            $message = 'Ce compte est désactivé.';
            $this->flash?->error($message);
            throw new Exception($message);
        }

        $user = new User($this->db);

        foreach ($userData as $key => $value) {
            $user->$key = $value;
        }

        $this->flash?->success('Connexion réussie.');

        return $user;
    }

    /**
     * Crée un nouvel utilisateur après validation complète.
     *
     * @throws ValidationException
     * @throws Exception
     */
    public function register(array $data): int
    {
        $validator = (new Validator($data, $this->db))
            ->required('first_name', 'Le prénom')
            ->max('first_name', 100, 'Le prénom')
            ->required('last_name', 'Le nom')
            ->max('last_name', 100, 'Le nom')
            ->required('username', 'Le nom d’utilisateur')
            ->min('username', 3, 'Le nom d’utilisateur')
            ->max('username', 50, 'Le nom d’utilisateur')
            ->unique('user', 'username', 'username', 'Ce nom d’utilisateur')
            ->required('email', 'L’adresse email')
            ->email('email', 'L’adresse email')
            ->max('email', 150, 'L’adresse email')
            ->unique('user', 'email', 'email', 'Cette adresse email')
            ->required('password', 'Le mot de passe')
            ->min('password', 8, 'Le mot de passe')
            ->required('password_confirmation', 'La confirmation du mot de passe')
            ->same('password_confirmation', 'password', 'La confirmation du mot de passe');

        if ($validator->fails()) {
            $errors = $validator->errors();
            $this->flash?->setErrors($errors);
            $this->flash?->setOld($data);
            $this->flash?->error('Veuillez corriger les erreurs du formulaire.');

            throw new ValidationException($errors);
        }

        $firstName = trim((string) $data['first_name']);
        $lastName = trim((string) $data['last_name']);
        $username = trim((string) $data['username']);
        $email = trim((string) $data['email']);
        $password = (string) $data['password'];

        // Récupérer le rôle USER.
        $roleQuery = $this->db->prepare(
            'SELECT id
             FROM role
             WHERE name = :name
             LIMIT 1'
        );

        $roleQuery->execute([
            'name' => 'USER',
        ]);

        $roleId = $roleQuery->fetchColumn();

        if ($roleId === false) {
            $message = 'Le rôle USER est introuvable.';
            $this->flash?->setOld($data);
            $this->flash?->error($message);
            throw new Exception($message);
        }

        // Création du compte.
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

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
                'role_id' => (int) 1,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'username' => $username,
                'email' => $email,
                'password_hash' => $passwordHash,
                'is_active' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (PDOException $e) {
            $message = $e->getMessage();
            if (
                $e->getCode() === '23000'
                || stripos($message, 'UNIQUE constraint failed') !== false
                || stripos($message, 'Duplicate entry') !== false
            ) {
                $friendlyError = 'Ce nom d’utilisateur ou cette adresse email est déjà utilisé.';
                $this->flash?->setOld($data);
                $this->flash?->error($friendlyError);
                throw new Exception($friendlyError);
            }

            throw $e;
        }

        $this->flash?->success('Compte créé avec succès.');

        return (int) $this->db->lastInsertId();
    }
}

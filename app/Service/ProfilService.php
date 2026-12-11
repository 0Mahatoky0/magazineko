<?php

namespace App\Service;

use App\Repository\ProfilRepository;

class ProfilService
{
    private const PASSWORD_MIN_LENGTH = 8;
    private const NAME_MAX_LENGTH = 100;

    private ProfilRepository $repository;

    public function __construct(ProfilRepository $repository)
    {
        $this->repository = $repository;
    }

    public function getProfil(int $userId): ?array
    {
        return $this->repository->findById($userId);
    }

    /**
     * Seuls first_name, last_name et email sont lus dans $data :
     * toute autre clé (role_id, role, is_active...) est ignorée.
     *
     * @return array{success: bool, errors: array<string,string>, values: array<string,string>}
     */
    public function updateProfil(int $userId, array $data): array
    {
        $values = [
            'first_name' => trim((string) ($data['first_name'] ?? '')),
            'last_name' => trim((string) ($data['last_name'] ?? '')),
            'email' => strtolower(trim((string) ($data['email'] ?? ''))),
        ];

        $errors = [];

        if ($values['first_name'] === '') {
            $errors['first_name'] = 'Le prénom est obligatoire.';
        } elseif (mb_strlen($values['first_name']) > self::NAME_MAX_LENGTH) {
            $errors['first_name'] = 'Le prénom est trop long.';
        }

        if ($values['last_name'] === '') {
            $errors['last_name'] = 'Le nom est obligatoire.';
        } elseif (mb_strlen($values['last_name']) > self::NAME_MAX_LENGTH) {
            $errors['last_name'] = 'Le nom est trop long.';
        }

        if ($values['email'] === '') {
            $errors['email'] = "L'email est obligatoire.";
        } elseif (!filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = "Le format de l'email est invalide.";
        } elseif ($this->repository->emailExistsForOtherUser($values['email'], $userId)) {
            $errors['email'] = 'Cet email est déjà utilisé.';
        }

        if ($errors !== []) {
            return ['success' => false, 'errors' => $errors, 'values' => $values];
        }

        $this->repository->updateProfil($userId, $values);

        return ['success' => true, 'errors' => [], 'values' => $values];
    }

    /**
     * Clés attendues dans $data :
     * current_password, new_password, confirm_new_password.
     *
     * @return array{success: bool, errors: array<string,string>}
     */
    public function changePassword(int $userId, array $data): array
    {
        $current = (string) ($data['current_password'] ?? '');
        $new = (string) ($data['new_password'] ?? '');
        $confirm = (string) ($data['confirm_new_password'] ?? '');

        $currentHash = $this->repository->findPasswordHash($userId);

        if ($currentHash === null) {
            return ['success' => false, 'errors' => ['general' => 'Utilisateur introuvable.']];
        }

        if (!password_verify($current, $currentHash)) {
            return [
                'success' => false,
                'errors' => ['current_password' => 'Mot de passe actuel incorrect.'],
            ];
        }

        $errors = [];

        if (mb_strlen($new) < self::PASSWORD_MIN_LENGTH) {
            $errors['new_password'] = sprintf(
                'Le nouveau mot de passe doit contenir au moins %d caractères.',
                self::PASSWORD_MIN_LENGTH
            );
        } elseif ($new === $current) {
            $errors['new_password'] = "Le nouveau mot de passe doit être différent de l'actuel.";
        }

        if ($new !== $confirm) {
            $errors['confirm_new_password'] = 'La confirmation ne correspond pas.';
        }

        if ($errors !== []) {
            return ['success' => false, 'errors' => $errors];
        }

        $newHash = password_hash($new, PASSWORD_DEFAULT);

        // Historique (ancien hash) + nouveau hash : tout ou rien.
        $this->repository->transaction(function () use ($userId, $currentHash, $newHash): void {
            $this->repository->saveInHistoryPassword($userId, $currentHash);
            $this->repository->changePassword($userId, $newHash);
        });

        return ['success' => true, 'errors' => []];
    }
}

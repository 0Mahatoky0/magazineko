<?php

namespace App\Service;

use App\Model\Customer;
use InvalidArgumentException;
use PDO;
use PDOException;

class CustomerService
{
    public const SORTABLE_COLUMNS = [
        'customer_code',
        'last_name',
        'first_name',
        'phone',
        'email',
    ];

    private Customer $customerModel;
    private ListService $listService;
    private ?PDO $db;
    private ?Flash $flash;

    public function __construct(
        Customer $customerModel,
        ListService $listService,
        ?PDO $db = null,
        ?Flash $flash = null
    ) {
        $this->customerModel = $customerModel;
        $this->listService = $listService;
        $this->db = $db;
        $this->flash = $flash;
    }

    /**
     * Recherche des clients avec pagination.
     *
     * @return array{data: array<int, array<string, mixed>>, total: int, page: int, per_page: int, last_page: int}
     */
    public function searchCustomers(
        string $term = '',
        int $page = 1,
        int $perPage = 10,
        ?string $orderBy = null,
        string $direction = 'ASC'
    ): array {
        if (!in_array($orderBy, self::SORTABLE_COLUMNS, true)) {
            $orderBy = 'last_name';
        }

        return $this->listService->search(
            'customer',
            [
                'customer_code',
                'first_name',
                'last_name',
                'phone',
                'email',
                'address',
            ],
            $term,
            $page,
            $perPage,
            $orderBy,
            $direction
        );
    }

    public function deleteDefinitive(int $id): bool
    {
        if ($id <= 0) {
            throw new InvalidArgumentException(
                'Identifiant client invalide.'
            );
        }

        if (!$this->customerModel->findById($id)) {
            throw new InvalidArgumentException(
                'Ce client n’existe pas.'
            );
        }

        return $this->customerModel->deleteDefinitve($id);
    }

    /**
     * Récupère tous les clients.
     */
    public function getAllCustomers(): array
    {
        return $this->customerModel->findAll();
    }

    /**
     * Récupère un client par son identifiant.
     */
    public function getCustomerById(int $id): ?array
    {
        if ($id <= 0) {
            throw new InvalidArgumentException(
                'Identifiant client invalide.'
            );
        }

        return $this->customerModel->findById($id);
    }

    /**
     * Crée un nouveau client.
     *
     * @throws ValidationException
     * @throws InvalidArgumentException
     */
    public function createCustomer(array $data): int
    {
        $cleanData = $this->validateAndNormalize($data);
        $cleanData['customer_code'] = $this->generateCustomerCode();

        try {
            $id = $this->customerModel->create($cleanData);
            $this->flash?->success('Client ajouté avec succès.');

            return $id;
        } catch (PDOException $e) {
            $message = $e->getMessage();
            if (
                $e->getCode() === '23000'
                || stripos($message, 'UNIQUE constraint failed') !== false
                || stripos($message, 'Duplicate entry') !== false
            ) {
                $friendly = 'Un client avec cet email ou ce code existe déjà.';
                $this->flash?->setOld($data);
                $this->flash?->error($friendly);

                throw new InvalidArgumentException($friendly);
            }

            throw $e;
        }
    }

    /**
     * Modifie un client existant.
     *
     * @throws ValidationException
     * @throws InvalidArgumentException
     */
    public function updateCustomer(int $id, array $data): bool
    {
        if ($id <= 0) {
            $message = 'Identifiant client invalide.';
            $this->flash?->error($message);

            throw new InvalidArgumentException($message);
        }

        if (!$this->customerModel->findById($id)) {
            $message = 'Ce client n’existe pas.';
            $this->flash?->error($message);

            throw new InvalidArgumentException($message);
        }

        $cleanData = $this->validateAndNormalize($data, $id);

        try {
            $updated = $this->customerModel->update($id, $cleanData);
            if ($updated) {
                $this->flash?->success('Client mis à jour avec succès.');
            }

            return $updated;
        } catch (PDOException $e) {
            $message = $e->getMessage();
            if (
                $e->getCode() === '23000'
                || stripos($message, 'UNIQUE constraint failed') !== false
                || stripos($message, 'Duplicate entry') !== false
            ) {
                $friendly = 'Un autre client utilise déjà cet email.';
                $this->flash?->setOld($data);
                $this->flash?->error($friendly);

                throw new InvalidArgumentException($friendly);
            }

            throw $e;
        }
    }

    /**
     * Supprime un client.
     */
    public function deleteCustomer(int $id): bool
    {
        if ($id <= 0) {
            $message = 'Identifiant client invalide.';
            $this->flash?->error($message);

            throw new InvalidArgumentException($message);
        }

        if (!$this->customerModel->findById($id)) {
            $message = 'Ce client n’existe pas.';
            $this->flash?->error($message);

            throw new InvalidArgumentException($message);
        }

        try {
            $deleted = $this->customerModel->delete($id);
            if ($deleted) {
                $this->flash?->success('Client supprimé avec succès.');
            }

            return $deleted;
        } catch (PDOException $e) {
            $message = $e->getMessage();
            if (
                $e->getCode() === '23000'
                || stripos($message, 'FOREIGN KEY constraint failed') !== false
                || stripos($message, 'Cannot delete or update a parent row') !== false
            ) {
                $friendly = 'Ce client ne peut pas être supprimé car il est associé à une commande.';
                $this->flash?->error($friendly);

                throw new InvalidArgumentException($friendly);
            }

            throw $e;
        }
    }

    /**
     * Valide et normalise les données du formulaire.
     *
     * @throws ValidationException
     */
    private function validateAndNormalize(array $data, ?int $ignoreId = null): array
    {
        $validator = (new Validator($data, $this->db))
            ->required('first_name', 'Le prénom')
            ->min('first_name', 2, 'Le prénom')
            ->max('first_name', 100, 'Le prénom')
            ->required('last_name', 'Le nom')
            ->min('last_name', 2, 'Le nom')
            ->max('last_name', 100, 'Le nom')
            ->max('phone', 30, 'Le téléphone')
            ->max('email', 150, 'L’adresse email')
            ->email('email', 'L’adresse email')
            ->max('address', 255, 'L’adresse');

        if ($this->db !== null) {
            $validator->unique('customer', 'email', 'email', 'Cette adresse email', $ignoreId);
        }

        if ($validator->fails()) {
            $errors = $validator->errors();
            $this->flash?->setErrors($errors);
            $this->flash?->setOld($data);
            $this->flash?->error('Veuillez corriger les erreurs du formulaire.');

            throw new ValidationException($errors);
        }

        return [
            'first_name' => trim((string) $data['first_name']),
            'last_name' => trim((string) $data['last_name']),
            'phone' => trim((string) ($data['phone'] ?? '')),
            'email' => trim((string) ($data['email'] ?? '')),
            'address' => trim((string) ($data['address'] ?? '')),
        ];
    }

    /**
     * Génère le prochain code client.
     */
    private function generateCustomerCode(): string
    {
        $customers = $this->customerModel->findAll();

        $lastNumber = 0;

        foreach ($customers as $customer) {
            if (preg_match('/^CLI-(\d+)$/', (string) ($customer['customer_code'] ?? ''), $matches)) {
                $number = (int) $matches[1];

                if ($number > $lastNumber) {
                    $lastNumber = $number;
                }
            }
        }

        return sprintf('CLI-%05d', $lastNumber + 1);
    }
}
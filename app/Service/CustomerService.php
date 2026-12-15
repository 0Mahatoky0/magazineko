<?php

namespace App\Service;

use App\Model\AuditLog;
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
    private AuditLog $auditModel;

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
        if ($db !== null) {
            $this->auditModel = new AuditLog($db);
        }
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

        return $this->listService->searchWithFilter(
            'customer',
            [
                'customer_code',
                'first_name',
                'last_name',
                'phone',
                'email',
                'address',
            ],
            [
                [
                    'column' => 'delete_at',
                    'operator' => 'IS NULL',
                ],
            ],
            $term,
            $page,
            $perPage,
            $orderBy,
            $direction
        );
    }

    /**
     * Recherche les clients supprimés logiquement (corbeille administrateur).
     *
     * @return array{data: array<int, array<string, mixed>>, total: int, page: int, per_page: int, last_page: int}
     */
    public function searchDeletedCustomers(
        string $term = '',
        int $page = 1,
        int $perPage = 10,
        ?string $orderBy = null,
        string $direction = 'ASC'
    ): array {
        if (!in_array($orderBy, self::SORTABLE_COLUMNS, true)) {
            $orderBy = 'last_name';
        }

        return $this->listService->searchWithFilter(
            'customer',
            [
                'customer_code',
                'first_name',
                'last_name',
                'phone',
                'email',
                'address',
            ],
            [
                [
                    'column' => 'delete_at',
                    'operator' => 'IS NOT NULL',
                ],
            ],
            $term,
            $page,
            $perPage,
            $orderBy,
            $direction
        );
    }

    /**
     * Supprime définitivement un client (action réservée à l’administrateur).
     */
    public function deleteDefinitive(int $id): bool
    {
        if ($id <= 0) {
            $message = 'Identifiant client invalide.';
            $this->flash?->error($message);

            throw new InvalidArgumentException($message);
        }

        if (!$this->customerModel->findById($id, true)) {
            $message = 'Ce client n’existe pas.';
            $this->flash?->error($message);

            throw new InvalidArgumentException($message);
        }

        if ($this->customerModel->hasOrders($id)) {
            $friendly = 'Ce client ne peut pas être supprimé définitivement car il est associé à une ou plusieurs commandes.';
            $this->flash?->error($friendly);

            throw new InvalidArgumentException($friendly);
        }

        try {
            $deleted = $this->customerModel->deleteDefinitve($id);
            if ($deleted) {
                $this->flash?->success('Client supprimé définitivement avec succès.');
                $this->auditModel->save([
                    'user_id' => null,
                    'action' => 'delete_definitive',
                    'table_name' => 'customer',
                    'record_id' => $id,
                ]);
            }

            return $deleted;
        } catch (PDOException $e) {
            $message = $e->getMessage();
            if (
                $e->getCode() === '23000'
                || stripos($message, 'FOREIGN KEY constraint failed') !== false
                || stripos($message, 'Cannot delete or update a parent row') !== false
            ) {
                $friendly = 'Ce client ne peut pas être supprimé définitivement car il est associé à une ou plusieurs commandes.';
                $this->flash?->error($friendly);

                throw new InvalidArgumentException($friendly);
            }

            throw $e;
        }
    }

    /**
     * Restaure un client supprimé logiquement.
     */
    public function restoreCustomer(int $id): bool
    {
        if ($id <= 0) {
            $message = 'Identifiant client invalide.';
            $this->flash?->error($message);

            throw new InvalidArgumentException($message);
        }

        $customer = $this->customerModel->findById($id, true);
        if (!$customer || empty($customer['delete_at'])) {
            $message = 'Ce client n’est pas dans la corbeille.';
            $this->flash?->error($message);

            throw new InvalidArgumentException($message);
        }

        $restored = $this->customerModel->restore($id);
        if ($restored) {
            $this->flash?->success('Client restauré avec succès.');
        }

        return $restored;
    }

    /**
     * Récupère tous les clients actifs.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAllCustomers(): array
    {
        return $this->customerModel->findAll();
    }

    /**
     * Récupère un client par son identifiant.
     *
     * @return array<string, mixed>|null
     */
    public function getCustomerById(int $id, bool $includeDeleted = false): ?array
    {
        if ($id <= 0) {
            throw new InvalidArgumentException(
                'Identifiant client invalide.'
            );
        }

        return $this->customerModel->findById($id, $includeDeleted);
    }

    /**
     * Crée un nouveau client.
     *
     * @param array<string, mixed> $data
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
     * @param array<string, mixed> $data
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
                $this->auditModel->save([
                    'user_id' => null,
                    'action' => 'delete',
                    'table_name' => 'customer',
                    'record_id' => $id,
                ]);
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
     * @param array<string, mixed> $data
     * @return array<string, string>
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
        $customers = $this->customerModel->findAll(true);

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

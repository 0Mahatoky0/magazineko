<?php

namespace App\Service;

use App\Model\Customer;
use InvalidArgumentException;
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

    public function __construct(Customer $customerModel, ListService $listService)
    {
        $this->customerModel = $customerModel;
        $this->listService = $listService;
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
     */
    public function createCustomer(array $data): int
    {
        $data = $this->validateAndNormalize($data);

        $data['customer_code'] = $this->generateCustomerCode();

        try {
            return $this->customerModel->create($data);
        } catch (PDOException $e) {
            throw $e;
        }
    }

    /**
     * Modifie un client existant.
     */
    public function updateCustomer(int $id, array $data): bool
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

        $data = $this->validateAndNormalize($data);

        return $this->customerModel->update($id, $data);
    }

    /**
     * Supprime un client.
     */
    public function deleteCustomer(int $id): bool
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

        return $this->customerModel->delete($id);
    }

    /**
     * Valide et normalise les données du formulaire.
     */
    private function validateAndNormalize(array $data): array
    {
        $firstName = trim($data['first_name'] ?? '');
        $lastName = trim($data['last_name'] ?? '');

        $phone = trim($data['phone'] ?? '');
        $email = trim($data['email'] ?? '');
        $address = trim($data['address'] ?? '');

        if ($firstName === '') {
            throw new InvalidArgumentException(
                'Le prénom est obligatoire.'
            );
        }

        if ($lastName === '') {
            throw new InvalidArgumentException(
                'Le nom est obligatoire.'
            );
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException(
                'Adresse email invalide.'
            );
        }

        return [
            'first_name' => $firstName,
            'last_name' => $lastName,
            'phone' => $phone,
            'email' => $email,
            'address' => $address,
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
            if (preg_match('/^CLI-(\d+)$/', $customer['customer_code'], $matches)) {
                $number = (int) $matches[1];

                if ($number > $lastNumber) {
                    $lastNumber = $number;
                }
            }
        }

        return sprintf('CLI-%05d', $lastNumber + 1);
    }
}

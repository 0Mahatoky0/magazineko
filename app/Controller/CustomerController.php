<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Customer;
use App\Service\Csrf;
use App\Service\CustomerService;
use App\Service\Flash;
use App\Service\ListService;
use App\Service\ValidationException;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use InvalidArgumentException;
use PDO;
use PDOException;
use Throwable;

class CustomerController
{
    private Engine $app;
    private PDO $db;
    private Session $session;
    private Flash $flash;
    private CustomerService $customerService;

    public function __construct(
        Engine $app,
        SimplePdo $db,
        Session $session,
        Flash $flash
    ) {
        $this->app = $app;
        $this->db = $db;
        $this->session = $session;
        $this->flash = $flash;

        $customerModel = new Customer($db);
        $listService = new ListService($db);
        $this->customerService = new CustomerService(
            $customerModel,
            $listService,
            $db,
            $this->flash
        );
    }

    /**
     * Liste des clients actifs.
     */
    public function index(): void
    {
        $query = $this->app->request()->query;
        $searchValue = $query['search'] ?? '';
        $search = is_string($searchValue) ? trim($searchValue) : '';

        $requestedPage = filter_var(
            $query['page'] ?? 1,
            FILTER_VALIDATE_INT
        );
        $maxPage = intdiv(PHP_INT_MAX, 10) + 1;
        $page = $requestedPage !== false
            && $requestedPage > 0
            && $requestedPage <= $maxPage
            ? $requestedPage
            : 1;
        $perPage = 10;

        $orderByValue = $query['order_by'] ?? null;
        $orderBy = is_string($orderByValue) ? $orderByValue : null;
        if (!in_array($orderBy, CustomerService::SORTABLE_COLUMNS, true)) {
            $orderBy = null;
        }

        $directionValue = $query['direction'] ?? null;
        $direction = is_string($directionValue)
            ? strtoupper($directionValue)
            : 'ASC';
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            $direction = 'ASC';
        }

        $pagination = $this->customerService->searchCustomers(
            $search,
            $page,
            $perPage,
            $orderBy,
            $direction
        );

        if ($page > $pagination['last_page'] && $pagination['last_page'] > 0) {
            $page = $pagination['last_page'];
            $pagination = $this->customerService->searchCustomers(
                $search,
                $page,
                $perPage,
                $orderBy,
                $direction
            );
        }

        $this->app->render('customers/index', [
            'customers' => $pagination['data'],
            'pagination' => $pagination,
            'search' => $search,
            'order_by' => $orderBy ?? 'last_name',
            'order_direction' => $direction,
            'is_admin' => $this->isAdmin(),
            'csrf_token' => Csrf::token(),
        ]);
    }

    /**
     * Liste des clients supprimés logiquement (réservée à l'administrateur).
     */
    public function trash(): void
    {
        if (!$this->isAdmin()) {
            $this->app->halt(403, 'Accès interdit : permissions insuffisantes.');
            return;
        }

        $query = $this->app->request()->query;
        $searchValue = $query['search'] ?? '';
        $search = is_string($searchValue) ? trim($searchValue) : '';

        $requestedPage = filter_var(
            $query['page'] ?? 1,
            FILTER_VALIDATE_INT
        );
        $maxPage = intdiv(PHP_INT_MAX, 10) + 1;
        $page = $requestedPage !== false
            && $requestedPage > 0
            && $requestedPage <= $maxPage
            ? $requestedPage
            : 1;
        $perPage = 10;

        $pagination = $this->customerService->searchDeletedCustomers(
            $search,
            $page,
            $perPage
        );

        if ($page > $pagination['last_page'] && $pagination['last_page'] > 0) {
            $page = $pagination['last_page'];
            $pagination = $this->customerService->searchDeletedCustomers(
                $search,
                $page,
                $perPage
            );
        }

        $this->app->render('customers/trash', [
            'customers' => $pagination['data'],
            'pagination' => $pagination,
            'search' => $search,
            'csrf_token' => Csrf::token(),
        ]);
    }

    /**
     * Formulaire de création.
     */
    public function create(): void
    {
        $this->app->render('customers/create', [
            'csrf_token' => Csrf::token(),
            'errors' => [],
            'old' => [],
        ]);
    }

    /**
     * Enregistrement d'un nouveau client.
     */
    public function store(): void
    {
        $postData = $this->requestPostData();

        if (!Csrf::verify($this->extractCsrfToken($postData))) {
            $this->flash->error('Votre session a expiré. Veuillez réessayer.');
            $this->flash->setOld($this->getCustomerOldValues($postData));

            $this->app->redirect('/customers/create');
            return;
        }

        try {
            $this->customerService->createCustomer($postData);

            $this->app->redirect('/customers');
            return;
        } catch (ValidationException $e) {
            $this->app->redirect('/customers/create');
            return;
        } catch (InvalidArgumentException $e) {
            $this->app->redirect('/customers/create');
            return;
        } catch (PDOException $e) {
            error_log('[CustomerController::store] ' . $e->getMessage());
            $this->flash->setOld($this->getCustomerOldValues($postData));
            $this->flash->error('Impossible d’enregistrer ce client.');

            $this->app->redirect('/customers/create');
            return;
        }
    }

    /**
     * Détails d'un client.
     */
    public function show(int|string $id): void
    {
        $customer = $this->customerService->getCustomerById((int) $id);

        if (!$customer) {
            $this->app->halt(404, 'Client introuvable.');
            return;
        }

        $this->app->render('customers/show', [
            'customer' => $customer,
            'is_admin' => $this->isAdmin(),
            'csrf_token' => Csrf::token(),
        ]);
    }

    /**
     * Formulaire de modification.
     */
    public function edit(int|string $id): void
    {
        $customer = $this->customerService->getCustomerById((int) $id);

        if (!$customer) {
            $this->app->halt(404, 'Client introuvable.');
            return;
        }

        $this->app->render('customers/edit', [
            'customer' => $customer,
            'csrf_token' => Csrf::token(),
            'errors' => [],
        ]);
    }

    /**
     * Mise à jour d'un client.
     */
    public function update(int|string $id): void
    {
        $customerId = (int) $id;
        $postData = $this->requestPostData();

        if (!Csrf::verify($this->extractCsrfToken($postData))) {
            $this->flash->error('Votre session a expiré. Veuillez réessayer.');
            $this->flash->setOld($this->getCustomerOldValues($postData));

            $this->app->redirect('/customers/' . $customerId . '/edit');
            return;
        }

        try {
            $this->customerService->updateCustomer($customerId, $postData);

            $this->app->redirect('/customers/' . $customerId);
            return;
        } catch (ValidationException $e) {
            $this->app->redirect('/customers/' . $customerId . '/edit');
            return;
        } catch (InvalidArgumentException $e) {
            $this->app->redirect('/customers/' . $customerId . '/edit');
            return;
        } catch (PDOException $e) {
            error_log('[CustomerController::update] ' . $e->getMessage());
            $this->flash->setOld($this->getCustomerOldValues($postData));
            $this->flash->error('Impossible de modifier ce client.');

            $this->app->redirect('/customers/' . $customerId . '/edit');
            return;
        }
    }

    /**
     * Suppression logique (normale) d'un client : remplit delete_at.
     */
    public function delete(int|string $id): void
    {
        $postData = $this->requestPostData();

        if (!Csrf::verify($this->extractCsrfToken($postData))) {
            $this->flash->error('Votre session a expiré. Veuillez réessayer.');
            $this->app->redirect('/customers');
            return;
        }

        try {
            $this->customerService->deleteCustomer((int) $id);

            $this->app->redirect('/customers');
            return;
        } catch (InvalidArgumentException $e) {
            $this->flash->error($e->getMessage());
            $this->app->redirect('/customers');
            return;
        } catch (PDOException $e) {
            error_log('[CustomerController::delete] ' . $e->getMessage());
            $this->flash->error(
                'Une erreur technique est survenue lors de la suppression du client.'
            );
            $this->app->redirect('/customers');
            return;
        } catch (Throwable $e) {
            error_log('[CustomerController::delete] ' . $e->getMessage());
            $this->flash->error('Impossible de supprimer ce client.');
            $this->app->redirect('/customers');
            return;
        }
    }

    /**
     * Suppression définitive d'un client (réservée à l'administrateur).
     */
    public function forceDelete(int|string $id): void
    {
        if (!$this->isAdmin()) {
            $this->app->halt(403, 'Accès interdit : permissions insuffisantes.');
            return;
        }

        $postData = $this->requestPostData();
        $redirectTo = $this->resolveTrashOrListRedirect($postData['redirect_to'] ?? null);

        if (!Csrf::verify($this->extractCsrfToken($postData))) {
            $this->flash->error('Votre session a expiré. Veuillez réessayer.');
            $this->app->redirect($redirectTo);
            return;
        }

        try {
            $this->customerService->deleteDefinitive((int) $id);
        } catch (InvalidArgumentException $e) {
            // Message déjà ajouté en flash par CustomerService.
        } catch (PDOException $e) {
            error_log('[CustomerController::forceDelete] ' . $e->getMessage());
            $this->flash->error(
                'Une erreur technique est survenue lors de la suppression définitive du client.'
            );
        } catch (Throwable $e) {
            error_log('[CustomerController::forceDelete] ' . $e->getMessage());
            $this->flash->error('Impossible de supprimer définitivement ce client.');
        }

        $this->app->redirect($redirectTo);
    }

    /**
     * Restauration d'un client supprimé logiquement (réservée à l'administrateur).
     */
    public function restore(int|string $id): void
    {
        if (!$this->isAdmin()) {
            $this->app->halt(403, 'Accès interdit : permissions insuffisantes.');
            return;
        }

        $postData = $this->requestPostData();

        if (!Csrf::verify($this->extractCsrfToken($postData))) {
            $this->flash->error('Votre session a expiré. Veuillez réessayer.');
            $this->app->redirect('/customers/trash');
            return;
        }

        try {
            $this->customerService->restoreCustomer((int) $id);
        } catch (InvalidArgumentException $e) {
            // Message déjà ajouté en flash par CustomerService.
        } catch (Throwable $e) {
            error_log('[CustomerController::restore] ' . $e->getMessage());
            $this->flash->error('Impossible de restaurer ce client.');
        }

        $this->app->redirect('/customers/trash');
    }

    private function isAdmin(): bool
    {
        $roleId = filter_var($this->session->get('role_id'), FILTER_VALIDATE_INT);
        if ($roleId === false || $roleId <= 0) {
            return false;
        }

        $query = $this->db->prepare(
            'SELECT name FROM role WHERE id = :id LIMIT 1'
        );
        if ($query === false) {
            return false;
        }

        $query->execute(['id' => $roleId]);

        return strtoupper((string) $query->fetchColumn()) === 'ADMIN';
    }

    /**
     * @return array<string, mixed>
     */
    private function requestPostData(): array
    {
        $data = $this->app->request()->data;
        if (is_array($data)) {
            return $data;
        }

        if (is_object($data) && method_exists($data, 'getData')) {
            $extracted = $data->getData();
            if (is_array($extracted)) {
                return $extracted;
            }
        }

        return [];
    }

    /**
     * @param array<string, mixed> $postData
     */
    private function extractCsrfToken(array $postData): ?string
    {
        $token = $postData['csrf_token'] ?? null;

        return is_string($token) ? $token : null;
    }

    private function resolveTrashOrListRedirect(mixed $redirectTo): string
    {
        return $redirectTo === '/customers' ? '/customers' : '/customers/trash';
    }

    /**
     * @param array<string, mixed> $postData
     * @return array<string, string>
     */
    private function getCustomerOldValues(array $postData): array
    {
        return [
            'first_name' => is_scalar($postData['first_name'] ?? null) ? (string) $postData['first_name'] : '',
            'last_name' => is_scalar($postData['last_name'] ?? null) ? (string) $postData['last_name'] : '',
            'phone' => is_scalar($postData['phone'] ?? null) ? (string) $postData['phone'] : '',
            'email' => is_scalar($postData['email'] ?? null) ? (string) $postData['email'] : '',
            'address' => is_scalar($postData['address'] ?? null) ? (string) $postData['address'] : '',
        ];
    }
}

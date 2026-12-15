<?php

namespace App\Controller;

use App\Model\Customer;
use App\Service\Csrf;
use App\Service\CustomerService;
use App\Service\Flash;
use App\Service\ListService;
use App\Service\ValidationException;
use Flight;
use InvalidArgumentException;
use PDOException;

class CustomerController
{
    private CustomerService $customerService;
    private Flash $flash;

    public function __construct(Flash $flash)
    {
        $this->flash = $flash;
        $db = Flight::db();
        $customerModel = new Customer($db);
        $listService = new ListService($db);
        $this->customerService = new CustomerService($customerModel, $listService, $db, $this->flash);
    }

    /**
     * Liste des clients.
     */
    public function index(): void
    {
        $request = Flight::request();
        $searchValue = $request->query['search'] ?? '';
        $search = is_string($searchValue) ? trim($searchValue) : '';

        $requestedPage = filter_var(
            $request->query['page'] ?? 1,
            FILTER_VALIDATE_INT
        );
        $maxPage = intdiv(PHP_INT_MAX, 10) + 1;
        $page = $requestedPage !== false
            && $requestedPage > 0
            && $requestedPage <= $maxPage
            ? $requestedPage
            : 1;
        $perPage = 10;

        $orderByValue = $request->query['order_by'] ?? null;
        $orderBy = is_string($orderByValue) ? $orderByValue : null;
        if (!in_array($orderBy, CustomerService::SORTABLE_COLUMNS, true)) {
            $orderBy = null;
        }

        $directionValue = $request->query['direction'] ?? null;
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

        Flight::render('customers/index.twig', [
            'customers' => $pagination['data'],
            'pagination' => $pagination,
            'search' => $search,
            'order_by' => $orderBy ?? 'last_name',
            'order_direction' => $direction,
            'csrf_token' => Csrf::token()
        ]);
    }

    /**
     * Formulaire de création.
     */
    public function create()
    {
        Flight::render('customers/create.twig', [
            'csrf_token' => Csrf::token(),
            'flash_messages' => $this->flash->consumeMessages(),
            'flash_errors' => $this->flash->consumeErrors(),
            'flash_old' => $this->flash->consumeOld(),
            'errors' => [],
            'old' => [],
        ]);
    }

    /**
     * Enregistrement d'un nouveau client.
     */
    public function store()
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? null)) {
            $this->flash->error('Votre session a expiré. Veuillez réessayer.');
            $this->flash->setOld($this->getCustomerOldValues());

            Flight::redirect('/customers/create');
            return;
        }

        try {
            $this->customerService->createCustomer($_POST);

            Flight::redirect('/customers');
            return;
        } catch (ValidationException $e) {
            Flight::redirect('/customers/create');
            return;
        } catch (InvalidArgumentException $e) {
            Flight::redirect('/customers/create');
            return;
        } catch (PDOException $e) {
            error_log('[CustomerController::store] ' . $e->getMessage());
            $this->flash->setOld($this->getCustomerOldValues());
            $this->flash->error('Impossible d’enregistrer ce client.');

            Flight::redirect('/customers/create');
            return;
        }
    }

    /**
     * Détails d'un client.
     */
    public function show($id)
    {
        $customer = $this->customerService->getCustomerById((int) $id);

        if (!$customer) {
            Flight::halt(404, 'Client introuvable.');
            return;
        }

        Flight::render('customers/show.twig', [
            'customer' => $customer,
            'csrf_token' => Csrf::token(),
            'flash_messages' => $this->flash->consumeMessages(),
        ]);
    }

    /**
     * Formulaire de modification.
     */
    public function edit($id)
    {
        $customer = $this->customerService->getCustomerById((int) $id);

        if (!$customer) {
            Flight::halt(404, 'Client introuvable.');
            return;
        }

        Flight::render('customers/edit.twig', [
            'customer' => $customer,
            'csrf_token' => Csrf::token(),
            'flash_messages' => $this->flash->consumeMessages(),
            'flash_errors' => $this->flash->consumeErrors(),
            'flash_old' => $this->flash->consumeOld(),
            'errors' => [],
        ]);
    }

    /**
     * Mise à jour d'un client.
     */
    public function update($id)
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? null)) {
            $this->flash->error('Votre session a expiré. Veuillez réessayer.');
            $this->flash->setOld($this->getCustomerOldValues());

            Flight::redirect('/customers/' . (int) $id . '/edit');
            return;
        }

        try {
            $this->customerService->updateCustomer((int) $id, $_POST);

            Flight::redirect('/customers/' . (int) $id);
            return;
        } catch (ValidationException $e) {
            Flight::redirect('/customers/' . (int) $id . '/edit');
            return;
        } catch (InvalidArgumentException $e) {
            Flight::redirect('/customers/' . (int) $id . '/edit');
            return;
        } catch (PDOException $e) {
            error_log('[CustomerController::update] ' . $e->getMessage());
            $this->flash->setOld($this->getCustomerOldValues());
            $this->flash->error('Impossible de modifier ce client.');

            Flight::redirect('/customers/' . (int) $id . '/edit');
            return;
        }
    }

    private function currentRoleId(): ?int
    {
        $roleId = filter_var(Flight::session()->get('role_id'), FILTER_VALIDATE_INT);

        if ($roleId === false || $roleId <= 0) {
            return null;
        }

        return $roleId;
    }

    /**
     * Suppression d'un client.
     */
    public function delete($id)
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? null)) {
            $this->flash->error('Votre session a expiré. Veuillez réessayer.');
            Flight::redirect('/customers');
            return;
        }

        try {
            $roleId = $this->currentRoleId();

            if ($roleId === 1) {
                $this->customerService->deleteDefinitive((int) $id);
            } else {
                $this->customerService->deleteCustomer((int) $id);
            }

            Flight::redirect('/customers');
            return;
        } catch (InvalidArgumentException $e) {
            $this->flash->error($e->getMessage());
            Flight::redirect('/customers');
            return;
        } catch (PDOException $e) {
            error_log('[CustomerController::delete] ' . $e->getMessage());
            $this->flash->error(
                'Une erreur technique est survenue lors de la suppression du client.'
            );
            Flight::redirect('/customers');
            return;
        } catch (\Throwable $e) {
            error_log('[CustomerController::delete] ' . $e->getMessage());
            $this->flash->error('Impossible de supprimer ce client.');
            Flight::redirect('/customers');
            return;
        }
    }
    /**
     * @return array<string, string>
     */
    private function getCustomerOldValues(): array
    {
        return [
            'first_name' => $_POST['first_name'] ?? '',
            'last_name' => $_POST['last_name'] ?? '',
            'phone' => $_POST['phone'] ?? '',
            'email' => $_POST['email'] ?? '',
            'address' => $_POST['address'] ?? '',
        ];
    }
}

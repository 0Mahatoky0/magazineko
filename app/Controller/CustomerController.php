<?php

namespace App\Controller;

use App\Model\Customer;
use App\Service\CustomerService;
use Flight;
use InvalidArgumentException;
use PDOException;

class CustomerController
{
    private CustomerService $customerService;

    public function __construct()
    {
        $customerModel = new Customer(Flight::db());
        $this->customerService = new CustomerService($customerModel);
    }

    /**
     * Liste des clients.
     */
    public function index()
    {
        Flight::render('customers/index.twig', [
            'customers' => $this->customerService->getAllCustomers(),
            'csrf_token' => $this->generateCsrfToken()
        ]);
    }

    /**
     * Formulaire de création.
     */
    public function create()
    {
        Flight::render('customers/create.twig', [
            'csrf_token' => $this->generateCsrfToken(),
            'errors' => [],
            'old' => []
        ]);
    }

    /**
     * Enregistrement d'un nouveau client.
     */
    public function store()
    {
        if (!$this->verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            Flight::halt(403, 'Jeton CSRF invalide.');
            return;
        }

        try {
            $this->customerService->createCustomer($_POST);

            Flight::redirect('/customers');
        } catch (InvalidArgumentException $e) {
            Flight::render('customers/create.twig', [
                'csrf_token' => $this->generateCsrfToken(),
                'errors' => [$e->getMessage()],
                'old' => $_POST
            ]);
        } catch (PDOException $e) {
            Flight::render('customers/create.twig', [
                'csrf_token' => $this->generateCsrfToken(),
                'errors' => ['Impossible d’enregistrer ce client.'],
                'old' => $_POST
            ]);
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
            'csrf_token' => $this->generateCsrfToken()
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
            'csrf_token' => $this->generateCsrfToken(),
            'errors' => []
        ]);
    }

    /**
     * Mise à jour d'un client.
     */
    public function update($id)
    {
        if (!$this->verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            Flight::halt(403, 'Jeton CSRF invalide.');
            return;
        }

        try {
            $this->customerService->updateCustomer((int) $id, $_POST);

            Flight::redirect('/customers/' . (int) $id);
        } catch (InvalidArgumentException $e) {
            $customer = $this->customerService->getCustomerById((int) $id);

            if (!$customer) {
                Flight::halt(404, 'Client introuvable.');
                return;
            }

            Flight::render('customers/edit.twig', [
                'customer' => array_merge($customer, $_POST),
                'csrf_token' => $this->generateCsrfToken(),
                'errors' => [$e->getMessage()]
            ]);
        } catch (PDOException $e) {
            $customer = $this->customerService->getCustomerById((int) $id);

            Flight::render('customers/edit.twig', [
                'customer' => array_merge($customer ?? [], $_POST),
                'csrf_token' => $this->generateCsrfToken(),
                'errors' => ['Impossible de modifier ce client.']
            ]);
        }
    }

    /**
     * Suppression d'un client.
     */
    public function delete($id)
    {
        if (!$this->verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            Flight::halt(403, 'Jeton CSRF invalide.');
            return;
        }

        try {
            $this->customerService->deleteCustomer((int) $id);
            Flight::redirect('/customers');
        } catch (InvalidArgumentException $e) {
            Flight::halt(404, 'Client introuvable.');
        } catch (PDOException $e) {
            Flight::halt(
                409,
                'Ce client ne peut pas être supprimé car il est peut-être associé à une commande.'
            );
        }
    }

    /**
     * Génération du jeton CSRF.
     */
    private function generateCsrfToken(): string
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
     * Vérification du jeton CSRF.
     */
    private function verifyCsrfToken($token): bool
    {
        $sessionToken = Flight::session()->get('csrf_token');

        return is_string($token)
            && is_string($sessionToken)
            && hash_equals($sessionToken, $token);
    }
}

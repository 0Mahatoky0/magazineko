<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Model\Category;
use App\Model\Customer;
use App\Model\Product;
use App\Service\CustomerService;
use App\Service\ListService;
use App\Service\OrderService;
use App\Service\ProductService;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;

class OrderControllerApi
{
    /** @var Engine */
    private $app;

    private Session $session;
    private OrderService $orderService;

    public function __construct(Engine $app, SimplePdo $db, Session $session)
    {
        $this->app = $app;
        $this->session = $session;

        $customerService = new CustomerService(
            new Customer($db),
            new ListService($db)
        );
        $productService = new ProductService(
            new Product($db),
            new Category($db)
        );
        $this->orderService = new OrderService(
            $db,
            $customerService,
            $productService
        );
    }

    public function index(): void
    {
        $userId = filter_var($this->session->get('user_id'), FILTER_VALIDATE_INT);
        if ($userId === false || $userId <= 0) {
            $this->app->json(['error' => 'Utilisateur non authentifié.'], 401);
            return;
        }

        $query = $this->app->request()->query;
        $orderByValue = $query['order_by'] ?? null;
        $orderBy = is_string($orderByValue)
            && in_array($orderByValue, OrderService::SORTABLE_COLUMNS, true)
            ? $orderByValue
            : 'created_at';

        $directionValue = $query['direction'] ?? null;
        $direction = is_string($directionValue)
            && strtoupper($directionValue) === 'ASC'
            ? 'ASC'
            : 'DESC';

        $this->app->json([
            'data' => $this->orderService->getAllOrders(
                $userId,
                $orderBy,
                $direction
            ),
        ]);
    }
}

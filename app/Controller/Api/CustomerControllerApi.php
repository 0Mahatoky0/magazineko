<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Model\Customer;
use App\Service\CustomerService;
use flight\database\SimplePdo;
use flight\Engine;

class CustomerControllerApi extends AbstractListController
{
    private CustomerService $customerService;

    public function __construct(Engine $app, SimplePdo $db)
    {
        parent::__construct($app, $db);
        $this->customerService = new CustomerService(
            new Customer($db),
            $this->listService
        );
    }

    public function index(): void
    {
        $parameters = $this->listParameters(
            CustomerService::SORTABLE_COLUMNS,
            'last_name'
        );
        $pagination = $this->customerService->searchCustomers(
            $parameters['term'],
            $parameters['page'],
            $parameters['per_page'],
            $parameters['order_by'],
            $parameters['direction']
        );

        if ($parameters['page'] > $pagination['last_page']) {
            $pagination = $this->customerService->searchCustomers(
                $parameters['term'],
                $pagination['last_page'],
                $parameters['per_page'],
                $parameters['order_by'],
                $parameters['direction']
            );
        }

        $this->app->json($pagination);
    }
}

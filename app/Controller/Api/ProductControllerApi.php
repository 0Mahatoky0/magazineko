<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Model\Category;
use App\Model\Product;
use App\Service\ProductService;
use flight\database\SimplePdo;
use flight\Engine;

class ProductControllerApi extends AbstractListController
{
    private ProductService $productService;

    public function __construct(Engine $app, SimplePdo $db)
    {
        parent::__construct($app, $db);
        $this->productService = new ProductService(
            new Product($db),
            new Category($db)
        );
    }

    public function index(): void
    {
        $parameters = $this->listParameters(
            ProductService::SORTABLE_COLUMNS,
            'name'
        );
        $this->app->json($this->productService->searchProducts(
            $parameters['term'],
            $parameters['page'],
            $parameters['per_page'],
            $parameters['order_by'],
            $parameters['direction']
        ));
    }
}

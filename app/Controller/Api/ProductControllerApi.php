<?php

declare(strict_types=1);

namespace App\Controller\Api;

class ProductControllerApi extends AbstractListController
{
    public function index(): void
    {
        $this->app->json($this->searchList(
            'product',
            ['sku', 'name', 'description'],
            ['sku', 'name', 'purchase_price', 'selling_price', 'stock_quantity', 'is_active'],
            'name'
        ));
    }
}

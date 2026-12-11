<?php

declare(strict_types=1);

namespace App\Controller\Api;

class CategoryControllerApi extends AbstractListController
{
    public function index(): void
    {
        $this->app->json($this->searchList(
            'category',
            ['name', 'description'],
            ['name', 'description', 'created_at'],
            'name'
        ));
    }
}

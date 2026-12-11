<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Service\ListService;
use flight\database\SimplePdo;
use flight\Engine;

abstract class AbstractListController
{
    /** @var Engine */
    protected $app;

    protected ListService $listService;

    public function __construct(Engine $app, SimplePdo $db)
    {
        $this->app = $app;
        $this->listService = new ListService($db);
    }

    /**
     * @param string[] $searchableColumns
     * @param string[] $sortableColumns
     * @return array{data: array<int, array<string, mixed>>, total: int, page: int, per_page: int, last_page: int}
     */
    protected function searchList(
        string $table,
        array $searchableColumns,
        array $sortableColumns,
        string $defaultOrderBy
    ): array {
        $parameters = $this->listParameters($sortableColumns, $defaultOrderBy);
        $pagination = $this->listService->search(
            $table,
            $searchableColumns,
            $parameters['term'],
            $parameters['page'],
            $parameters['per_page'],
            $parameters['order_by'],
            $parameters['direction']
        );

        if ($parameters['page'] > $pagination['last_page']) {
            $pagination = $this->listService->search(
                $table,
                $searchableColumns,
                $parameters['term'],
                $pagination['last_page'],
                $parameters['per_page'],
                $parameters['order_by'],
                $parameters['direction']
            );
        }

        return $pagination;
    }

    /**
     * @param string[] $sortableColumns
     * @return array{term: string, page: int, per_page: int, order_by: string, direction: string}
     */
    protected function listParameters(
        array $sortableColumns,
        string $defaultOrderBy
    ): array {
        $query = $this->app->request()->query;

        $searchValue = $query['search'] ?? '';
        $term = is_string($searchValue) ? trim($searchValue) : '';

        $perPageValue = filter_var(
            $query['per_page'] ?? 10,
            FILTER_VALIDATE_INT
        );
        $perPage = $perPageValue !== false && $perPageValue >= 1 && $perPageValue <= 100
            ? $perPageValue
            : 10;

        $pageValue = filter_var($query['page'] ?? 1, FILTER_VALIDATE_INT);
        $page = $pageValue !== false
            && $pageValue >= 1
            && ($pageValue - 1) <= intdiv(PHP_INT_MAX, $perPage)
            ? $pageValue
            : 1;

        $orderByValue = $query['order_by'] ?? null;
        $orderBy = is_string($orderByValue)
            && in_array($orderByValue, $sortableColumns, true)
            ? $orderByValue
            : $defaultOrderBy;

        $directionValue = $query['direction'] ?? null;
        $direction = is_string($directionValue)
            && in_array(strtoupper($directionValue), ['ASC', 'DESC'], true)
            ? strtoupper($directionValue)
            : 'ASC';

        return [
            'term' => $term,
            'page' => $page,
            'per_page' => $perPage,
            'order_by' => $orderBy,
            'direction' => $direction,
        ];
    }
}

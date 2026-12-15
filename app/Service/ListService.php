<?php

declare(strict_types=1);

namespace App\Service;

use InvalidArgumentException;
use PDO;
use RuntimeException;

class ListService
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Recherche des lignes avec des filtres supplémentaires.
     *
     * Formats acceptés dans $filters :
     * - ['column' => 'deleted_at', 'operator' => 'IS NULL']
     * - ['column' => 'deleted_at', 'value' => null]          -> équivalent à IS NULL
     * - ['column' => 'status', 'operator' => '=', 'value' => 'ACTIVE']
     * - ['column' => 'status', 'value' => 'ACTIVE']          -> opérateur '=' par défaut
     * - ['column' => 'role_id', 'value' => [1, 2]]           -> génère IN (...)
     *
     * @param string[] $searchableColumns
     * @param array<int, array{column: string, operator?: string, value?: string|int|null|array<int, string|int>}> $filters
     * @param array{
     *     joins?: array<int, array{table: string, left: string, right: string, alias?: string}>,
     *     filters?: array<int, array{column: string, operator: string, value: string|int|null}>,
     *     select?: array<int, string>,
     *     distinct?: bool,
     *     count_column?: string,
     *     clamp_page?: bool,
     *     order_by_secondary?: string
     * } $options
     * @return array{data: array<int, array<string, mixed>>, total: int, page: int, per_page: int, last_page: int}
     */
    public function searchWithFilter(
        string $table,
        array $searchableColumns,
        array $filters = [],
        string $term = '',
        int $page = 1,
        int $perPage = 10,
        ?string $orderBy = null,
        string $orderDirection = 'ASC',
        array $options = []
    ): array {
        $normalizedFilters = $options['filters'] ?? [];

        foreach ($filters as $filter) {
            if (!isset($filter['column']) || !is_string($filter['column'])) {
                throw new InvalidArgumentException('La colonne du filtre est obligatoire.');
            }

            $operator = isset($filter['operator'])
                ? strtoupper(trim((string) $filter['operator']))
                : null;
            $hasValue = array_key_exists('value', $filter);
            $value = $hasValue ? $filter['value'] : null;

            if ($operator === 'IS NULL' || $operator === 'IS NOT NULL' || ($operator === null && $hasValue && $value === null)) {
                $normalizedFilters[] = [
                    'column' => $filter['column'],
                    'operator' => $operator ?? 'IS NULL',
                    'value' => null,
                ];
                continue;
            }

            if (is_array($value)) {
                if ($value === []) {
                    throw new InvalidArgumentException('La liste des valeurs du filtre IN ne peut pas être vide.');
                }

                $columnRef = $this->validateColumnReference($filter['column']);
                $placeholders = [];
                foreach (array_values($value) as $item) {
                    if (!is_int($item) && !is_string($item)) {
                        throw new InvalidArgumentException('Valeur de filtre IN invalide.');
                    }
                    $placeholders[] = is_int($item)
                        ? (string) $item
                        : $this->db->quote($item);
                }

                // Si tu préfères tout passer en paramètres préparés, garde des filtres scalaires via search().
                foreach (array_values($value) as $item) {
                    $normalizedFilters[] = [
                        'column' => $filter['column'],
                        'operator' => '=',
                        'value' => $item,
                    ];
                }
                continue;
            }

            if (!is_string($value) && !is_int($value)) {
                throw new InvalidArgumentException('Valeur de filtre invalide.');
            }

            $normalizedFilters[] = [
                'column' => $filter['column'],
                'operator' => $operator ?? '=',
                'value' => $value,
            ];
        }

        $options['filters'] = $normalizedFilters;

        return $this->search(
            $table,
            $searchableColumns,
            $term,
            $page,
            $perPage,
            $orderBy,
            $orderDirection,
            $options
        );
    }

    /**
     * Recherche des lignes dans une table et retourne une page de résultats.
     *
     * @param string[] $searchableColumns
     * @param string|null $orderBy Colonne de tri; la première colonne cherchée par défaut.
     * @param string $orderDirection Sens de tri: ASC ou DESC.
     * @param array{
     *     joins?: array<int, array{table: string, left: string, right: string, alias?: string}>,
     *     filters?: array<int, array{column: string, operator: string, value: string|int|null}>,
     *     select?: array<int, string>,
     *     distinct?: bool,
     *     count_column?: string,
     *     clamp_page?: bool,
     *     order_by_secondary?: string
     * } $options Configuration des jointures, colonnes, filtres et pagination des listes liées.
     * @return array{data: array<int, array<string, mixed>>, total: int, page: int, per_page: int, last_page: int}
     */
    public function search(
        string $table,
        array $searchableColumns,
        string $term = '',
        int $page = 1,
        int $perPage = 10,
        ?string $orderBy = null,
        string $orderDirection = 'ASC',
        array $options = []
    ): array {
        if ($page < 1 || $perPage < 1) {
            throw new InvalidArgumentException(
                'La page et le nombre d’éléments par page doivent être supérieurs à zéro.'
            );
        }

        if ($page - 1 > intdiv(PHP_INT_MAX, $perPage)) {
            throw new InvalidArgumentException('La page demandée est trop élevée.');
        }

        $table = $this->validateIdentifier($table);

        if ($searchableColumns === []) {
            throw new InvalidArgumentException(
                'Au moins une colonne de recherche est obligatoire.'
            );
        }

        $columns = [];
        foreach ($searchableColumns as $column) {
            $columns[] = $this->validateColumnReference($column);
        }
        $orderBy = $orderBy === null
            ? $columns[0]
            : $this->validateColumnReference($orderBy);
        $orderDirection = strtoupper($orderDirection);
        if (!in_array($orderDirection, ['ASC', 'DESC'], true)) {
            throw new InvalidArgumentException('Sens de tri invalide.');
        }

        $joins = '';
        foreach ($options['joins'] ?? [] as $join) {
            $joinTable = $this->validateIdentifier($join['table']);
            $alias = isset($join['alias'])
                ? ' AS `' . $this->validateIdentifier($join['alias']) . '`'
                : '';
            $left = $this->validateColumnReference($join['left']);
            $right = $this->validateColumnReference($join['right']);
            $joins .= ' INNER JOIN `' . $joinTable . '`' . $alias
                . ' ON ' . $left . ' = ' . $right;
        }

        $conditions = [];
        $parameters = [];
        if ($term !== '') {
            $searchConditions = [];
            foreach ($columns as $index => $column) {
                $parameter = 'search_' . $index;
                $searchConditions[] = $column . ' LIKE :' . $parameter;
                $parameters[$parameter] = '%' . $term . '%';
            }
            $conditions[] = '(' . implode(' OR ', $searchConditions) . ')';
        }
        foreach ($options['filters'] ?? [] as $index => $filter) {
            $column = $this->validateColumnReference($filter['column']);
            $operator = strtoupper(trim($filter['operator']));
            if (in_array($operator, ['IS NULL', 'IS NOT NULL'], true)) {
                $conditions[] = $column . ' ' . $operator;
                continue;
            }
            if (!in_array($operator, ['=', '>=', '<=', '>', '<'], true)) {
                throw new InvalidArgumentException('Opérateur de filtre invalide.');
            }

            $value = $filter['value'] ?? null;
            if (!is_int($value) && !is_string($value)) {
                throw new InvalidArgumentException('Valeur de filtre invalide.');
            }

            $parameter = 'filter_' . $index;
            $conditions[] = $column . ' ' . $operator . ' :' . $parameter;
            $parameters[$parameter] = $value;
        }

        $where = $conditions === []
            ? ''
            : ' WHERE ' . implode(' AND ', $conditions);
        $quotedTable = '`' . $table . '`';
        $from = $quotedTable . $joins;
        $distinct = $options['distinct'] ?? false;
        $countColumn = $distinct
            ? $this->validateColumnReference($options['count_column'] ?? 'id')
            : '';
        $select = $options['select'] ?? ['*'];
        if ($select === []) {
            throw new InvalidArgumentException('Au moins une colonne à sélectionner est obligatoire.');
        }
        $select = array_map(
            fn(string $column): string => $this->validateSelectExpression($column),
            $select
        );

        $countQuery = $this->db->prepare(
            'SELECT ' . ($distinct ? 'COUNT(DISTINCT ' . $countColumn . ')' : 'COUNT(*)')
            . ' FROM ' . $from . $where
        );
        if ($countQuery === false) {
            throw new RuntimeException('Impossible de compter les éléments de la liste.');
        }
        $this->bindParameters($countQuery, $parameters);
        $countQuery->execute();
        $total = (int) $countQuery->fetchColumn();
        $lastPage = max(1, (int) ceil($total / $perPage));
        if ($options['clamp_page'] ?? false) {
            $page = min($page, $lastPage);
        }

        $query = $this->db->prepare(
            'SELECT ' . ($distinct ? 'DISTINCT ' : '')
            . implode(', ', $select)
            . ' FROM ' . $from . $where
            . ' ORDER BY ' . $orderBy . ' ' . $orderDirection
            . (isset($options['order_by_secondary'])
                ? ', ' . $this->validateColumnReference($options['order_by_secondary'])
                : '')
            . ' LIMIT :limit OFFSET :offset'
        );
        if ($query === false) {
            throw new RuntimeException('Impossible de récupérer les éléments de la liste.');
        }
        $this->bindParameters($query, $parameters);
        $query->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $query->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $query->execute();

        return [
            'data' => $query->fetchAll(PDO::FETCH_ASSOC),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => $lastPage,
        ];
    }

    /**
     * @param array<string, string|int> $parameters
     */
    private function bindParameters(\PDOStatement $statement, array $parameters): void
    {
        foreach ($parameters as $parameter => $value) {
            $statement->bindValue(
                ':' . $parameter,
                $value,
                is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR
            );
        }
    }

    private function validateColumnReference(string $column): string
    {
        $parts = explode('.', $column);
        if (count($parts) > 2) {
            throw new InvalidArgumentException('Nom de colonne invalide.');
        }

        $parts = array_map(fn(string $part): string => $this->validateIdentifier($part), $parts);

        return implode('.', array_map(
            static fn(string $part): string => '`' . $part . '`',
            $parts
        ));
    }

    private function validateSelectExpression(string $expression): string
    {
        if ($expression === '*') {
            return '*';
        }

        if (preg_match(
            '/\A(?:(?<table>[A-Za-z_][A-Za-z0-9_]*)\.)?(?<column>\*|[A-Za-z_][A-Za-z0-9_]*)(?:\s+AS\s+(?<alias>[A-Za-z_][A-Za-z0-9_]*))?\z/i',
            $expression,
            $matches
        ) !== 1) {
            throw new InvalidArgumentException('Colonne de sélection invalide.');
        }

        $column = $matches['column'] === '*'
            ? '*'
            : '`' . $this->validateIdentifier($matches['column']) . '`';
        $table = $matches['table'] !== ''
            ? '`' . $this->validateIdentifier($matches['table']) . '`.'
            : '';
        $alias = isset($matches['alias']) && $matches['alias'] !== ''
            ? ' AS `' . $this->validateIdentifier($matches['alias']) . '`'
            : '';

        return $table . $column . $alias;
    }

    private function validateIdentifier(string $identifier): string
    {
        if (!preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/', $identifier)) {
            throw new InvalidArgumentException('Nom de table ou de colonne invalide.');
        }

        return $identifier;
    }
}

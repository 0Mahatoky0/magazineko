<?php

declare(strict_types=1);

namespace App\Service;

use InvalidArgumentException;
use PDO;

class ListService
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Recherche des lignes dans une table et retourne une page de résultats.
     *
     * @param string[] $searchableColumns
     * @param string|null $orderBy Colonne de tri; la première colonne cherchée par défaut.
     * @param string $orderDirection Sens de tri: ASC ou DESC.
     * @return array{data: array<int, array<string, mixed>>, total: int, page: int, per_page: int, last_page: int}
     */
    public function search(
        string $table,
        array $searchableColumns,
        string $term = '',
        int $page = 1,
        int $perPage = 10,
        ?string $orderBy = null,
        string $orderDirection = 'ASC'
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
            $columns[] = $this->validateIdentifier($column);
        }
        $orderBy = $orderBy === null
            ? $columns[0]
            : $this->validateIdentifier($orderBy);
        $orderDirection = strtoupper($orderDirection);
        if (!in_array($orderDirection, ['ASC', 'DESC'], true)) {
            throw new InvalidArgumentException('Sens de tri invalide.');
        }

        $conditions = [];
        $parameters = [];
        if ($term !== '') {
            foreach ($columns as $index => $column) {
                $parameter = ':search_' . $index;
                $conditions[] = '`' . $column . '` LIKE ' . $parameter;
                $parameters[$parameter] = '%' . $term . '%';
            }
        }

        $where = $conditions === []
            ? ''
            : ' WHERE ' . implode(' OR ', $conditions);
        $quotedTable = '`' . $table . '`';

        $countQuery = $this->db->prepare(
            'SELECT COUNT(*) FROM ' . $quotedTable . $where
        );
        foreach ($parameters as $parameter => $value) {
            $countQuery->bindValue($parameter, $value, PDO::PARAM_STR);
        }
        $countQuery->execute();
        $total = (int) $countQuery->fetchColumn();

        $query = $this->db->prepare(
            'SELECT * FROM ' . $quotedTable . $where
            . ' ORDER BY `' . $orderBy . '` ' . $orderDirection
            . ' LIMIT :limit OFFSET :offset'
        );
        foreach ($parameters as $parameter => $value) {
            $query->bindValue($parameter, $value, PDO::PARAM_STR);
        }
        $query->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $query->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $query->execute();

        return [
            'data' => $query->fetchAll(PDO::FETCH_ASSOC),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    private function validateIdentifier(string $identifier): string
    {
        if (!preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/', $identifier)) {
            throw new InvalidArgumentException('Nom de table ou de colonne invalide.');
        }

        return $identifier;
    }
}

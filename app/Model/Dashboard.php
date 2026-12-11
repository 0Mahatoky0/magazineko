<?php

declare(strict_types=1);

namespace App\Model;

use flight\database\SimplePdo;
use PDO;
use RuntimeException;

class Dashboard
{
    private PDO|SimplePdo $db;

    public function __construct(PDO|SimplePdo $db)
    {
        $this->db = $db;
    }

    public function getDailySeries(?string $dateFrom = null, ?string $dateTo = null): array
    {
        $sql = "SELECT
                    date(created_at, 'localtime') AS day,
                    COUNT(*) AS orders_count,
                    COALESCE(SUM(CASE WHEN status != 'CANCELLED' THEN total_amount ELSE 0 END), 0) AS revenue,
                    COALESCE(SUM(CASE WHEN status != 'CANCELLED' AND payment_status = 'PAID' THEN total_amount ELSE 0 END), 0) AS paid_revenue
                FROM sales_order
                WHERE 1 = 1";

        $params = [];
        $sql .= $this->buildPeriodClause($dateFrom, $dateTo, $params);
        $sql .= ' GROUP BY day ORDER BY day ASC';

        $statement = $this->db->prepare($sql);
        if ($statement === false) {
            throw new RuntimeException('Erreur lors de la récupération des séries journalières.');
        }

        $statement->execute($params);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'day' => (string) $row['day'],
                'orders_count' => (int) $row['orders_count'],
                'revenue' => (int) $row['revenue'],
                'paid_revenue' => (int) $row['paid_revenue'],
            ];
        }

        return $result;
    }
    
    /**
     * @param array<string, string> $params
     */
    private function buildPeriodClause(?string $dateFrom, ?string $dateTo, array &$params): string
    {
        $clauses = [];

        if ($dateFrom !== null && $dateFrom !== '') {
            $clauses[] = "date(created_at, 'localtime') >= :date_from";
            $params['date_from'] = $dateFrom;
        }

        if ($dateTo !== null && $dateTo !== '') {
            $clauses[] = "date(created_at, 'localtime') <= :date_to";
            $params['date_to'] = $dateTo;
        }

        return $clauses !== [] ? ' AND ' . implode(' AND ', $clauses) : '';
    }

    public function countOrders(?string $dateFrom = null, ?string $dateTo = null, ?string $status = null): int
    {
        $sql = 'SELECT COUNT(*) FROM sales_order WHERE 1 = 1';
        $params = [];

        if ($status !== null && $status !== '') {
            $sql .= ' AND status = :status';
            $params['status'] = $status;
        }

        $sql .= $this->buildPeriodClause($dateFrom, $dateTo, $params);

        $statement = $this->db->prepare($sql);
        if ($statement === false) {
            throw new RuntimeException('Erreur lors du comptage des commandes.');
        }

        $statement->execute($params);

        return (int) $statement->fetchColumn();
    }

    public function sumRevenue(?string $dateFrom = null, ?string $dateTo = null, bool $paidOnly = false): int
    {
        $sql = "SELECT COALESCE(SUM(total_amount), 0) FROM sales_order WHERE status != 'CANCELLED'";
        $params = [];

        if ($paidOnly) {
            $sql .= " AND payment_status = 'PAID'";
        }

        $sql .= $this->buildPeriodClause($dateFrom, $dateTo, $params);

        $statement = $this->db->prepare($sql);
        if ($statement === false) {
            throw new RuntimeException('Erreur lors du calcul du chiffre d\'affaires.');
        }

        $statement->execute($params);

        return (int) $statement->fetchColumn();
    }
}
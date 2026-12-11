<?php

declare(strict_types=1);

namespace App\Service;

use App\Model\Dashboard;
use DateInterval;
use DatePeriod;
use DateTimeImmutable;

class DashboardService
{
    private Dashboard $dashboardModel;

    public function __construct(Dashboard $dashboardModel)
    {
        $this->dashboardModel = $dashboardModel;
    }

    public function getOrdersCount(?string $dateFrom = null, ?string $dateTo = null, ?string $status = null): int
    {
        return $this->dashboardModel->countOrders($dateFrom, $dateTo, $status);
    }

    public function getRevenue(?string $dateFrom = null, ?string $dateTo = null, bool $paidOnly = false): int
    {
        return $this->dashboardModel->sumRevenue($dateFrom, $dateTo, $paidOnly);
    }

    public function getEvolutionSeries(?string $dateFrom = null, ?string $dateTo = null): array
    {
        $rawRows = $this->dashboardModel->getDailySeries($dateFrom, $dateTo);

        if ($dateFrom === null || $dateTo === null) {
            return $rawRows;
        }

        $indexed = [];
        foreach ($rawRows as $row) {
            $indexed[$row['day']] = $row;
        }

        $start = new DateTimeImmutable($dateFrom);
        $end = (new DateTimeImmutable($dateTo))->modify('+1 day');
        $period = new DatePeriod($start, new DateInterval('P1D'), $end);

        $series = [];
        foreach ($period as $date) {
            $day = $date->format('Y-m-d');
            $series[] = $indexed[$day] ?? [
                'day' => $day,
                'orders_count' => 0,
                'revenue' => 0,
                'paid_revenue' => 0,
            ];
        }

        return $series;
    }
}

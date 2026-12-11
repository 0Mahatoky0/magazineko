<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Dashboard;
use App\Service\Csrf;
use App\Service\DashboardService;
use App\Service\Flash;
use DateTimeImmutable;
use Flight;
use Throwable;

class DashboardController
{
    private Flash $flash;
    private DashboardService $dashboardService;

    public function __construct(Flash $flash, ?DashboardService $dashboardService = null)
    {
        $this->flash = $flash;
        $this->dashboardService = $dashboardService ?? new DashboardService(new Dashboard(Flight::db()));
    }

    public function index(): void
    {
        $session = Flight::session();
        $query = Flight::request()->query->getData();

        $dateFrom = $this->sanitizeDate($query['date_from'] ?? null);
        $dateTo = $this->sanitizeDate($query['date_to'] ?? null);

        if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $ordersCount = 0;
        $pendingOrdersCount = 0;
        $revenue = 0.0;
        $paidRevenue = 0.0;

        try {
            $ordersCount = $this->dashboardService->getOrdersCount($dateFrom, $dateTo);
            $pendingOrdersCount = $this->dashboardService->getOrdersCount($dateFrom, $dateTo, 'PENDING');
            $revenue = $this->dashboardService->getRevenue($dateFrom, $dateTo, false);
            $paidRevenue = $this->dashboardService->getRevenue($dateFrom, $dateTo, true);
        } catch (Throwable $e) {
            error_log('[DashboardController::index] ' . $e->getMessage());
            $this->flash->error('Impossible de charger les indicateurs du tableau de bord pour le moment.');
        }

        Flight::render('dashboard.twig', [
            'username' => $session->get('username'),
            'csrf_token' => Csrf::token(),
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'orders_count' => $ordersCount,
            'pending_orders_count' => $pendingOrdersCount,
            'revenue' => $revenue,
            'paid_revenue' => $paidRevenue,
            'csp_nonce' => Flight::app()->get('csp_nonce'),
        ]);
    }

    public function test(): void
    {
        $this->flash->success('Test Flash réussi !');

        Flight::redirect('/dashboard');
    }

    private function sanitizeDate(mixed $value)
    {
        if (!is_string($value)) { {
                return null;
            }

            $trimmed = trim($value);
            if ($trimmed === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) {
                return null;
            }

            $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed);
            if ($dt === false || $dt->format('Y-m-d') !== $trimmed) {
                return null;
            }

            return $trimmed;
        }
    }

    public function evolution(): void
    {
        $query = Flight::request()->query->getData();

        $dateFrom = $this->sanitizeDate($query['date_from'] ?? null);
        $dateTo = $this->sanitizeDate($query['date_to'] ?? null);

        if ($dateFrom === null && $dateTo === null) {
            $dateTo = date('Y-m-d');
            $dateFrom = date('Y-m-d', strtotime('-6 days'));
        } elseif ($dateFrom !== null && $dateTo === null) {
            $dateTo = date('Y-m-d');
        } elseif ($dateFrom === null && $dateTo !== null) {
            $dateFrom = $dateTo;
        }

        if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        try {
            $series = $this->dashboardService->getEvolutionSeries($dateFrom, $dateTo);

            $this->jsonSuccess([
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'labels' => array_column($series, 'day'),
                'orders_count' => array_column($series, 'orders_count'),
                'revenue' => array_column($series, 'revenue'),
                'paid_revenue' => array_column($series, 'paid_revenue'),
                'series' => $series,
            ]);
        } catch (Throwable $e) {
            error_log('[DashboardController::evolution] ' . $e->getMessage());
            $this->jsonError('Erreur lors du calcul des données d\'évolution.', 500);
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function jsonSuccess(array $data, int $status = 200): void
    {
        Flight::json([
            'success' => true,
            'data' => $data,
        ], $status);
    }

    private function jsonError(string $message, int $status = 400): void
    {
        Flight::json([
            'success' => false,
            'error' => $message,
        ], $status);
    }
}

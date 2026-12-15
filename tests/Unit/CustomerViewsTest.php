<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class CustomerViewsTest extends TestCase
{
    private Environment $twig;

    protected function setUp(): void
    {
        $viewsPath = dirname(__DIR__, 2) . '/app/views';
        $this->twig = new Environment(new FilesystemLoader($viewsPath));
    }

    public function testIndexShowsSearchAndPaginationLinks(): void
    {
        $html = $this->twig->render('customers/index.twig', [
            'customers' => [[
                'id' => 12,
                'customer_code' => 'CLI-00012',
                'last_name' => 'Rabe',
                'first_name' => 'Ada',
                'phone' => '',
                'email' => 'ada@example.test',
            ]],
            'pagination' => [
                'total' => 21,
                'page' => 2,
                'per_page' => 10,
                'last_page' => 3,
            ],
            'search' => 'Ada',
            'order_by' => 'last_name',
            'order_direction' => 'ASC',
            'csrf_token' => 'test-token',
            'csp_nonce' => 'test-nonce',
        ]);

        $this->assertStringContainsString('name="search"', $html);
        $this->assertStringContainsString('value="Ada"', $html);
        $this->assertStringContainsString('page=1&amp;search=Ada', $html);
        $this->assertStringContainsString('page=3&amp;search=Ada', $html);
        $this->assertStringContainsString(
            'order_by=customer_code&amp;direction=ASC',
            $html
        );
        $this->assertStringContainsString(
            'order_by=last_name&amp;direction=ASC',
            $html
        );
        $this->assertStringContainsString(
            'page=1&amp;search=Ada&amp;order_by=last_name&amp;direction=ASC',
            $html
        );
        $this->assertStringContainsString('page 2 sur 3', $html);
        $this->assertStringContainsString('id="customer-table-body"', $html);
        $this->assertStringContainsString(
            'src="js/customer-list.js"',
            $html
        );
        $this->assertStringContainsString(
            'data-confirm="Supprimer ce client ?"',
            $html
        );
        $this->assertStringContainsString('src="/assets/js/ui-feedback.js" nonce="test-nonce"', $html);
    }

    public function testShowViewConfirmsBeforeDeletingCustomer(): void
    {
        $html = $this->twig->render('customers/show.twig', [
            'customer' => [
                'id' => 12,
                'customer_code' => 'CLI-00012',
                'last_name' => 'Rabe',
                'first_name' => 'Ada',
                'phone' => '',
                'email' => 'ada@example.test',
                'address' => '',
                'created_at' => '2026-12-08 09:00:00',
                'updated_at' => '2026-12-08 09:00:00',
            ],
            'csrf_token' => 'test-token',
        ]);

        $this->assertStringContainsString('/customers/12/delete', $html);
        $this->assertStringContainsString(
            'data-confirm="Supprimer ce client ?"',
            $html
        );
    }

    public function testIndexTogglesCurrentColumnToAscendingWhenDescending(): void
    {
        $html = $this->twig->render('customers/index.twig', [
            'customers' => [[
                'id' => 12,
                'customer_code' => 'CLI-00012',
                'last_name' => 'Rabe',
                'first_name' => 'Ada',
                'phone' => '',
                'email' => 'ada@example.test',
            ]],
            'pagination' => [
                'total' => 1,
                'page' => 1,
                'per_page' => 10,
                'last_page' => 1,
            ],
            'search' => '',
            'order_by' => 'last_name',
            'order_direction' => 'DESC',
            'csrf_token' => 'test-token',
        ]);

        $this->assertStringContainsString('aria-sort="descending"', $html);
        $this->assertStringContainsString(
            'order_by=last_name&amp;direction=ASC',
            $html
        );
        $this->assertStringContainsString(
            'Nom<span data-sort-indicator> ↓</span></a>',
            $html
        );
    }

    public function testIndexShowsNoSearchResultsMessage(): void
    {
        $search = '<script>alert(1)</script>';
        $html = $this->twig->render('customers/index.twig', [
            'customers' => [],
            'pagination' => [
                'total' => 0,
                'page' => 1,
                'per_page' => 10,
                'last_page' => 1,
            ],
            'search' => $search,
            'order_by' => 'last_name',
            'order_direction' => 'ASC',
            'csrf_token' => 'test-token',
        ]);

        $this->assertStringContainsString(
            'Aucun client ne correspond à « &lt;script&gt;alert(1)&lt;/script&gt; ».',
            $html
        );
        $this->assertStringNotContainsString($search, $html);
        $this->assertStringContainsString('id="customer-clear-search"', $html);
        $this->assertStringContainsString('href="/customers"', $html);
        $this->assertStringContainsString('id="customer-table-body"', $html);
    }

    public function testIndexShowsTrashLinkOnlyForAdmin(): void
    {
        $baseData = [
            'customers' => [],
            'pagination' => [
                'total' => 0,
                'page' => 1,
                'per_page' => 10,
                'last_page' => 1,
            ],
            'search' => '',
            'order_by' => 'last_name',
            'order_direction' => 'ASC',
            'csrf_token' => 'test-token',
        ];

        $userHtml = $this->twig->render('customers/index.twig', $baseData + ['is_admin' => false]);
        $this->assertStringNotContainsString('/customers/trash', $userHtml);

        $adminHtml = $this->twig->render('customers/index.twig', $baseData + ['is_admin' => true]);
        $this->assertStringContainsString('/customers/trash', $adminHtml);
    }

    public function testShowViewDisplaysForceDeleteFormOnlyForAdmin(): void
    {
        $customer = [
            'id' => 12,
            'customer_code' => 'CLI-00012',
            'last_name' => 'Rabe',
            'first_name' => 'Ada',
            'phone' => '',
            'email' => 'ada@example.test',
            'address' => '',
            'created_at' => '2026-12-08 09:00:00',
            'updated_at' => '2026-12-08 09:00:00',
        ];

        $userHtml = $this->twig->render('customers/show.twig', [
            'customer' => $customer,
            'csrf_token' => 'test-token',
            'is_admin' => false,
        ]);
        $this->assertStringNotContainsString('/customers/12/force-delete', $userHtml);

        $adminHtml = $this->twig->render('customers/show.twig', [
            'customer' => $customer,
            'csrf_token' => 'test-token',
            'is_admin' => true,
        ]);
        $this->assertStringContainsString('/customers/12/force-delete', $adminHtml);
        $this->assertStringContainsString('Supprimer définitivement', $adminHtml);
    }

    public function testTrashViewDisplaysRestoreAndForceDeleteForms(): void
    {
        $html = $this->twig->render('customers/trash.twig', [
            'customers' => [[
                'id' => 12,
                'customer_code' => 'CLI-00012',
                'last_name' => 'Rabe',
                'first_name' => 'Ada',
                'email' => 'ada@example.test',
                'delete_at' => '2026-12-15 09:00:00',
            ]],
            'pagination' => [
                'total' => 1,
                'page' => 1,
                'per_page' => 10,
                'last_page' => 1,
            ],
            'search' => '',
            'csrf_token' => 'test-token',
        ]);

        $this->assertStringContainsString('/customers/12/restore', $html);
        $this->assertStringContainsString('/customers/12/force-delete', $html);
        $this->assertStringContainsString('Restaurer', $html);
        $this->assertStringContainsString('Supprimer définitivement', $html);
    }
}

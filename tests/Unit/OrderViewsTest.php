<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class OrderViewsTest extends TestCase
{
    private Environment $twig;

    protected function setUp(): void
    {
        $viewsPath = dirname(__DIR__, 2) . '/app/views';
        $this->twig = new Environment(new FilesystemLoader($viewsPath));
    }

    public function testCreateViewRendersOrderAndLineFieldsWithCspNonce(): void
    {
        $html = $this->twig->render('orders/create.twig', $this->formData());

        self::assertStringContainsString('action="/orders"', $html);
        self::assertStringContainsString('name="customer_id"', $html);
        self::assertStringNotContainsString('name="status"', $html);
        self::assertStringNotContainsString('name="payment_status"', $html);
        self::assertStringNotContainsString('name="payment_method"', $html);
        self::assertStringContainsString('items[__INDEX__][product_id]', $html);
        self::assertStringContainsString('id="add-order-item"', $html);
        self::assertStringContainsString('<script nonce="test-nonce">', $html);
        self::assertStringContainsString('src="/assets/js/ui-feedback.js" nonce="test-nonce"', $html);
    }

    public function testEditViewRendersExistingOrderLine(): void
    {
        $data = $this->formData();
        $data['order'] = array_merge($data['order'], [
            'id' => 42,
            'order_number' => 'CMD-000042',
            'customer_id' => 7,
            'items' => [[
                'id' => 9,
                'product_id' => 3,
                'quantity' => 2,
                'unit_price' => 3500,
            ]],
        ]);

        $html = $this->twig->render('orders/edit.twig', $data);

        self::assertStringContainsString('action="/orders/42/update"', $html);
        self::assertStringContainsString('name="status"', $html);
        self::assertStringContainsString('name="payment_status"', $html);
        self::assertStringContainsString('name="payment_method"', $html);
        self::assertStringContainsString('items[0][id]" value="9"', $html);
        self::assertStringContainsString('value="3500"', $html);
    }

    public function testIndexAndShowViewsRenderOrdersAndDeleteConfirmation(): void
    {
        $order = [
            'id' => 42,
            'order_number' => 'CMD-000042',
            'user_id' => 7,
            'customer_code' => 'CLI-00007',
            'customer_first_name' => 'Aina',
            'customer_last_name' => 'Rakoto',
            'username' => 'manager',
            'status' => 'PENDING',
            'payment_status' => 'UNPAID',
            'payment_method' => null,
            'total_amount' => 7000,
            'created_at' => '2026-12-08 10:00:00',
            'status_history' => [[
                'old_status' => null,
                'new_status' => 'PENDING',
                'changed_by_username' => 'manager',
                'changed_at' => '2026-12-08 10:00:00',
            ]],
            'items' => [[
                'product_name' => 'Stylo bleu',
                'quantity' => 2,
                'unit_price' => 3500,
            ]],
        ];
        $html = $this->twig->render('orders/index.twig', [
            'orders' => [$order],
            'search' => 'CMD-000042',
            'order_by' => 'created_at',
            'order_direction' => 'DESC',
            'filter_status' => 'PENDING',
            'filter_date_from' => '2026-12-08',
            'filter_date_to' => '2026-12-10',
            'filter_category_id' => 4,
            'categories' => [['id' => 4, 'name' => 'Papeterie']],
            'current_user_id' => 7,
            'is_manager' => false,
            'statuses' => ['PENDING' => 'En attente'],
            'payment_statuses' => ['UNPAID' => 'Non payée'],
            'csrf_token' => 'test-token',
        ]);
        $showHtml = $this->twig->render('orders/show.twig', [
            'order' => $order,
            'current_user_id' => 7,
            'is_manager' => false,
            'statuses' => ['PENDING' => 'En attente'],
            'user_statuses' => [
                'PENDING' => 'En attente',
                'CONFIRMED' => 'Confirmée',
                'COMPLETED' => 'Terminée',
            ],
            'payment_statuses' => ['UNPAID' => 'Non payée'],
            'payment_methods' => [],
            'csrf_token' => 'test-token',
        ]);
        $nonOwnerIndex = $this->twig->render('orders/index.twig', [
            'orders' => [$order],
            'current_user_id' => 8,
            'is_manager' => false,
            'statuses' => ['PENDING' => 'En attente'],
            'payment_statuses' => ['UNPAID' => 'Non payée'],
            'csrf_token' => 'test-token',
        ]);
        $nonOwnerShow = $this->twig->render('orders/show.twig', [
            'order' => $order,
            'current_user_id' => 8,
            'is_manager' => false,
            'statuses' => ['PENDING' => 'En attente'],
            'user_statuses' => [
                'PENDING' => 'En attente',
                'CONFIRMED' => 'Confirmée',
                'COMPLETED' => 'Terminée',
            ],
            'payment_statuses' => ['UNPAID' => 'Non payée'],
            'payment_methods' => [],
            'csrf_token' => 'test-token',
        ]);
        $managerIndex = $this->twig->render('orders/index.twig', [
            'orders' => [$order],
            'current_user_id' => 8,
            'is_manager' => true,
            'statuses' => ['PENDING' => 'En attente'],
            'payment_statuses' => ['UNPAID' => 'Non payée'],
            'csrf_token' => 'test-token',
        ]);
        $managerShow = $this->twig->render('orders/show.twig', [
            'order' => $order,
            'current_user_id' => 8,
            'is_manager' => true,
            'statuses' => ['PENDING' => 'En attente'],
            'user_statuses' => ['PENDING' => 'En attente'],
            'payment_statuses' => ['UNPAID' => 'Non payée'],
            'payment_methods' => [],
            'csrf_token' => 'test-token',
        ]);

        self::assertStringContainsString('CMD-000042', $html);
        self::assertStringContainsString('data-list-route="orders"', $html);
        self::assertStringContainsString('data-list-form', $html);
        self::assertStringContainsString('data-server-filters-active="1"', $html);
        self::assertStringContainsString('value="2026-12-08"', $html);
        self::assertStringContainsString('value="2026-12-10"', $html);
        self::assertStringContainsString('Papeterie</option>', $html);
        self::assertStringContainsString(
            'search=CMD-000042&amp;status=PENDING&amp;date_from=2026-12-08',
            $html
        );
        self::assertStringContainsString(
            'src="/js/order-list.js"',
            $html
        );
        self::assertStringContainsString(
            'order_by=created_at&amp;direction=ASC',
            $html
        );
        self::assertStringContainsString('aria-sort="descending"', $html);
        self::assertStringContainsString('/orders/42/edit', $html);
        self::assertStringContainsString('/orders/42/delete', $html);
        self::assertStringContainsString(
            'data-confirm="Supprimer cette commande et ses lignes ?"',
            $html
        );
        self::assertStringContainsString('Stylo bleu', $showHtml);
        self::assertStringContainsString('7 000 Ar', $showHtml);
        self::assertStringContainsString('Création :', $showHtml);
        self::assertStringContainsString('manager', $showHtml);
        self::assertStringContainsString('action="/orders/42/status"', $showHtml);
        self::assertStringContainsString('name="status"', $showHtml);
        self::assertMatchesRegularExpression('/<option\s+value="PENDING"[^>]*selected/', $showHtml);
        self::assertStringNotContainsString('/orders/42/edit', $nonOwnerIndex);
        self::assertStringNotContainsString('/orders/42/delete', $nonOwnerIndex);
        self::assertStringNotContainsString('/orders/42/edit', $nonOwnerShow);
        self::assertStringNotContainsString('/orders/42/delete', $nonOwnerShow);
        self::assertStringNotContainsString('/orders/42/status', $nonOwnerShow);
        self::assertStringContainsString('/orders/42/cancel', $managerIndex);
        self::assertStringContainsString('/orders/42/cancel', $managerShow);
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(): array
    {
        return [
            'order' => [
                'customer_id' => '',
                'status' => 'PENDING',
                'payment_status' => 'UNPAID',
                'payment_method' => '',
                'items' => [[
                    'product_id' => '',
                    'quantity' => 1,
                    'unit_price' => '',
                ]],
            ],
            'customers' => [[
                'id' => 7,
                'customer_code' => 'CLI-00007',
                'first_name' => 'Aina',
                'last_name' => 'Rakoto',
            ]],
            'products' => [[
                'id' => 3,
                'sku' => 'STY-001',
                'name' => 'Stylo bleu',
                'selling_price' => 3500,
            ]],
            'statuses' => ['PENDING' => 'En attente'],
            'payment_statuses' => ['UNPAID' => 'Non payée'],
            'payment_methods' => ['CASH' => 'Espèces'],
            'csrf_token' => 'test-token',
            'errors' => [],
            'csp_nonce' => 'test-nonce',
        ];
    }
}

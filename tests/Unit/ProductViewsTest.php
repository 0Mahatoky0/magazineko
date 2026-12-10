<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class ProductViewsTest extends TestCase
{
    private Environment $twig;

    protected function setUp(): void
    {
        $viewsPath = dirname(__DIR__, 2) . '/app/views';
        $this->twig = new Environment(new FilesystemLoader($viewsPath));
    }

    public function testIndexConfirmsBeforeDeletingProduct(): void
    {
        $html = $this->twig->render('products/index.twig', [
            'products' => [[
                'id' => 3,
                'sku' => 'SKU-003',
                'name' => 'Stylo',
                'category_name' => 'Papeterie',
                'purchase_price' => 10,
                'selling_price' => 15,
                'stock_quantity' => 5,
                'stock_alert_threshold' => 2,
                'is_active' => true,
            ]],
            'order_by' => 'name',
            'order_direction' => 'ASC',
            'csrf_token' => 'test-token',
            'error' => null,
        ]);

        $this->assertStringContainsString('data-list-route="products"', $html);
        $this->assertStringContainsString('data-list-form', $html);
        $this->assertStringContainsString(
            'src="/js/product-list.js"',
            $html
        );
        $this->assertStringContainsString('/products/3/delete', $html);
        $this->assertStringContainsString(
            'order_by=name&amp;direction=DESC',
            $html
        );
        $this->assertStringContainsString('aria-sort="ascending"', $html);
        $this->assertStringContainsString('data-confirm="Supprimer ce produit ?"', $html);
    }
}

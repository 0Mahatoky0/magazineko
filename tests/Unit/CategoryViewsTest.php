<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class CategoryViewsTest extends TestCase
{
    private Environment $twig;

    protected function setUp(): void
    {
        $viewsPath = dirname(__DIR__, 2) . '/app/views';
        $this->twig = new Environment(new FilesystemLoader($viewsPath));
    }

    public function testIndexShowsCategoryActionsAndEscapesUserContent(): void
    {
        $html = $this->twig->render('categories/index.twig', [
            'categories' => [[
                'id' => 7,
                'name' => '<script>alert(1)</script>',
                'description' => 'Fournitures',
                'created_at' => '2026-12-08 09:00:00',
            ]],
            'order_by' => 'name',
            'order_direction' => 'ASC',
            'csrf_token' => 'test-token',
            'error' => null,
        ]);

        $this->assertStringContainsString('/categories/create', $html);
        $this->assertStringContainsString('data-list-route="categories"', $html);
        $this->assertStringContainsString('data-list-form', $html);
        $this->assertStringContainsString(
            'src="/js/category-list.js"',
            $html
        );
        $this->assertStringContainsString(
            'order_by=name&amp;direction=DESC',
            $html
        );
        $this->assertStringContainsString('aria-sort="ascending"', $html);
        $this->assertStringContainsString('/categories/7/edit', $html);
        $this->assertStringContainsString('/categories/7/delete', $html);
        $this->assertStringContainsString(
            'data-confirm="Supprimer cette catégorie ?"',
            $html
        );
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function testCreateAndEditViewsRenderTheirForms(): void
    {
        $createHtml = $this->twig->render('categories/create.twig', [
            'csrf_token' => 'test-token',
            'errors' => [],
            'old' => ['name' => 'Fournitures'],
        ]);
        $editHtml = $this->twig->render('categories/edit.twig', [
            'category' => [
                'id' => 7,
                'name' => 'Fournitures',
                'description' => 'Papeterie',
            ],
            'csrf_token' => 'test-token',
            'errors' => [],
        ]);

        $this->assertStringContainsString('action="/categories"', $createHtml);
        $this->assertStringContainsString('name="csrf_token"', $createHtml);
        $this->assertStringContainsString('name="name"', $createHtml);
        $this->assertStringContainsString('action="/categories/7/update"', $editHtml);
        $this->assertStringContainsString('name="description"', $editHtml);
    }

    public function testShowViewDisplaysCategoryDetailsAndDeleteForm(): void
    {
        $html = $this->twig->render('categories/show.twig', [
            'category' => [
                'id' => 7,
                'name' => 'Fournitures',
                'description' => 'Papeterie',
                'created_at' => '2026-12-08 09:00:00',
            ],
            'csrf_token' => 'test-token',
        ]);

        $this->assertStringContainsString('Fournitures', $html);
        $this->assertStringContainsString('Papeterie', $html);
        $this->assertStringContainsString('/categories/7/edit', $html);
        $this->assertStringContainsString('/categories/7/delete', $html);
        $this->assertStringContainsString(
            'data-confirm="Supprimer cette catégorie ?"',
            $html
        );
    }
}

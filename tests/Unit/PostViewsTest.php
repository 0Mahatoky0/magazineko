<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class PostViewsTest extends TestCase
{
    public function testIndexProvidesSortableTitleAndDateLinks(): void
    {
        $viewsPath = dirname(__DIR__, 2) . '/app/views';
        $twig = new Environment(new FilesystemLoader($viewsPath));
        $html = $twig->render('posts/index.twig', [
            'base_url' => '/',
            'posts' => [[
                'id' => 1,
                'title' => 'Article',
                'created_at' => '2026-12-10',
            ]],
            'order_by' => 'title',
            'order_direction' => 'DESC',
        ]);

        self::assertStringContainsString(
            '/posts?order_by=title&amp;direction=ASC',
            $html
        );
        self::assertStringContainsString(
            '/posts?order_by=created_at&amp;direction=ASC',
            $html
        );
        self::assertStringContainsString('Titre ↓', $html);
    }
}

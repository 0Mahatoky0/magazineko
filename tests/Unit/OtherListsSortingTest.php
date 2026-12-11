<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\Category;
use App\Model\Product;
use App\Service\CategoryService;
use App\Service\ListService;
use App\Service\ProductService;
use PDO;
use PHPUnit\Framework\TestCase;

class OtherListsSortingTest extends TestCase
{
    public function testCategoriesCanBeSortedByDescriptionDescending(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->exec(
            'CREATE TABLE category (
                id INTEGER PRIMARY KEY,
                name TEXT NOT NULL,
                description TEXT,
                created_at TEXT
            )'
        );
        $db->exec(
            "INSERT INTO category (name, description) VALUES
                ('Papeterie', 'Fournitures'),
                ('Bureau', 'Accessoires')"
        );

        $service = new CategoryService(new Category($db));
        $categories = $service->getAllCategories('description', 'DESC');

        self::assertSame('Fournitures', $categories[0]['description']);
        self::assertSame('Accessoires', $categories[1]['description']);
    }

    public function testCategorySearchReturnsPaginatedMatches(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->exec(
            'CREATE TABLE category (
                id INTEGER PRIMARY KEY,
                name TEXT NOT NULL,
                description TEXT,
                created_at TEXT
            );
            INSERT INTO category (name, description) VALUES
                ("Papeterie", "Fournitures"),
                ("Bureau", "Accessoires"),
                ("Cartes", "Fournitures")'
        );

        $service = new CategoryService(
            new Category($db),
            new ListService($db)
        );
        $result = $service->searchCategories('Fournitures', 1, 1);

        self::assertSame(2, $result['total']);
        self::assertSame(2, $result['last_page']);
        self::assertSame('Cartes', $result['data'][0]['name']);
    }

    public function testProductsCanBeSortedBySellingPriceDescending(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->exec(
            'CREATE TABLE category (
                id INTEGER PRIMARY KEY,
                name TEXT NOT NULL
            );
            CREATE TABLE product (
                id INTEGER PRIMARY KEY,
                category_id INTEGER NOT NULL,
                sku TEXT NOT NULL,
                name TEXT NOT NULL,
                description TEXT,
                purchase_price INTEGER NOT NULL,
                selling_price INTEGER NOT NULL,
                stock_quantity INTEGER NOT NULL,
                stock_alert_threshold INTEGER NOT NULL,
                is_active INTEGER NOT NULL
            );
            INSERT INTO category (id, name) VALUES (1, "Papeterie");
            INSERT INTO product (
                category_id, sku, name, purchase_price, selling_price,
                stock_quantity, stock_alert_threshold, is_active
            ) VALUES
                (1, "SKU-1", "Cahier", 100, 150, 5, 1, 1),
                (1, "SKU-2", "Stylo", 200, 300, 10, 2, 1)'
        );

        $service = new ProductService(new Product($db), new Category($db));
        $products = $service->getAllProducts('selling_price', 'DESC');

        self::assertSame('Stylo', $products[0]['name']);
        self::assertSame('Cahier', $products[1]['name']);
    }

    public function testProductSearchReturnsJoinedAndPaginatedResults(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->exec(
            'CREATE TABLE category (
                id INTEGER PRIMARY KEY,
                name TEXT NOT NULL
            );
            CREATE TABLE product (
                id INTEGER PRIMARY KEY,
                category_id INTEGER NOT NULL,
                sku TEXT NOT NULL,
                name TEXT NOT NULL,
                description TEXT,
                purchase_price INTEGER NOT NULL,
                selling_price INTEGER NOT NULL,
                stock_quantity INTEGER NOT NULL,
                stock_alert_threshold INTEGER NOT NULL,
                is_active INTEGER NOT NULL
            );
            INSERT INTO category (id, name) VALUES
                (1, "Papeterie"),
                (2, "Bureau");
            INSERT INTO product (
                category_id, sku, name, description, purchase_price,
                selling_price, stock_quantity, stock_alert_threshold, is_active
            ) VALUES
                (1, "SKU-1", "Cahier", "Papier", 100, 150, 5, 1, 1),
                (2, "SKU-2", "Stylo", "Encre", 200, 300, 10, 2, 1)'
        );

        $service = new ProductService(new Product($db), new Category($db));
        $result = $service->searchProducts('', 1, 1, 'category_name', 'ASC');

        self::assertSame(2, $result['total']);
        self::assertSame(2, $result['last_page']);
        self::assertSame('Bureau', $result['data'][0]['category_name']);
        self::assertSame('Stylo', $result['data'][0]['name']);
    }
}

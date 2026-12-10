
<?php

/**
 * Application routes.
 *
 * @var \flight\net\Router $router
 * @var \flight\Engine<object> $app
 * @var \App\Utils\Config $config
 */

use App\Controller\DashboardController;
use App\Controller\CategoryController;
use App\Controller\ProductController;
use App\Controller\CustomerController;
use App\Controller\OrderController;
use App\Controller\Api\CategoryControllerApi;
use App\Controller\Api\CustomerControllerApi;
use App\Controller\Api\OrderControllerApi;
use App\Controller\Api\ProductControllerApi;
use App\Middleware\RoleMiddleware;
use App\Controller\AuthController;
use App\Controller\HomeController;
use App\Controller\PostController;
use App\Middleware\AuthMiddleware;
use App\Middleware\SecurityHeadersMiddleware;
use App\Utils\DatabaseFactory;
use flight\net\Router;

$router->group('', function (Router $router) use ($config) {

    $router->get('/', [HomeController::class, 'index']);

    if (DatabaseFactory::isEnabled($config)) {

        $router->get('/posts', [PostController::class, 'index']);

        $router->get(
            '/posts/@id:[0-9]+',
            [PostController::class, 'show']
        );

        $router->group('/api', function (Router $router) {

            $router->get('/posts', [PostController::class, 'apiIndex']);

            $router->get(
                '/posts/@id:[0-9]+',
                [PostController::class, 'apiShow']
            );
        });
    }
}, [SecurityHeadersMiddleware::class]);

$router->group('/api', function (Router $router) {
    $router->get('/customers', [CustomerControllerApi::class, 'index']);
    $router->get('/products', [ProductControllerApi::class, 'index']);
    $router->get('/categories', [CategoryControllerApi::class, 'index']);
    $router->get('/orders', [OrderControllerApi::class, 'index']);
}, [
    SecurityHeadersMiddleware::class,
    AuthMiddleware::class,
]);

$auth = new AuthController();

$router->group('', function (Router $router) use ($auth) {

    $router->get('/login', [$auth, 'login']);
    $router->post('/login', [$auth, 'authenticate']);

    $router->get('/register', [$auth, 'register']);
    $router->post('/register', [$auth, 'store']);

    $router->post('/logout', [$auth, 'logout']);
}, [SecurityHeadersMiddleware::class]);

$router->group('', function (Router $router) {
    $router->get('/dashboard', [
        DashboardController::class,
        'index'
    ]);
}, [
    SecurityHeadersMiddleware::class,
    AuthMiddleware::class
]);

$router->group('', function (Router $router) {
    $router->post('/orders/@id:[0-9]+/cancel', [OrderController::class, 'cancel']);
}, [
    SecurityHeadersMiddleware::class,
    AuthMiddleware::class,
    static function (array $params = []) {
        (new RoleMiddleware(['MANAGER']))->before($params);
    }
]);

$router->group('', function (Router $router) {
    $router->get('/orders', [OrderController::class, 'index']);
    $router->get('/orders/create', [OrderController::class, 'create']);
    $router->post('/orders', [OrderController::class, 'store']);

    $router->get('/orders/@id:[0-9]+', [OrderController::class, 'show']);
    $router->post('/orders/@id:[0-9]+/status', [OrderController::class, 'changeStatus']);
    $router->get('/orders/@id:[0-9]+/edit', [OrderController::class, 'edit']);
    $router->post('/orders/@id:[0-9]+/update', [OrderController::class, 'update']);
    $router->post('/orders/@id:[0-9]+/delete', [OrderController::class, 'delete']);
}, [
    SecurityHeadersMiddleware::class,
    AuthMiddleware::class
]);

$router->group('', function (Router $router) {
    $router->get('/admin-test', function () {
        echo 'Bienvenue dans la zone ADMIN !';
    });
}, [
    SecurityHeadersMiddleware::class,
    AuthMiddleware::class,
    new RoleMiddleware(['ADMIN'])
]);


$customerController = new CustomerController();

$router->group('', function (Router $router) use ($customerController) {

    $router->get('/customers', [
        $customerController,
        'index'
    ]);

    $router->get('/customers/create', [
        $customerController,
        'create'
    ]);

    $router->post('/customers', [
        $customerController,
        'store'
    ]);

    $router->get('/customers/@id:[0-9]+', [
        $customerController,
        'show'
    ]);

    $router->get('/customers/@id:[0-9]+/edit', [
        $customerController,
        'edit'
    ]);

    $router->post('/customers/@id:[0-9]+/update', [
        $customerController,
        'update'
    ]);

    $router->post('/customers/@id:[0-9]+/delete', [
        $customerController,
        'delete'
    ]);
}, [
    SecurityHeadersMiddleware::class,
    AuthMiddleware::class
]);

$categoryController = new CategoryController();

$router->group('', function (Router $router) use ($categoryController) {
    $router->get('/categories', [$categoryController, 'index']);
    $router->get('/categories/create', [$categoryController, 'create']);
    $router->post('/categories', [$categoryController, 'store']);

    $router->get('/categories/@id:[0-9]+', [$categoryController, 'show']);
    $router->get('/categories/@id:[0-9]+/edit', [$categoryController, 'edit']);
    $router->post('/categories/@id:[0-9]+/update', [$categoryController, 'update']);
    $router->post('/categories/@id:[0-9]+/delete', [$categoryController, 'delete']);
}, [
    SecurityHeadersMiddleware::class,
    AuthMiddleware::class
]);

$productController = new ProductController();

$router->group('', function (Router $router) use ($productController) {
    $router->get('/products', [$productController, 'index']);
    $router->get('/products/create', [$productController, 'create']);
    $router->post('/products', [$productController, 'store']);

    $router->get('/products/@id:[0-9]+', [$productController, 'show']);
    $router->get('/products/@id:[0-9]+/edit', [$productController, 'edit']);

    $router->post('/products/@id:[0-9]+/update', [$productController, 'update']);
    $router->post('/products/@id:[0-9]+/status', [$productController, 'changeStatus']);
    $router->post('/products/@id:[0-9]+/delete', [$productController, 'delete']);
}, [
    SecurityHeadersMiddleware::class,
    AuthMiddleware::class
]);

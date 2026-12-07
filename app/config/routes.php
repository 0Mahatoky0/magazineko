
<?php

/**
 * Application routes.
 *
 * @var \flight\net\Router $router
 * @var \flight\Engine<object> $app
 * @var \App\Utils\Config $config
 */

use App\Controller\DashboardController;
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
    $router->get('/admin-test', function () {
        echo 'Bienvenue dans la zone ADMIN !';
    });
}, [
    SecurityHeadersMiddleware::class,
    AuthMiddleware::class,
    new RoleMiddleware(['ADMIN'])
]);

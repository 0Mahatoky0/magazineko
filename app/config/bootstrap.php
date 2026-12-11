<?php

use flight\Session;

/**
 * Application bootstrap — one robust layout only.
 *
 * Flow:
 *   public/index.php
 *     → vendor/autoload
 *     → load .env → $_ENV
 *     → Flight::app()
 *     → config.php (literals) + Config::mergeEnv
 *     → apply flight.* / timezone / CSP nonce
 *     → services.php (Tracy, SimplePdo, Twig, Session, Dice)
 *     → routes.php
 *     → $app->start()
 */

$ds = DIRECTORY_SEPARATOR;
$projectRoot = dirname(__DIR__, 2);

require $projectRoot . $ds . 'vendor' . $ds . 'autoload.php';

use App\Utils\Config;
use App\Utils\Env;

// Layer 1: .env / real environment (secrets + deploy overrides)
Env::load($projectRoot . $ds . '.env');

$configPath = __DIR__ . $ds . 'config.php';
if (file_exists($configPath) === false) {
    Flight::halt(
        500,
        'Config file not found. Copy app/config/config_sample.php to app/config/config.php'
    );
}

// Prefer instance over static facade for testability
$app = Flight::app();

// Layer 2: literal config.php (Runway config:set / config:get safe)
$fileConfig = require $configPath;

// Layer 3: merge — env wins for mapped keys when set
$merged = Config::mergeEnv($fileConfig, $_ENV);
$config = new Config($merged);

// Side effects from config (not inside the return array)
$timezone = (string) $config->get('app.timezone', 'UTC');
if ($timezone !== '') {
    date_default_timezone_set($timezone);
}

if (function_exists('mb_internal_encoding') === true) {
    mb_internal_encoding('UTF-8');
}

error_reporting(E_ALL);

// Flight core settings from merged Config
$app->set('flight.base_url', $config->baseUrl());
$app->set('flight.case_sensitive', false);
$app->set('flight.log_errors', true);
// Always handle errors via Flight's generic error handler so technical traces are never leaked
$app->set('flight.handle_errors', true);
$app->set('flight.views.path', __DIR__ . $ds . '..' . $ds . 'views');
$app->set('flight.views.extension', '.twig');
$app->set('flight.content_length', false);
// Harden: do not allow X-HTTP-Method-Override / _method spoofing unless you need it
$app->set('flight.allow_method_override', false);
// Harden: keep native View templates inside flight.views.path (Twig has its own loader root).
// Harmless on older core that ignores the key; applied when flightphp/core supports it.
$app->set('flight.views.restrict_to_path', true);

// CSP nonce per request (used by SecurityHeadersMiddleware + Twig globals)
$nonce = bin2hex(random_bytes(16));
$app->set('csp_nonce', $nonce);

// Expose project root for commands/services that need filesystem paths
$app->set('app.project_root', $projectRoot);

// Services: Tracy, DB, Twig, Session, Dice + container handler
require __DIR__ . $ds . 'services.php';

$router = $app->router();
require __DIR__ . $ds . 'routes.php';

$app->register('session', Session::class);

$app->map('notFound', function () use ($app) {
    $request = $app->request();

    $app->response()
        ->clearBody()
        ->status(404);

    $app->render('errors/404.twig', [
        'url' => $request->url,
        'csp_nonce' => $app->get('csp_nonce'),
    ]);
});

$app->map('error', function (\Throwable $e) use ($app) {
    error_log(sprintf(
        '[Magazineko] Uncaught %s: %s in %s:%d%s%s',
        get_class($e),
        $e->getMessage(),
        $e->getFile(),
        $e->getLine(),
        PHP_EOL,
        $e->getTraceAsString()
    ));

    $request = $app->request();
    $path = parse_url((string) $request->url, PHP_URL_PATH) ?: '/';
    $accept = (string) ($request->getHeader('Accept') ?? '');
    $wantsJson = strpos($path, '/api/') === 0
        || (stripos($accept, 'application/json') !== false && stripos($accept, 'text/html') === false);

    $genericMessage = 'Une erreur technique inattendue est survenue. Veuillez réessayer plus tard.';

    if ($wantsJson) {
        $app->response()->clearBody();
        $app->json([
            'success' => false,
            'error' => $genericMessage,
        ], 500);
        return;
    }

    $app->response()
        ->clearBody()
        ->status(500);

    try {
        $app->render('errors/500.twig', [
            'csp_nonce' => $app->get('csp_nonce'),
        ]);
    } catch (\Throwable $renderError) {
        error_log('[Magazineko] Error rendering 500 view: ' . $renderError->getMessage());
        $app->response()
            ->clearBody()
            ->status(500)
            ->write('<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><title>Erreur 500</title></head><body><h1>Une erreur est survenue</h1><p>' . $genericMessage . '</p></body></html>');
    }
});

$app->start();

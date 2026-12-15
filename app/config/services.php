<?php

/**
 * Services + Dice DI wiring.
 *
 * Bootstrap (web) provides:
 *   @var \flight\Engine<object> $app
 *   @var \App\Utils\Config      $config
 *   @var string                 $projectRoot
 *   @var string                 $ds
 *   @var string                 $nonce
 *
 * Runway 1.x also requires this file after loading config.php, with $config as
 * the raw array and no $app. Skip full wiring in that CLI context.
 */

use App\Utils\Config;
use App\Utils\DatabaseFactory;
use Dice\Dice;
use flight\database\SimplePdo;
use flight\debug\tracy\TracyExtensionLoader;
use flight\Engine;
use flight\Session;
use Tracy\Debugger;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use App\Service\Flash;
use App\Service\PasswordResetMailerInterface;
use App\Service\SimulatedPasswordResetMailer;

// Runway loads config.php then services.php for config:get/set. No Engine yet.
if (!isset($app) || !($app instanceof Engine) || !($config instanceof Config)) {
    return;
}

// ---------------------------------------------------------------------------
// Tracy
// ---------------------------------------------------------------------------
$logDir = $projectRoot . $ds . 'app' . $ds . 'log';
if (!is_dir($logDir)) {
    mkdir($logDir, 0775, true);
}

// Never expose Tracy BlueScreen / debug bar in HTTP responses (log-only production mode)
Debugger::enable(Debugger::Production);
Debugger::$logDirectory = $logDir;
Debugger::$strictMode = true;

// ---------------------------------------------------------------------------
// Database (SimplePdo) — optional if driver is empty
// ---------------------------------------------------------------------------
$db = null;
if (DatabaseFactory::isEnabled($config)) {
    $db = DatabaseFactory::create($config);
    // Optional Flight::db() for ecosystem code; app layer should inject SimplePdo
    $app->map('db', function () use ($db) {
        return $db;
    });
}

// ---------------------------------------------------------------------------
// Twig
// ---------------------------------------------------------------------------
$viewsPath = $projectRoot . $ds . 'app' . $ds . 'views';
$twigCache = $projectRoot . $ds . 'app' . $ds . 'cache' . $ds . 'twig';
if (!is_dir($twigCache)) {
    mkdir($twigCache, 0775, true);
}

$loader = new FilesystemLoader($viewsPath);
$twig = new Environment($loader, [
    'cache' => $config->isDebug() ? false : $twigCache,
    'debug' => $config->isDebug(),
    'auto_reload' => $config->isDebug(),
]);

$twig->addGlobal('csp_nonce', $nonce);
$twig->addGlobal('app_env', $config->env());
// Always trailing slash so {{ base_url }}posts joins correctly under subpaths
$twig->addGlobal('base_url', $config->baseUrl());

// ---------------------------------------------------------------------------
// Session (flightphp/session)
// ---------------------------------------------------------------------------
$sessionOptions = [
    'prefix' => (string) $config->get('session.prefix', 'flight_sess_'),
    'auto_commit' => true,
];
$savePath = $config->get('session.save_path');
if ($savePath !== null && $savePath !== '') {
    $sessionOptions['save_path'] = (string) $savePath;
}
// Defer session start on CLI
if (PHP_SAPI === 'cli') {
    $sessionOptions['start_session'] = false;
}
$session = new Session($sessionOptions);
$app->map('session', function () use ($session) {
    return $session;
});
// ---------------------------------------------------------------------------
// Dice + Engine substitutions (required — see Flight DI docs)
// ---------------------------------------------------------------------------
$container = new Dice();

$passwordResetMailer = new SimulatedPasswordResetMailer(
    $logDir . $ds . 'password_resets.log',
    $logDir . $ds . 'password_resets.json'
);

// Critical: reuse the same Engine instance; do not construct a new one
$substitutions = [
    Engine::class => $app,
    Config::class => $config,
    Environment::class => $twig,
    Session::class => $session,
    PasswordResetMailerInterface::class => $passwordResetMailer,
    SimulatedPasswordResetMailer::class => $passwordResetMailer,
];

if ($db instanceof SimplePdo) {
    $substitutions[SimplePdo::class] = $db;
}

$container = $container->addRule('*', [
    'substitutions' => $substitutions,
]);

// Shared rules for classes resolved by name (belt + suspenders)
$container = $container->addRule(Config::class, ['shared' => true]);
$container = $container->addRule(Environment::class, ['shared' => true]);
$container = $container->addRule(Session::class, ['shared' => true]);
$container = $container->addRule(
    Flash::class,
    ['shared' => true]
);
$container = $container->addRule(
    PasswordResetMailerInterface::class,
    ['shared' => true]
);
$container = $container->addRule(
    SimulatedPasswordResetMailer::class,
    ['shared' => true]
);
if ($db instanceof SimplePdo) {
    $container = $container->addRule(SimplePdo::class, ['shared' => true]);
}

// Map Flight render → Twig (single documented view path)
$app->map('render', function (string $template, array $data = []) use (
    $app,
    $twig,
    $container
) {
    if (substr($template, -5) !== '.twig') {
        $template .= '.twig';
    }

    $flash = $container->create(Flash::class);

    if (!array_key_exists('flash_messages', $data)) {
        $data['flash_messages'] = $flash->consumeMessages();
    }
    if (!array_key_exists('flash_errors', $data)) {
        $data['flash_errors'] = $flash->consumeErrors();
    }
    if (!array_key_exists('flash_old', $data)) {
        $data['flash_old'] = $flash->consumeOld();
    }

    $app->response()->write($twig->render($template, $data));
});
$app->registerContainerHandler(function ($class, $params) use ($container) {
    return $container->create($class, $params);
});
$requestPath = parse_url(Flight::request()->url, PHP_URL_PATH) ?: '/';
$twig->addGlobal('app_path', $requestPath);
// Helper for non-route code: $app->make(SomeClass::class)
$app->map('make', function ($class, $params = []) use ($container) {
    return $container->create($class, $params);
});

<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\PasswordResetController;
use App\Repository\PasswordResetRepository;
use App\Service\Flash;
use App\Service\PasswordResetMailerInterface;
use App\Service\PasswordResetService;
use App\Service\SimulatedPasswordResetMailer;
use App\Utils\Config;
use ArrayObject;
use DateTimeImmutable;
use DateTimeZone;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Request;
use flight\Session;
use flight\util\Collection;
use PDO;
use PHPUnit\Framework\TestCase;

final class PasswordResetControllerTest extends TestCase
{
    private SimplePdo $db;

    /** @var ArrayObject<int, string> */
    private ArrayObject $sentUrls;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->db->exec('PRAGMA foreign_keys = ON');

        $this->db->exec(
            'CREATE TABLE role (id INTEGER PRIMARY KEY, name TEXT NOT NULL UNIQUE)'
        );
        $this->db->exec(
            'CREATE TABLE user (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                role_id INTEGER NOT NULL,
                username TEXT NOT NULL UNIQUE,
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                first_name TEXT NOT NULL,
                last_name TEXT NOT NULL,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL DEFAULT (datetime(\'now\')),
                updated_at TEXT NOT NULL DEFAULT (datetime(\'now\'))
            )'
        );
        $this->db->exec(
            'CREATE TABLE password_reset (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                email TEXT NOT NULL,
                token_hash TEXT NOT NULL UNIQUE,
                expires_at TEXT NOT NULL,
                used_at TEXT,
                created_at TEXT NOT NULL DEFAULT (datetime(\'now\'))
            )'
        );
        $this->db->exec(
            'CREATE TABLE password_reset_attempt (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email TEXT NOT NULL,
                ip_address TEXT,
                created_at TEXT NOT NULL DEFAULT (datetime(\'now\'))
            )'
        );

        $this->db->exec("INSERT INTO role (id, name) VALUES (1, 'USER')");
        $stmt = $this->db->prepare(
            'INSERT INTO user (id, role_id, username, email, password_hash, first_name, last_name, is_active)
             VALUES (1, 1, :username, :email, :hash, :first, :last, 1)'
        );
        $stmt->execute([
            'username' => 'alice',
            'email' => 'alice@example.com',
            'hash' => password_hash('ancien-mdp-123', PASSWORD_DEFAULT),
            'first' => 'Alice',
            'last' => 'Martin',
        ]);

        $this->sentUrls = new ArrayObject();
    }

    public function testShowForgotFormRendersTemplateWithCsrfToken(): void
    {
        $session = $this->createFakeSession();
        $flash = new Flash($session);

        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['render', 'redirect', 'request'])
            ->getMock();

        $app->expects(self::once())
            ->method('render')
            ->with(
                'auth/forgot_password',
                self::callback(static function (array $data): bool {
                    return isset($data['csrf_token'])
                        && is_string($data['csrf_token'])
                        && strlen($data['csrf_token']) === 64;
                })
            );

        $controller = $this->makeController($app, $session, $flash);
        $controller->showForgotForm();
    }

    public function testShowForgotFormDisplaysAndConsumesDevResetUrlInDebugMode(): void
    {
        $session = $this->createFakeSession([
            'dev_password_reset_url' => 'http://localhost:8000/reset-password?token=xyz',
        ]);
        $flash = new Flash($session);

        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['render', 'redirect', 'request'])
            ->getMock();

        $app->expects(self::once())
            ->method('render')
            ->with(
                'auth/forgot_password',
                self::callback(static function (array $data): bool {
                    return ($data['dev_reset_url'] ?? null) === 'http://localhost:8000/reset-password?token=xyz'
                        && ($data['show_simulated_inbox'] ?? false) === true;
                })
            );

        $this->makeController($app, $session, $flash, true)->showForgotForm();
        self::assertNull($session->get('dev_password_reset_url'));
    }

    public function testHandleForgotFormProducesIdenticalFlashForExistingAndUnknownEmails(): void
    {
        $existingOutcome = $this->submitForgotForm('alice@example.com', true);
        $unknownOutcome = $this->submitForgotForm('unknown@example.com', true);

        self::assertSame($existingOutcome['redirect'], $unknownOutcome['redirect']);
        self::assertSame($existingOutcome['messages'], $unknownOutcome['messages']);
        self::assertCount(1, $this->sentUrls);
    }

    public function testHandleForgotFormRejectsInvalidCsrfToken(): void
    {
        $outcome = $this->submitForgotForm('alice@example.com', false);

        self::assertSame('/forgot-password', $outcome['redirect']);
        self::assertSame('error', $outcome['messages'][0]['type']);
        self::assertCount(0, $this->sentUrls);
    }

    public function testShowResetFormAndHandleResetFormCompleteSingleUseFlow(): void
    {
        $this->submitForgotForm('alice@example.com', true);
        self::assertCount(1, $this->sentUrls);

        $sentUrl = $this->sentUrls[0] ?? null;
        self::assertIsString($sentUrl);
        $query = parse_url($sentUrl, PHP_URL_QUERY);
        self::assertIsString($query);
        parse_str($query, $params);
        $rawToken = $params['token'] ?? '';
        self::assertIsString($rawToken);
        $token = $rawToken;
        self::assertNotSame('', $token);

        // Step 1: GET /reset-password?token=... renders valid form
        $session = $this->createFakeSession();
        $flash = new Flash($session);
        $request = new Request();
        $request->query = new Collection(['token' => $token]);

        $appGet = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['render', 'redirect', 'request'])
            ->getMock();
        $appGet->method('request')->willReturn($request);
        $appGet->expects(self::once())
            ->method('render')
            ->with(
                'auth/reset_password',
                self::callback(static function (array $data) use ($token): bool {
                    return ($data['token_valid'] ?? false) === true
                        && ($data['token'] ?? '') === $token
                        && is_string($data['csrf_token'] ?? null);
                })
            );

        $this->makeController($appGet, $session, $flash)->showResetForm();

        // Step 2: POST /reset-password resets password and redirects to /login
        $sessionPost = $this->createFakeSession(['csrf_token' => 'valid-csrf']);
        $flashPost = new Flash($sessionPost);
        $postRequest = new Request();
        $postRequest->data = new Collection([
            'token' => $token,
            'password' => 'nouveau-mdp-999',
            'password_confirmation' => 'nouveau-mdp-999',
            'csrf_token' => 'valid-csrf',
        ]);

        $appPost = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['render', 'redirect', 'request'])
            ->getMock();
        $appPost->method('request')->willReturn($postRequest);
        $appPost->expects(self::once())->method('redirect')->with('/login');

        $this->makeController($appPost, $sessionPost, $flashPost)->handleResetForm();

        $messages = $flashPost->consumeMessages();
        self::assertSame('success', $messages[0]['type']);

        $stmt = $this->db->query('SELECT password_hash FROM user WHERE id = 1');
        self::assertNotFalse($stmt);
        $newHash = $stmt->fetchColumn();
        self::assertIsString($newHash);
        self::assertTrue(password_verify('nouveau-mdp-999', $newHash));

        // Step 3: Re-visiting GET /reset-password with same token now shows invalid token
        $sessionAfter = $this->createFakeSession();
        $flashAfter = new Flash($sessionAfter);
        $appAfter = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['render', 'redirect', 'request'])
            ->getMock();
        $appAfter->method('request')->willReturn($request);
        $appAfter->expects(self::once())
            ->method('render')
            ->with(
                'auth/reset_password',
                self::callback(static function (array $data): bool {
                    return ($data['token_valid'] ?? true) === false
                        && ($data['token'] ?? null) === '';
                })
            );

        $this->makeController($appAfter, $sessionAfter, $flashAfter)->showResetForm();
    }

    public function testHandleForgotFormEnforcesRateLimit(): void
    {
        for ($i = 0; $i < PasswordResetService::MAX_REQUESTS_PER_EMAIL; $i++) {
            $ok = $this->submitForgotForm('alice@example.com', true);
            self::assertSame('success', $ok['messages'][0]['type']);
        }

        $blocked = $this->submitForgotForm('alice@example.com', true);
        self::assertSame('/forgot-password', $blocked['redirect']);
        self::assertSame('error', $blocked['messages'][0]['type']);
        self::assertSame(PasswordResetService::RATE_LIMIT_MESSAGE, $blocked['messages'][0]['message']);
    }

    public function testShowForgotFormRedirectsWhenAlreadyAuthenticated(): void
    {
        $session = $this->createFakeSession(['user_id' => 1]);
        $flash = new Flash($session);

        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['render', 'redirect', 'request'])
            ->getMock();
        $app->expects(self::once())->method('redirect')->with('/dashboard');
        $app->expects(self::never())->method('render');

        $this->makeController($app, $session, $flash)->showForgotForm();
    }

    public function testShowSimulatedInboxRendersEmailsInDebugAndHaltsInProduction(): void
    {
        $suffix = uniqid('', true);
        $logPath = sys_get_temp_dir() . '/magazineko_ctrl_mail_' . $suffix . '.log';
        $inboxPath = sys_get_temp_dir() . '/magazineko_ctrl_mail_' . $suffix . '.json';
        $simulatedMailer = new SimulatedPasswordResetMailer($logPath, $inboxPath);
        $simulatedMailer->sendResetLink(
            'alice@example.com',
            'Alice',
            'http://localhost:8000/reset-password?token=abc',
            '2026-12-15 10:30:00 UTC'
        );

        try {
            $session = $this->createFakeSession();
            $flash = new Flash($session);

            $appDebug = $this->getMockBuilder(Engine::class)
                ->disableOriginalConstructor()
                ->addMethods(['render', 'redirect', 'request', 'halt'])
                ->getMock();
            $appDebug->expects(self::once())
                ->method('render')
                ->with(
                    'auth/simulated_inbox',
                    self::callback(static function (array $data): bool {
                        $emails = $data['emails'] ?? [];
                        return is_array($emails)
                            && count($emails) === 1
                            && ($emails[0]['to'] ?? '') === 'alice@example.com'
                            && is_string($data['csrf_token'] ?? null);
                    })
                );

            $this->makeController($appDebug, $session, $flash, true, $simulatedMailer)
                ->showSimulatedInbox();

            $appProd = $this->getMockBuilder(Engine::class)
                ->disableOriginalConstructor()
                ->addMethods(['render', 'redirect', 'request', 'halt'])
                ->getMock();
            $appProd->expects(self::once())->method('halt')->with(404, 'Page introuvable.');
            $appProd->expects(self::never())->method('render');

            $this->makeController($appProd, $session, $flash, false, $simulatedMailer)
                ->showSimulatedInbox();
        } finally {
            @unlink($logPath);
            @unlink($inboxPath);
        }
    }

    public function testClearSimulatedInboxClearsMessagesInDebug(): void
    {
        $suffix = uniqid('', true);
        $logPath = sys_get_temp_dir() . '/magazineko_ctrl_clear_' . $suffix . '.log';
        $inboxPath = sys_get_temp_dir() . '/magazineko_ctrl_clear_' . $suffix . '.json';
        $simulatedMailer = new SimulatedPasswordResetMailer($logPath, $inboxPath);
        $simulatedMailer->sendResetLink(
            'alice@example.com',
            'Alice',
            'http://localhost:8000/reset-password?token=abc',
            '2026-12-15 10:30:00 UTC'
        );

        try {
            $session = $this->createFakeSession(['csrf_token' => 'clear-csrf']);
            $flash = new Flash($session);
            $request = new Request();
            $request->data = new Collection(['csrf_token' => 'clear-csrf']);

            $app = $this->getMockBuilder(Engine::class)
                ->disableOriginalConstructor()
                ->addMethods(['render', 'redirect', 'request', 'halt'])
                ->getMock();
            $app->method('request')->willReturn($request);
            $app->expects(self::once())->method('redirect')->with('/dev/emails');

            $this->makeController($app, $session, $flash, true, $simulatedMailer)
                ->clearSimulatedInbox();

            self::assertSame([], $simulatedMailer->readInbox());
        } finally {
            @unlink($logPath);
            @unlink($inboxPath);
        }
    }

    /**
     * @return array{redirect: ?string, messages: array<int, array<string, mixed>>}
     */
    private function submitForgotForm(string $email, bool $validCsrf): array
    {
        $session = $this->createFakeSession(['csrf_token' => 'csrf-secret']);
        $flash = new Flash($session);

        $request = new Request();
        $request->ip = '127.0.0.1';
        $request->scheme = 'http';
        $request->host = 'localhost:8000';
        $request->data = new Collection([
            'email' => $email,
            'csrf_token' => $validCsrf ? 'csrf-secret' : 'wrong-token',
        ]);

        $redirectTarget = null;
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['render', 'redirect', 'request'])
            ->getMock();
        $app->method('request')->willReturn($request);
        $app->expects(self::once())
            ->method('redirect')
            ->willReturnCallback(static function (string $target) use (&$redirectTarget): void {
                $redirectTarget = $target;
            });

        $this->makeController($app, $session, $flash)->handleForgotForm();

        return [
            'redirect' => $redirectTarget,
            'messages' => $flash->consumeMessages(),
        ];
    }

    private function makeController(
        Engine $app,
        Session $session,
        Flash $flash,
        bool $debug = true,
        ?SimulatedPasswordResetMailer $simulatedMailer = null
    ): PasswordResetController {
        $mailer = new class($this->sentUrls) implements PasswordResetMailerInterface {
            /** @var ArrayObject<int, string> */
            private ArrayObject $urls;

            /**
             * @param ArrayObject<int, string> $urls
             */
            public function __construct(ArrayObject $urls)
            {
                $this->urls = $urls;
            }

            public function sendResetLink(
                string $email,
                string $firstName,
                string $resetUrl,
                string $expiresAt
            ): void {
                $this->urls->append($resetUrl);
            }
        };

        $service = new PasswordResetService(
            new PasswordResetRepository($this->db),
            $mailer,
            static function (): DateTimeImmutable {
                return new DateTimeImmutable('2026-12-15 10:00:00', new DateTimeZone('UTC'));
            }
        );

        return new PasswordResetController(
            $app,
            $service,
            new Config(['app' => ['base_url' => '/', 'debug' => $debug]]),
            $flash,
            $session,
            $simulatedMailer
        );
    }

    /**
     * @param array<string, mixed> $initialData
     */
    private function createFakeSession(array $initialData = []): Session
    {
        return new class($initialData) extends Session {
            /** @var array<string, mixed> */
            private array $store;

            /**
             * @param array<string, mixed> $initialData
             */
            public function __construct(array $initialData)
            {
                parent::__construct(['start_session' => false, 'test_mode' => true]);
                $this->store = $initialData;
            }

            /**
             * @return mixed
             */
            public function get(string $key, $default = null)
            {
                return $this->store[$key] ?? $default;
            }

            /**
             * @param mixed $value
             */
            public function set(string $key, $value): self
            {
                $this->store[$key] = $value;

                return $this;
            }

            public function delete(string $key): self
            {
                unset($this->store[$key]);

                return $this;
            }
        };
    }
}

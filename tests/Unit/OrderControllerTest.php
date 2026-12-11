<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\OrderController;
use App\Service\Flash;
use App\Service\OrderService;
use flight\Engine;
use flight\Session;
use Flight;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class OrderControllerTest extends TestCase
{
    public function testShowPassesEditableStatusesToTheOrderDetailsView(): void
    {
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['render'])
            ->getMock();
        $app->expects(self::once())
            ->method('render')
            ->with(
                'orders/show',
                self::callback(static function (array $data): bool {
                    return ($data['user_statuses'] ?? null) === OrderService::USER_STATUSES;
                })
            );

        $session = $this->getMockBuilder(Session::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get'])
            ->getMock();
        $session->method('get')->with('user_id')->willReturn(7);

        $flash = $this->createMock(Flash::class);
        $flash->method('consumeMessages')->willReturn([]);

        $orderService = $this->createMock(OrderService::class);
        $orderService->method('getOrderById')
            ->with(42, 7)
            ->willReturn(['id' => 42, 'user_id' => 7, 'status' => 'PENDING']);
        $orderService->method('isManager')->with(7)->willReturn(false);

        $controllerReflection = new ReflectionClass(OrderController::class);
        $controller = $controllerReflection->newInstanceWithoutConstructor();
        foreach ([
            'app' => $app,
            'session' => $session,
            'flash' => $flash,
            'orderService' => $orderService,
        ] as $propertyName => $value) {
            $controllerReflection->getProperty($propertyName)->setValue($controller, $value);
        }

        Flight::register('session', Session::class, [[
            'start_session' => false,
            'test_mode' => true,
        ]]);
        try {
            $controller->show(42);
        } finally {
            Flight::unregister('session');
        }
    }
}

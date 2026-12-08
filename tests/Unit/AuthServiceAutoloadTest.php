<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Service\AuthService;
use PHPUnit\Framework\TestCase;

class AuthServiceAutoloadTest extends TestCase
{
    public function testAuthServiceIsLoadedFromComposerAutoload(): void
    {
        $this->assertTrue(class_exists(AuthService::class));
    }
}

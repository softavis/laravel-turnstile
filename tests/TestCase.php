<?php

declare(strict_types=1);

namespace Softavis\LaravelTurnstile\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use Softavis\LaravelTurnstile\TurnstileServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [TurnstileServiceProvider::class];
    }
}

<?php

declare(strict_types=1);

namespace Softavis\LaravelTurnstile\Tests;

use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Softavis\LaravelTurnstile\TurnstileServiceProvider;
use Softavis\Turnstile\TurnstileVerifier;

final class ProviderTest extends TestCase
{
    public function test_discovery_and_publish_mapping(): void
    {
        $manifest = json_decode(file_get_contents(__DIR__.'/../composer.json'), true, flags: JSON_THROW_ON_ERROR);
        self::assertContains(TurnstileServiceProvider::class, $manifest['extra']['laravel']['providers']);
        self::assertTrue($this->app->bound(TurnstileVerifier::class));
        self::assertContains(config_path('turnstile.php'), ServiceProvider::pathsToPublish(TurnstileServiceProvider::class, 'turnstile-config'));
        self::assertTrue(config('turnstile.enabled'));
        self::assertNull(config('turnstile.secret'));
    }

    public function test_timeouts_can_be_overridden_without_caching_a_client(): void
    {
        self::assertSame(5.0, app('turnstile.http')->getConfig('timeout'));
        config(['turnstile.connect_timeout' => '0.5']);
        self::assertSame(0.5, app('turnstile.http')->getConfig('connect_timeout'));
        config(['turnstile.timeout' => 0]);
        $this->expectException(InvalidArgumentException::class);
        app('turnstile.http');
    }
}

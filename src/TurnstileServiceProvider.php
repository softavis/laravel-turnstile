<?php

declare(strict_types=1);

namespace Softavis\LaravelTurnstile;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\CurlHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Psr\Http\Client\ClientInterface;
use Softavis\Turnstile\HttpTurnstileVerifier;
use Softavis\Turnstile\TurnstileVerifier;

final class TurnstileServiceProvider extends ServiceProvider
{
    private const CONFIG = __DIR__.'/../config/turnstile.php';

    public function register(): void
    {
        $this->mergeConfigFrom(self::CONFIG, 'turnstile');

        $this->app->bindIf('turnstile.http', static fn (): ClientInterface => new Client([
            'handler' => HandlerStack::create(new CurlHandler),
            'timeout' => Settings::seconds('timeout'),
            'connect_timeout' => Settings::seconds('connect_timeout'),
            'curl' => [CURLOPT_FRESH_CONNECT => true],
        ]));

        $this->app->bindIf(TurnstileVerifier::class, static function (): TurnstileVerifier {
            /** @var ClientInterface $client */
            $client = app('turnstile.http');
            $factory = new HttpFactory;

            return new ConfiguredVerifier(new HttpTurnstileVerifier(
                Settings::text('secret'),
                $client,
                $factory,
                $factory,
            ));
        });
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'turnstile');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'turnstile');
        Blade::component(Widget::class, 'turnstile');

        if ($this->app->runningInConsole()) {
            $this->publishes([self::CONFIG => config_path('turnstile.php')], 'turnstile-config');
        }
    }
}

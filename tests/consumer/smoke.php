<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Blade;
use Illuminate\Validation\ValidationException;
use Softavis\LaravelTurnstile\Rules\Turnstile;
use Softavis\LaravelTurnstile\Testing\FakeVerifier;
use Softavis\Turnstile\Exception\TransportException;
use Softavis\Turnstile\TurnstileVerifier;
use Softavis\Turnstile\VerificationResult;

require __DIR__.'/vendor/autoload.php';

final class ProofRequest extends FormRequest
{
    public function rules(): array
    {
        return ['proof' => [Turnstile::make()->action('login')]];
    }
}

$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->configurationIsCached() || ! $app->bound(TurnstileVerifier::class)
    || ! is_file(config_path('turnstile.php'))
    || ! str_contains(Blade::render('<x-turnstile />'), 'data-sitekey="cached-public"')) {
    throw new RuntimeException('Discovery, publishing or cached Blade configuration failed.');
}

config(['turnstile.secret' => 'synthetic-secret']);
if (! ($app->make(TurnstileVerifier::class) instanceof TurnstileVerifier)) {
    throw new RuntimeException('Could not resolve the default verifier.');
}

$app['request']->merge(['proof' => 'synthetic']);
foreach ([new VerificationResult(true), new VerificationResult(false), new TransportException] as $index => $outcome) {
    $app->instance(TurnstileVerifier::class, $fake = new FakeVerifier($outcome));
    try {
        $app->make(ProofRequest::class);
        $actual = 0;
    } catch (ValidationException $e) {
        $actual = isset($e->errors()['proof']) ? 1 : -1;
    } catch (TransportException) {
        $actual = 2;
    }
    if ($index !== $actual || $fake->calls() !== 1) {
        throw new RuntimeException('Unexpected Form Request result.');
    }
}

echo 'Consumer passed on Laravel '.$app->version().PHP_EOL;

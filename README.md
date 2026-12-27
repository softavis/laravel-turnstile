# Softavis Turnstile for Laravel

![PHP](https://img.shields.io/badge/PHP-8.2%E2%80%938.5-777bb4)
[![License](https://img.shields.io/badge/license-MIT-blue)](LICENSE)
[![CI](https://github.com/softavis/laravel-turnstile/actions/workflows/ci.yml/badge.svg?branch=feature%2Finitial-laravel-integration)](https://github.com/softavis/laravel-turnstile/actions/workflows/ci.yml)

Validate a [Cloudflare Turnstile](https://developers.cloudflare.com/turnstile/) token in a Laravel request. The optional Blade component displays the widget. Only a server-side check can authorize continuing with the protected operation.

[softavis/turnstile](https://github.com/softavis/turnstile) implements Siteverify, token checks, response parsing and metadata comparisons. This package supplies Laravel configuration, dependency injection, validation and rendering. Symfony users can use the [Turnstile bundle](https://github.com/softavis/turnstile-bundle).

## Requirements and installation

| Laravel | PHP | Testbench for development |
| --- | --- | --- |
| 12 | 8.2–8.5 | 10 |
| 13 | 8.3–8.5 | 11 |

Enable PHP cURL, filter and JSON. Composer installs Guzzle, PSR-7 factories and the verification core. No JavaScript build is required for Blade or server validation.

This package is under review. To try the branch before a stable release, use a VCS repository in a development application.

```sh
composer config repositories.turnstile vcs https://github.com/softavis/laravel-turnstile
composer require softavis/laravel-turnstile:dev-feature/initial-laravel-integration
```

Laravel discovers `Softavis\LaravelTurnstile\TurnstileServiceProvider` automatically. If discovery is disabled, register that class in `bootstrap/providers.php`. Optionally publish the [configuration](config/turnstile.php).

```sh
php artisan vendor:publish --tag=turnstile-config
```

## Quick start

Create a widget in Cloudflare and restrict its allowed domains. Inject the public site key and the private server secret separately. Never share the secret or the full configuration with the browser.

```dotenv
TURNSTILE_ENABLED=true
TURNSTILE_SITE_KEY=your-public-site-key
TURNSTILE_SECRET=your-private-secret
TURNSTILE_EXPECTED_HOSTNAME=example.com
```

Place the component inside a POST form with `@csrf`.

```blade
<x-turnstile action="register" />
@error('cf-turnstile-response') <p>{{ $message }}</p> @enderror
```

In the controller, require the same action before performing the operation.

```php
use Softavis\LaravelTurnstile\Rules\Turnstile;

$request->validate([
    'cf-turnstile-response' => [Turnstile::make()->action('register')],
]);
```

The rule runs even when the field is absent. `new Turnstile()` uses the configured hostnames without an action requirement. Call the validator once. Repeating `passes()` or combining multiple verifiers can consume a token twice.

## Configuration and trust boundaries

| Environment variable | Default | Meaning |
| --- | --- | --- |
| `TURNSTILE_ENABLED` | `true` | Only explicit boolean `false` skips the rule and hides Blade widgets. |
| `TURNSTILE_SITE_KEY` | unset | Public key required for the default widget. |
| `TURNSTILE_SECRET` | unset | Required when resolving the default verifier. |
| `TURNSTILE_EXPECTED_HOSTNAME` | omitted | One hostname or a comma-separated allowlist. |
| `TURNSTILE_FORWARD_IP` | `false` | Forward Laravel's resolved client IP from the rule. |
| `TURNSTILE_TIMEOUT` | `5` | Total HTTP timeout in seconds. |
| `TURNSTILE_CONNECT_TIMEOUT` | `2` | Connection timeout in seconds. |

Use unquoted `true` or `false` for flags. Timeouts accept fractions of at least 0.001 seconds. Set `field` in the published file to change the default widget field and use that key in validation. No environment or debug mode changes the defaults.

Omitting the hostname variable leaves the global list empty. An empty environment string is invalid. Configure a list of strings in `expected_hostnames` or supply `TURNSTILE_EXPECTED_HOSTNAME=example.com,accounts.example.com`. The core compares exact hostnames case-insensitively. Subdomains need separate entries. Actions are case-sensitive. Missing required metadata fails verification.

A rule can narrow a global list. Adding an unlisted hostname raises an exception. Choose expectations in trusted server code. Never use an incoming Host header, action field or other client input to choose them. Configure trusted proxies before enabling IP forwarding.

When disabled, a separate Laravel `required` rule still requires input. Use the Turnstile rule alone if disabling should also remove the field requirement. Avoid `sometimes`, conditional exclusions and other validation shortcuts on protected fields. Missing credentials never enable a bypass. Direct use of the default verifier still requires configuration and throws when disabled.

## Form Requests and Validator

In a [Form Request](https://laravel.com/docs/13.x/validation#form-request-validation) protecting a form with `<x-turnstile field="proof" action="login" />`, define the following methods. Import `Softavis\LaravelTurnstile\Rules\Turnstile`.

```php
public function rules(): array
{
    return [
        'email' => ['required', 'email'],
        'proof' => [
            Turnstile::make()
                ->action('login')
                ->hostname('example.com', 'accounts.example.com')
                ->forwardIp(false),
        ],
    ];
}

public function messages(): array
{
    return ['proof.'.Turnstile::class => __('Please repeat verification.')];
}
```

Use `$request->safe()->except('proof')` when passing data to application services. Fluent methods return cloned rules. Override the default English `failed` message in `lang/vendor/turnstile/{locale}/validation.php`. The same rule works with the Validator facade.

```php
use Illuminate\Support\Facades\Validator;
use Softavis\LaravelTurnstile\Rules\Turnstile;

Validator::make($input, ['proof' => [new Turnstile()]])->validate();
```

## Direct verification and dependency injection

Inject `Softavis\Turnstile\TurnstileVerifier` into a controller or service. For a manually checked token, handle rejection before performing any side effects. Do this once per submission.

```php
use Softavis\Turnstile\TurnstileVerifier;
use Softavis\Turnstile\VerificationRequest;
use Illuminate\Validation\ValidationException;

public function check(TurnstileVerifier $verifier, string $token): void
{
    $result = $verifier->verify(new VerificationRequest(
        response: $token,
        expectedAction: 'login',
        expectedHostnames: ['example.com'],
    ));

    if (! $result->isAccepted()) {
        throw ValidationException::withMessages(['proof' => __('Verification failed.')]);
    }
}
```

The default binding applies the global hostname policy to direct calls. For direct use, explicitly supply `remoteIp` if needed. Override the interface in your container or pass a verifier to `new Turnstile($verifier)`. Custom verifiers are responsible for honoring the request and implementing any direct-call policy. To replace only the transport, bind a PSR-18 client to `turnstile.http`. Configure its own timeouts, disable redirects, retries and body logging. Laravel HTTP facade fakes do not intercept this client.

## Failure handling

Invalid, expired, duplicate, oversized and mismatched tokens produce validation failures. DNS errors, timeouts, unsuccessful HTTP statuses and malformed responses throw a `Softavis\Turnstile\Exception\TurnstileException`. Configuration mistakes throw separate exceptions. The package registers no exception handler.

Core 1.0 treats every well-formed `success: false` as rejection. This includes provider error codes for invalid secrets and internal errors. A rejection alone cannot distinguish those cases. Verify credentials during rollout and investigate sustained rejection rates.

An application can register a renderer inside `withExceptions` in `bootstrap/app.php`. Adjust the response format for your clients.

```php
use Illuminate\Foundation\Configuration\Exceptions;
use Softavis\Turnstile\Exception\TurnstileException;

->withExceptions(function (Exceptions $exceptions): void {
    $exceptions->dontFlash(['cf-turnstile-response', 'proof']);
    $exceptions->render(function (TurnstileException $e) {
        return response()->json(['message' => 'Verification temporarily unavailable.'], 503);
    });
})
```

## Blade widgets

```blade
<x-turnstile action="login" theme="dark" size="flexible" language="en"
    appearance="interaction-only" field="proof" id="login-check" class="my-4"
    :nonce="$cspNonce" />
```

Defaults are `auto` theme and language, `normal` size and `always` appearance. Override `site-key` with a public key compatible with your server secret. Extra HTML attributes go on the widget container. Use trusted attribute names and [supported widget values](https://developers.cloudflare.com/turnstile/get-started/client-side-rendering/widget-configurations/).

The first script-enabled widget emits the deferred Cloudflare script once per Blade render. Pass the same request nonce to all widgets under a [nonce-based CSP](https://developers.cloudflare.com/turnstile/reference/content-security-policy/). Use distinct field names for multiple widgets in one form. To manage loading yourself, set `:script="false"` on every widget and include `https://challenges.cloudflare.com/turnstile/v0/api.js` once. For dynamic pages use explicit rendering.

## Vue 3, TypeScript and Inertia

Use the [registration example](examples/Register.vue) with a POST endpoint validating `email` and `cf-turnstile-response` with action `register`. Pass only `siteKey` from `config('turnstile.site_key')` as a page prop. Conditionally omit the integration when disabled. In your root Blade layout load the explicit script once before your application entry point so the API exists at mount.

```blade
@if (config('turnstile.enabled'))
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit"></script>
@endif
```

The component waits for readiness, guards against duplicate rendering and late callbacks, sends the token in an Inertia form, resets on expiry and visit completion, and removes the widget on unmount. React and other SPAs can follow the same [explicit rendering lifecycle](https://developers.cloudflare.com/turnstile/get-started/client-side-rendering/). Avoid mixing automatic and explicit script loaders.

## Testing

Replace the binding explicitly in each application test. No environment automatically installs a fake.

```php
use Softavis\LaravelTurnstile\Testing\FakeVerifier;
use Softavis\Turnstile\TurnstileVerifier;
use Softavis\Turnstile\VerificationResult;
use Softavis\Turnstile\Exception\TransportException;

$fake = new FakeVerifier();
$this->app->instance(TurnstileVerifier::class, $fake);
$this->post('/register', ['email' => 'user@example.com', 'cf-turnstile-response' => 'synthetic']);
$this->assertSame(1, $fake->calls());

// Alternative outcomes for separate tests
$rejected = new FakeVerifier(new VerificationResult(false));
$unavailable = new FakeVerifier(new TransportException());
```

The fake counts attempts without retaining requests. It returns the supplied outcome regardless of metadata. Use a mocked PSR-18 client with the real core for policy tests. For manual staging checks use [Cloudflare test keys](https://developers.cloudflare.com/turnstile/troubleshooting/testing/) as a matching pair in isolation. Dummy metadata may differ from production expectations. Never deploy dummy keys to production.

## Security and operations

- [Siteverify tokens](https://developers.cloudflare.com/turnstile/get-started/server-side-validation/) are limited to 2,048 characters and five minutes. Treat each as single use. Redemption is eventually consistent. Protect business operations independently against duplicate submissions. Obtain a fresh token after any failed attempt. The package has no retry middleware or successful-token cache.
- Keep CSRF, authorization and rate limits in place. Exclude every token field from flashed input, request logs, exception context, tracing, session replay and Inertia history. Use `dontFlash` above and allowlist inputs when calling `withInput` manually. Never dump a request, verifier or config. Set `APP_DEBUG=false` and `zend.exception_ignore_args=On` in production. Redact raw HTTP bodies and client IPs in all monitoring integrations.
- Supply runtime secrets before `php artisan config:cache`. The generated cache contains the secret. Keep it private and out of shared images. Run `php artisan config:clear` before rebuilding after changes. Restart long-running workers and application servers after rotation. Bindings are transient. Avoid retaining resolved verifiers across configuration changes.

## Troubleshooting

| Symptom | Check |
| --- | --- |
| Missing token | Compare widget field and rule key. Check CSP, script loading and expiry. |
| Persistent rejection | Check the key pair, exact hostname, action case and repeated validation. |
| Verification unavailable | Inspect sanitized status and exception class, network egress and timeout settings. |
| Old settings after deployment | Rebuild the runtime config cache and restart workers. |

## Development

Run `make install` and `make check`. Individual targets are `test`, `analyse`, `style`, `format`, `validate` and `audit`. `make coverage` requires PCOV or Xdebug in coverage mode. CI exercises current dependencies, a lowest-dependency combination, and production-only Laravel consumers. Tests use synthetic responses.

## License

[MIT](LICENSE)

<?php

declare(strict_types=1);

namespace Softavis\LaravelTurnstile\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Softavis\LaravelTurnstile\Exception\VerificationUnavailable;
use Softavis\LaravelTurnstile\Rules\Turnstile;
use Softavis\Turnstile\Exception\HttpStatusException;
use Softavis\Turnstile\Exception\ResponseException;
use Softavis\Turnstile\Exception\TransportException;
use Softavis\Turnstile\Exception\TurnstileException;
use Softavis\Turnstile\FailureCategory;
use Softavis\Turnstile\TurnstileVerifier;
use Softavis\Turnstile\VerificationRequest;

final class VerificationTest extends TestCase
{
    private MockHandler $http;

    protected function setUp(): void
    {
        parent::setUp();
        config(['turnstile.secret' => 'private-key']);
        $this->http = new MockHandler;
        $this->app->instance('turnstile.http', new Client(['handler' => $this->http]));
    }

    private function passes(Turnstile $rule, string $value = 'private-token'): bool
    {
        return Validator::make(['proof' => $value], ['proof' => [$rule]])->passes();
    }

    public static function responses(): iterable
    {
        yield 'allowed secondary host' => [['success' => true, 'hostname' => 'B.example', 'action' => 'login'], true];
        yield 'subdomain' => [['success' => true, 'hostname' => 'www.b.example', 'action' => 'login'], false];
        yield 'missing host' => [['success' => true, 'action' => 'login'], false];
        yield 'missing action' => [['success' => true, 'hostname' => 'b.example'], false];
        yield 'wrong action' => [['success' => true, 'hostname' => 'b.example', 'action' => 'Login'], false];
        yield 'expired or duplicate' => [['success' => false, 'error-codes' => ['timeout-or-duplicate']], false];
        yield 'unknown error' => [['success' => false, 'error-codes' => ['future-code']], false];
        yield 'no details' => [['success' => false], false];
        yield 'invalid' => [['success' => false, 'error-codes' => ['invalid-input-response']], false];
    }

    #[DataProvider('responses')]
    public function test_core_decides_metadata_and_token_acceptance(array $body, bool $expected): void
    {
        config(['turnstile.expected_hostnames' => 'a.example, b.example']);
        $this->http->append(new Response(200, [], json_encode($body, JSON_THROW_ON_ERROR)));
        self::assertSame($expected, $this->passes(Turnstile::make()->action('login')));
        self::assertCount(0, $this->http);
    }

    public function test_narrower_policy_and_per_call_ip_forwarding(): void
    {
        config(['turnstile.expected_hostnames' => ['a.example', 'b.example', 'c.example']]);
        $response = new Response(200, [], '{"success":true,"hostname":"c.example"}');
        $this->http->append($response, new Response(200, [], '{"success":true,"hostname":"c.example"}'));
        $base = Turnstile::make();
        self::assertFalse($this->passes($base->hostname('a.example', 'B.example')->forwardIp()));
        parse_str((string) $this->http->getLastRequest()->getBody(), $fields);
        self::assertSame(request()->ip(), $fields['remoteip']);
        self::assertTrue($this->passes($base));
        self::assertStringNotContainsString('remoteip', (string) $this->http->getLastRequest()->getBody());
    }

    public function test_oversized_input_is_rejected_without_transport(): void
    {
        self::assertFalse($this->passes(new Turnstile, str_repeat('x', 2049)));
        self::assertNull($this->http->getLastRequest());
    }

    public function test_direct_use_also_enforces_policy(): void
    {
        config(['turnstile.expected_hostnames' => 'a.example']);
        $this->http->append(new Response(200, [], '{"success":true}'));
        $verifier = app(TurnstileVerifier::class);
        self::assertFalse($verifier->verify(new VerificationRequest('x'))->isAccepted());
        self::assertStringNotContainsString('private-key', print_r($verifier, true));
        config(['turnstile.enabled' => false]);
        $this->expectException(LogicException::class);
        $verifier->verify(new VerificationRequest('x'));
    }

    public static function failures(): iterable
    {
        yield 'timeout' => ['timeout', TransportException::class];
        yield 'dns' => ['dns', TransportException::class];
        yield 'redirect' => [new Response(302, ['Location' => 'https://example.org']), HttpStatusException::class];
        yield 'unavailable' => [new Response(503, [], 'private-body'), HttpStatusException::class];
        yield 'malformed' => [new Response(200, [], 'private-body'), ResponseException::class];
        yield 'invalid shape' => [new Response(200, [], '{"success":1}'), ResponseException::class];
    }

    #[DataProvider('failures')]
    public function test_operational_failure_is_safe_and_never_retried(Response|string $failure, string $type): void
    {
        $this->http->append(is_string($failure) ? new ConnectException($failure.' private-body', new Request('POST', 'https://example.org')) : $failure);
        try {
            $this->passes(new Turnstile);
            self::fail('Expected an operational failure.');
        } catch (TurnstileException $e) {
            self::assertInstanceOf($type, $e);
            self::assertNull($e->getPrevious());
            self::assertStringNotContainsString('private-', $e->getMessage());
            self::assertCount(0, $this->http);
        }
    }

    public function test_http_status_is_preserved_without_exposing_core_request_arguments(): void
    {
        $this->http->append(new Response(503, [], 'private-body'));
        $verifier = app(TurnstileVerifier::class);
        $previous = ini_set('zend.exception_ignore_args', '0');
        try {
            $verifier->verify(new VerificationRequest('private-token'));
            self::fail('Expected HTTP failure.');
        } catch (HttpStatusException $e) {
            self::assertSame(503, $e->statusCode());
            self::assertNull($e->getPrevious());
            self::assertInstanceOf(\SensitiveParameterValue::class, $e->getTrace()[0]['args'][0]);
        } finally {
            ini_set('zend.exception_ignore_args', (string) $previous);
        }
    }

    public static function providerFailures(): iterable
    {
        yield 'secret' => [['invalid-input-secret'], FailureCategory::ConfigurationError];
        yield 'missing secret' => [['missing-input-secret'], FailureCategory::ConfigurationError];
        yield 'bad request' => [['bad-request'], FailureCategory::ConfigurationError];
        yield 'provider' => [['internal-error'], FailureCategory::ProviderError];
        yield 'mixed' => [['timeout-or-duplicate', 'internal-error', 'private-code'], FailureCategory::ProviderError];
    }

    #[DataProvider('providerFailures')]
    public function test_rule_surfaces_operational_results_once(array $codes, FailureCategory $category): void
    {
        $body = json_encode(['success' => false, 'error-codes' => $codes], JSON_THROW_ON_ERROR);
        $this->http->append(new Response(200, [], $body));
        try {
            $this->passes(new Turnstile);
            self::fail('Expected an operational failure.');
        } catch (VerificationUnavailable $e) {
            self::assertSame($category, $e->category);
            self::assertNull($e->getPrevious());
            self::assertStringNotContainsString('private-', $e->getMessage());
            self::assertCount(0, $this->http);
        }
    }

    public static function invalidSettings(): iterable
    {
        yield ['secret', null];
        yield ['secret', ' '];
        yield ['enabled', 'off'];
        yield ['forward_ip', 1];
        yield ['expected_hostnames', 'a.example,'];
        yield ['expected_hostnames', null];
        yield ['expected_hostnames', ['bad' => true]];
        yield ['expected_hostnames', ['*.example']];
        yield ['expected_hostnames', ['a.example'], 'b.example'];
        yield ['expected_hostnames', [], ''];
    }

    #[DataProvider('invalidSettings')]
    public function test_invalid_config_never_bypasses_verification(string $key, mixed $value, ?string $host = null): void
    {
        config(['turnstile.'.$key => $value]);
        $this->expectException(InvalidArgumentException::class);
        $this->passes($host === null ? new Turnstile : Turnstile::make()->hostname($host));
    }

    public function test_empty_action_is_invalid(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->passes(Turnstile::make()->action(''));
    }

    public function test_invalid_action_does_not_expose_the_response_token(): void
    {
        $previous = ini_set('zend.exception_ignore_args', '0');
        try {
            Turnstile::make()->action('')->validate('proof', 'private-token', static fn () => null);
            self::fail('Expected invalid configuration.');
        } catch (InvalidArgumentException $e) {
            self::assertNull($e->getPrevious());
            self::assertInstanceOf(\SensitiveParameterValue::class, $e->getTrace()[0]['args'][1]);
            self::assertStringNotContainsString('private-token', print_r($e, true));
            self::assertStringNotContainsString('private-token', (string) $e);
            self::assertNull($this->http->getLastRequest());
        } finally {
            ini_set('zend.exception_ignore_args', (string) $previous);
        }
    }
}

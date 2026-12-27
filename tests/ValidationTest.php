<?php

declare(strict_types=1);

namespace Softavis\LaravelTurnstile\Tests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Softavis\LaravelTurnstile\Rules\Turnstile;
use Softavis\LaravelTurnstile\Testing\FakeVerifier;
use Softavis\Turnstile\Exception\TransportException;
use Softavis\Turnstile\TurnstileVerifier;
use Softavis\Turnstile\VerificationResult;

final class Registration extends FormRequest
{
    public function rules(): array
    {
        return ['proof' => [Turnstile::make()->action('register')]];
    }
}

final class ValidationTest extends TestCase
{
    public function test_form_request_uses_current_binding_once_per_submission(): void
    {
        Route::post('/register', static fn (Registration $request) => response()->noContent());
        $this->app->instance(TurnstileVerifier::class, $fake = new FakeVerifier);
        $this->postJson('/register', ['proof' => 'valid'])->assertNoContent();
        self::assertSame(1, $fake->calls());
        $this->app->instance(TurnstileVerifier::class, $reject = new FakeVerifier(new VerificationResult(false)));
        $this->postJson('/register', ['proof' => 'invalid'])->assertUnprocessable()->assertJsonValidationErrors('proof');
        self::assertSame(1, $reject->calls());
    }

    public function test_missing_blank_and_non_string_input_never_reach_verifier(): void
    {
        $rule = new Turnstile($fake = new FakeVerifier);
        foreach ([[], ['proof' => null], ['proof' => ''], ['proof' => '  '], ['proof' => 1], ['proof' => false], ['proof' => ['x']]] as $data) {
            self::assertTrue(Validator::make($data, ['proof' => [$rule]])->fails());
        }
        self::assertSame(0, $fake->calls());
    }

    public function test_disabled_rule_leaves_required_intact(): void
    {
        config(['turnstile.enabled' => false]);
        $rule = new Turnstile($fake = new FakeVerifier);
        self::assertTrue(Validator::make([], ['proof' => [$rule]])->passes());
        self::assertTrue(Validator::make(['proof' => 'abc'], ['proof' => [$rule]])->passes());
        self::assertTrue(Validator::make([], ['proof' => ['required', $rule]])->fails());
        self::assertSame(0, $fake->calls());
    }

    public function test_translated_and_custom_messages(): void
    {
        $rules = ['proof' => [new Turnstile(new FakeVerifier(new VerificationResult(false)))]];
        $data = ['proof' => 'private-value'];
        self::assertSame('Verification failed. Please try again.', Validator::make($data, $rules)->errors()->first('proof'));
        self::assertSame('Retry.', Validator::make($data, $rules, ['proof.'.Turnstile::class => 'Retry.'])->errors()->first('proof'));
    }

    public function test_fake_outage_is_not_a_validation_error(): void
    {
        $rule = new Turnstile($fake = new FakeVerifier(new TransportException));
        $this->expectException(TransportException::class);
        try {
            Validator::make(['proof' => 'x'], ['proof' => [$rule]])->passes();
        } finally {
            self::assertSame(1, $fake->calls());
        }
    }
}

<?php

declare(strict_types=1);

namespace Softavis\LaravelTurnstile\Testing;

use Softavis\Turnstile\Exception\TurnstileException;
use Softavis\Turnstile\TurnstileVerifier;
use Softavis\Turnstile\VerificationRequest;
use Softavis\Turnstile\VerificationResult;

final class FakeVerifier implements TurnstileVerifier
{
    private int $calls = 0;

    public function __construct(private readonly VerificationResult|TurnstileException $outcome = new VerificationResult(true)) {}

    public function verify(#[\SensitiveParameter] VerificationRequest $request): VerificationResult
    {
        $this->calls++;

        if ($this->outcome instanceof TurnstileException) {
            throw $this->outcome;
        }

        return $this->outcome;
    }

    public function calls(): int
    {
        return $this->calls;
    }
}

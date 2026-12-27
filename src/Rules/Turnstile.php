<?php

declare(strict_types=1);

namespace Softavis\LaravelTurnstile\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use InvalidArgumentException;
use Softavis\LaravelTurnstile\Settings;
use Softavis\Turnstile\TurnstileVerifier;
use Softavis\Turnstile\VerificationRequest;

final class Turnstile implements ValidationRule
{
    /** Run even when the response field is missing. */
    public bool $implicit = true;

    private ?string $action = null;

    /** @var list<string>|null */
    private ?array $hosts = null;

    private ?bool $forwardIp = null;

    public function __construct(private readonly ?TurnstileVerifier $verifier = null) {}

    public static function make(): self
    {
        return new self;
    }

    public function action(string $action): self
    {
        $rule = clone $this;
        $rule->action = $action;

        return $rule;
    }

    public function hostname(string $first, string ...$others): self
    {
        $rule = clone $this;
        $rule->hosts = [$first, ...array_values($others)];

        return $rule;
    }

    public function forwardIp(bool $enabled = true): self
    {
        $rule = clone $this;
        $rule->forwardIp = $enabled;

        return $rule;
    }

    public function validate(string $attribute, #[\SensitiveParameter] mixed $value, Closure $fail): void
    {
        if (! Settings::flag('enabled')) {
            return;
        }

        if (! is_string($value) || trim($value) === '') {
            $fail('turnstile::validation.failed')->translate();

            return;
        }

        $forward = $this->forwardIp ?? Settings::flag('forward_ip');
        $hosts = Settings::hosts($this->hosts);
        $remoteIp = $forward ? request()->ip() : null;

        try {
            $request = new VerificationRequest(
                response: $value,
                remoteIp: $remoteIp,
                expectedAction: $this->action,
                expectedHostnames: $hosts,
            );
        } catch (InvalidArgumentException) {
            // The constructor trace in core 1.x may contain the raw response token.
            throw new InvalidArgumentException('Invalid Turnstile verification options.');
        }

        $verifier = $this->verifier ?? app(TurnstileVerifier::class);
        if (! $verifier->verify($request)->isAccepted()) {
            $fail('turnstile::validation.failed')->translate();
        }
    }
}

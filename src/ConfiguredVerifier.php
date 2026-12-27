<?php

declare(strict_types=1);

namespace Softavis\LaravelTurnstile;

use LogicException;
use Softavis\Turnstile\Exception\HttpStatusException;
use Softavis\Turnstile\Exception\ResponseException;
use Softavis\Turnstile\Exception\TransportException;
use Softavis\Turnstile\HttpTurnstileVerifier;
use Softavis\Turnstile\TurnstileVerifier;
use Softavis\Turnstile\VerificationRequest;
use Softavis\Turnstile\VerificationResult;

/** @internal */
final readonly class ConfiguredVerifier implements TurnstileVerifier
{
    public function __construct(private HttpTurnstileVerifier $core) {}

    public function verify(#[\SensitiveParameter] VerificationRequest $request): VerificationResult
    {
        if (! Settings::flag('enabled')) {
            throw new LogicException('Direct verification is disabled.');
        }

        try {
            return $this->core->verify(new VerificationRequest(
                response: $request->response,
                remoteIp: $request->remoteIp,
                idempotencyKey: $request->idempotencyKey,
                expectedAction: $request->expectedAction,
                expectedHostnames: Settings::hosts($request->expectedHostnames),
            ));
        } catch (HttpStatusException $exception) {
            // Drop the core trace, which can retain verification arguments.
            throw new HttpStatusException($exception->statusCode());
        } catch (TransportException) {
            // Previous client exceptions may retain the entire HTTP request.
            throw new TransportException;
        } catch (ResponseException) {
            throw new ResponseException;
        }
    }

    /** @return array{} */
    public function __debugInfo(): array
    {
        return [];
    }
}

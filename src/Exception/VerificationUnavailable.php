<?php

declare(strict_types=1);

namespace Softavis\LaravelTurnstile\Exception;

use Softavis\Turnstile\Exception\TurnstileException;
use Softavis\Turnstile\FailureCategory;

final class VerificationUnavailable extends TurnstileException
{
    public function __construct(public readonly FailureCategory $category)
    {
        parent::__construct('Turnstile verification is unavailable.');
    }
}

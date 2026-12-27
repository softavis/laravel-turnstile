<?php

declare(strict_types=1);

namespace Softavis\LaravelTurnstile\Tests;

use Illuminate\Support\Facades\Blade;
use Throwable;

final class WidgetTest extends TestCase
{
    public function test_widgets_share_one_script_and_escape_values(): void
    {
        config(['turnstile.site_key' => 'a"><bad>', 'turnstile.secret' => 'private-key']);
        $html = Blade::render('<x-turnstile action="register" class="extra" id="first" nonce="once" />
            <x-turnstile site-key="other" theme="dark" size="compact" appearance="interaction-only" language="de" field="proof" :action="$input" />',
            ['input' => '"><bad>']);
        foreach (['cf-turnstile-response', 'data-sitekey="other"', 'cf-turnstile', 'id="first"', 'extra', 'data-action="register"', 'data-theme="dark"', 'data-size="compact"', 'data-appearance="interaction-only"', 'data-language="de"', 'data-response-field-name="proof"', 'nonce="once"', 'defer'] as $part) {
            self::assertStringContainsString($part, $html);
        }
        self::assertSame(2, substr_count($html, '&lt;bad&gt;'));
        self::assertSame(1, substr_count($html, 'https://challenges.cloudflare.com/turnstile/v0/api.js'));
        self::assertStringNotContainsString('private-key', $html);
        self::assertStringNotContainsString('<bad>', $html);
    }

    public function test_external_script_and_configured_field(): void
    {
        config(['turnstile.field' => 'proof']);
        $html = Blade::render('<x-turnstile site-key="public" :script="false" />');
        self::assertStringContainsString('data-response-field-name="proof"', $html);
        self::assertStringNotContainsString('<script', $html);
    }

    public function test_disabled_needs_no_keys(): void
    {
        config(['turnstile.enabled' => false]);
        self::assertSame('', trim(Blade::render('<x-turnstile />')));
    }

    public function test_missing_site_key_is_a_configuration_error(): void
    {
        $this->expectException(Throwable::class);
        $this->expectExceptionMessage('turnstile.site_key');
        Blade::render('<x-turnstile />');
    }
}

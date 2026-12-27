<?php

declare(strict_types=1);

namespace Softavis\LaravelTurnstile;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

final class Widget extends Component
{
    public function __construct(
        public ?string $siteKey = null,
        public ?string $action = null,
        public string $theme = 'auto',
        public string $size = 'normal',
        public string $language = 'auto',
        public string $appearance = 'always',
        public ?string $field = null,
        public bool $script = true,
        public ?string $nonce = null,
    ) {}

    public function shouldRender(): bool
    {
        return Settings::flag('enabled');
    }

    public function render(): View
    {
        return view('turnstile::widget', [
            'keyValue' => $this->siteKey ?? Settings::text('site_key'),
            'fieldName' => $this->field ?? Settings::text('field'),
        ]);
    }
}

<div {{ $attributes->class('cf-turnstile') }}
    data-sitekey="{{ $keyValue }}"
    @if ($action !== null) data-action="{{ $action }}" @endif
    data-theme="{{ $theme }}"
    data-size="{{ $size }}"
    data-language="{{ $language }}"
    data-appearance="{{ $appearance }}"
    data-response-field-name="{{ $fieldName }}"></div>
@if ($script)
    @once
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" @if ($nonce !== null) nonce="{{ $nonce }}" @endif defer></script>
    @endonce
@endif

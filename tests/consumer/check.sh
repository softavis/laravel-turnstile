#!/usr/bin/env bash
# Run only against a fresh, disposable Laravel skeleton with this package installed.
set -euo pipefail

cp "$(dirname "$0")/smoke.php" ./smoke.php
php artisan package:discover
php artisan vendor:publish --tag=turnstile-config
TURNSTILE_SITE_KEY=cached-public php artisan config:cache
php smoke.php
php artisan config:clear

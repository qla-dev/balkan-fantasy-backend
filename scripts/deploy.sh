#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
export PATH="$PATH:/usr/local/bin:/usr/bin:/usr/local/cpanel/3rdparty/bin:/opt/cpanel/composer/bin"

php_bin=""
for candidate in "${PHP_CLI:-php}" /opt/cpanel/ea-php{84,83,82}/root/usr/bin/php; do
    if "$candidate" -r 'exit(PHP_SAPI === "cli" && PHP_VERSION_ID >= 80200 ? 0 : 1);' >/dev/null 2>&1; then
        php_bin="$candidate"
        break
    fi
done
[[ -n "$php_bin" ]] || { echo "Set PHP_CLI to PHP 8.2 or newer." >&2; exit 1; }

# cPanel has already updated the checkout. Use the same PHP deploy as the browser.
if [[ "${1:-}" == "--pull" ]]; then
    exec "$php_bin" public/redeploy.php
fi
exec "$php_bin" public/redeploy.php --no-pull

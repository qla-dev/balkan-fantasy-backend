#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
export PATH="$PATH:/usr/local/bin:/usr/bin:/usr/local/cpanel/3rdparty/bin:/opt/cpanel/composer/bin"
export GIT_TERMINAL_PROMPT=0

if command -v flock >/dev/null; then
    exec 9>storage/framework/deploy.lock
    flock -n 9 || { echo "Another deployment is running." >&2; exit 1; }
else
    mkdir storage/framework/deploy.lock.d || { echo "Check the deployment lock." >&2; exit 1; }
    trap 'rmdir storage/framework/deploy.lock.d' EXIT
fi
if [[ "${1:-}" == "--pull" ]]; then
    git pull --ff-only
fi

php_bin=""
for candidate in "${PHP_CLI:-php}" /opt/cpanel/ea-php{84,83,82}/root/usr/bin/php; do
    if "$candidate" -r 'exit(PHP_SAPI === "cli" && PHP_VERSION_ID >= 80200 ? 0 : 1);' >/dev/null 2>&1; then
        php_bin="$candidate"
        break
    fi
done
[[ -n "$php_bin" ]] || { echo "Set PHP_CLI to PHP 8.2 or newer." >&2; exit 1; }

# Provision once on the server. Never expose this value in cPanel or deployment logs.
if [[ ! -e storage/app/private/deploy.token ]]; then
    (umask 077; "$php_bin" -r 'echo bin2hex(random_bytes(32)), PHP_EOL;' > storage/app/private/deploy.token)
fi

test -s .env || { echo "Create the production .env first." >&2; exit 1; }
test -s public/index.html
export COMPOSER_HOME="${COMPOSER_HOME:-$PWD/.composer}"
if [[ ! -f composer.phar ]] && ! command -v composer >/dev/null; then
    "$php_bin" scripts/install-composer.php
fi
if [[ -f composer.phar ]]; then
    composer_cmd=("$php_bin" composer.phar)
else
    composer_cmd=(composer)
fi

"${composer_cmd[@]}" install --no-dev --prefer-dist --no-interaction --optimize-autoloader
"$php_bin" artisan config:cache
"$php_bin" artisan migrate --force --no-interaction
"$php_bin" artisan route:cache
"$php_bin" artisan view:cache
echo "Balkan Fantasy deployed."

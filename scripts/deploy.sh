#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."

exec 9>storage/framework/deploy.lock
flock -n 9 || { echo "Another deployment is running." >&2; exit 1; }
if [[ "${1:-}" == "--pull" ]]; then
    git pull --ff-only
fi

test -s .env || { echo "Create the production .env first." >&2; exit 1; }
test -s public/index.html
php_bin="${PHP_CLI:-php}"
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

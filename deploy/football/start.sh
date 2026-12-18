#!/bin/sh
set -eu
: "${SPORTS_API_KEY:?Set SPORTS_API_KEY as a runtime secret}"

# Local Laravel and Expo web clients use the same relay as the hosted app.
for port in 8000 8081 8082; do
    FOOTBALL_ORIGINS="${FOOTBALL_ORIGINS},http://localhost:$port,http://127.0.0.1:$port"
done
export FOOTBALL_ORIGINS

# A new container has no local fixtures. Avoid a restart loop on provider errors.
until php artisan football:fixtures --no-interaction; do
    echo "Fixture sync failed. Retrying in five minutes." >&2
    sleep 300
done
exec php artisan football:live --no-interaction

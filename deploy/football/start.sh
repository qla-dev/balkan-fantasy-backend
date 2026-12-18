#!/bin/sh
set -eu
: "${SPORTS_API_KEY:?Set SPORTS_API_KEY as a runtime secret}"

# A new container has no local fixtures. Avoid a restart loop on provider errors.
until php artisan football:fixtures --no-interaction; do
    echo "Fixture sync failed. Retrying in five minutes." >&2
    sleep 300
done
exec php artisan football:live --no-interaction

FROM php:8.4-cli-bookworm AS build
WORKDIR /app
RUN apt-get update && apt-get install -y --no-install-recommends unzip
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-progress --no-scripts --no-autoloader

COPY artisan ./
COPY app/ app/
COPY bootstrap/*.php bootstrap/
COPY config/ config/
COPY routes/ routes/
RUN mkdir -p bootstrap/cache storage/app/private storage/framework/cache/data \
        storage/framework/sessions storage/framework/views storage/logs resources/views \
    && composer dump-autoload --no-dev --optimize --no-interaction

FROM php:8.4-cli-bookworm
WORKDIR /app
COPY --from=build --chown=www-data:www-data /app/ ./
COPY deploy/football/start.sh /usr/local/bin/start-relay
ENV APP_ENV=production APP_DEBUG=false APP_URL=https://balkanfantasy.com \
    LOG_CHANNEL=stderr CACHE_STORE=file SESSION_DRIVER=array QUEUE_CONNECTION=sync \
    FOOTBALL_LISTEN=0.0.0.0:8090 \
    FOOTBALL_ORIGINS=https://balkanfantasy.com,https://www.balkanfantasy.com
USER www-data
EXPOSE 8090
CMD ["sh", "/usr/local/bin/start-relay"]

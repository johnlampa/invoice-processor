FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --ignore-platform-req=ext-pcntl
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-scripts

FROM php:8.4-cli
# PDFs often name a font without including it. Without fonts installed, their text renders blank.
RUN apt-get update \
    && apt-get install -y --no-install-recommends poppler-utils fontconfig fonts-liberation \
    && rm -rf /var/lib/apt/lists/*
# The queue worker needs pcntl to enforce job timeouts.
RUN docker-php-ext-install pcntl
WORKDIR /app
COPY --from=vendor /app /app
RUN mkdir -p /data storage/app/private storage/framework/cache storage/framework/sessions storage/framework/views storage/logs \
    && chown -R www-data:www-data /data storage bootstrap/cache
USER www-data
EXPOSE 8000
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]

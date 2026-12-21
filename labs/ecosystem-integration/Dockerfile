ARG PHP_VERSION=8.4
FROM composer:2.8 AS composer

FROM php:${PHP_VERSION}-cli-bookworm
RUN apt-get update \
    && apt-get install -y --no-install-recommends git libpq-dev unzip \
    && docker-php-ext-install pcntl pdo_mysql pdo_pgsql \
    && pecl install redis-6.2.0 \
    && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
WORKDIR /lab
COPY . .
RUN for profile in stable candidate; do \
        composer install --working-dir="profiles/${profile}" --no-interaction --no-plugins --no-scripts --prefer-dist; \
    done
CMD ["php", "bin/lab.php"]

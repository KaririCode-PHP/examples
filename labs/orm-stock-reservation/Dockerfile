FROM composer:2 AS composer

FROM php:8.4-cli-bookworm
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev unzip \
    && docker-php-ext-install pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
WORKDIR /lab
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-plugins --no-scripts --prefer-dist --no-autoloader
COPY src/ src/
COPY bin/ bin/
RUN composer dump-autoload --no-dev --no-plugins --no-scripts
CMD ["php", "bin/verify.php"]

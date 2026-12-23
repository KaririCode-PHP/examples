# Base images are pinned by digest and extensions by checksum. PHP_IMAGE is the digest of
# php:<version>-cli-bookworm, which compose.yaml gives for each version.
ARG PHP_IMAGE=php:8.4-cli-bookworm@sha256:eec8e51a94704052a2f2bee0eac0338b2b7c232428c0a6cc5f7d3374165de4bf
FROM composer:2.8@sha256:5248900ab8b5f7f880c2d62180e40960cd87f60149ec9a1abfd62ac72a02577c AS composer

FROM ${PHP_IMAGE}
RUN apt-get update \
    && apt-get install -y --no-install-recommends git libpq-dev libssl-dev unzip \
    && docker-php-ext-install pcntl pdo_mysql pdo_pgsql \
    && fetch() { curl --fail --silent --show-error --location --output /tmp/ext.tgz "https://pecl.php.net/get/$1-$2.tgz" \
        && echo "$3  /tmp/ext.tgz" | sha256sum --check \
        && mkdir -p "/usr/src/php/ext/$1" \
        && tar --extract --gzip --file /tmp/ext.tgz --directory "/usr/src/php/ext/$1" --strip-components=1 "$1-$2"; } \
    && fetch redis 6.3.0 0d5141f634bd1db6c1ddcda053d25ecf2c4fc1c395430d534fd3f8d51dd7f0b5 \
    && fetch mongodb 2.5.10 59a303f897de8cd865f0704ae35cc07ea7dec5b7f59cc674e0e4a2ca79cc4e12 \
    && docker-php-ext-install redis mongodb \
    && rm -rf /tmp/ext.tgz /usr/src/php/ext/redis /usr/src/php/ext/mongodb /var/lib/apt/lists/*
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
WORKDIR /lab
COPY profiles profiles
RUN for profile in stable candidate; do \
        composer install --working-dir="profiles/${profile}" --no-interaction --no-plugins --no-scripts --prefer-dist --no-autoloader; \
    done
COPY . .
RUN for profile in stable candidate; do \
        composer dump-autoload --working-dir="profiles/${profile}" --no-interaction --no-plugins --no-scripts; \
    done \
    && useradd --create-home lab \
    && mkdir -p build/stock && chown -R lab build
USER lab
CMD ["php", "bin/lab.php"]

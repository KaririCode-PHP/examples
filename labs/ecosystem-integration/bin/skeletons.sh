#!/usr/bin/env bash
# Builds the skeletons of KaririCode, Symfony and Laravel with the same two endpoints, each prepared
# for production as its own guide says. skeletons/ has the files that Symfony and Laravel need for
# them; the ones of KaririCode come from kcli new. bin/skeletons.php measures the result.
# It needs the network, and PHP with mbstring, dom and pdo_sqlite.
#
#     bin/skeletons.sh <version of kariricode/cli> <directory to create>
set -euo pipefail
lab="$(cd "$(dirname "$0")/.." && pwd)"
symfony=8.2.99
laravel=13.11.0
work="$(realpath -m "$2")"
[[ -e "$work" ]] && { echo "$work exists."; exit 1; }
mkdir -p "$work" && cd "$work"
export COMPOSER_NO_INTERACTION=1
production=(composer install --quiet --no-dev --classmap-authoritative)

composer create-project --quiet --no-dev --no-plugins --no-scripts kariricode/cli kcli "$1"
php kcli/bin/kcli new kariricode --install > /dev/null 2>&1
(cd kariricode && "${production[@]}" && APP_ENV=production php bin/console container:compile)
# The container that is not compiled scans src/ on each request.
cp -R kariricode kariricode-scanned && rm kariricode-scanned/var/cache/container.php

composer create-project --quiet --no-scripts "symfony/skeleton:$symfony" symfony
(
    cd symfony
    composer require --quiet symfony/validator symfony/serializer symfony/property-access symfony/property-info
    cp -R "$lab/skeletons/symfony/." .
    sed -i "s/^APP_ENV=.*/APP_ENV=prod/; s/^APP_SECRET=.*/APP_SECRET=$(php -r 'echo bin2hex(random_bytes(16));')/" .env
    export APP_ENV=prod APP_DEBUG=0
    "${production[@]}" --no-scripts
    composer dump-env prod
    php bin/console cache:clear
)

composer create-project --quiet --no-scripts "laravel/laravel:$laravel" laravel
(
    cd laravel
    cp -R "$lab/skeletons/laravel/." .
    printf '%s\n' APP_NAME=Bench APP_ENV=production "APP_KEY=base64:$(php -r 'echo base64_encode(random_bytes(32));')" APP_DEBUG=false APP_URL=http://localhost LOG_CHANNEL=null CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync DB_CONNECTION=sqlite > .env
    "${production[@]}" --no-scripts
    php artisan package:discover
    php artisan optimize
)

for name in kariricode symfony laravel; do printf '# %s\n' "$name"; composer show --working-dir="$name" --no-dev --direct; done | tee versions.txt

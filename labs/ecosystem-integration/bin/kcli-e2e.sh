#!/usr/bin/env bash
# Builds an application with the real kcli, as the README of the framework teaches, and runs it.
# It needs the network: kcli installs packages with Composer. bin/lab cli runs it in a container.
#
#     bin/kcli-e2e.sh <version of kariricode/cli>
set -uo pipefail
root="$(mktemp -d)"
composer create-project --quiet --no-interaction --no-dev --no-plugins --no-scripts kariricode/cli "$root/kcli" "$1" || exit 1
kcli=(php "$root/kcli/bin/kcli")
trap 'kill -- "-${server:-}" 2> /dev/null; rm -rf "$root"' EXIT
export COMPOSER_NO_INTERACTION=1 GIT_CONFIG_GLOBAL="$root/gitconfig"
git config --global user.name lab
git config --global user.email lab@example.com
ran=0
failed=0

check() { # check <name> <command…>: passes when the command exits 0
    local name="$1" output="" status
    shift
    output="$("$@" 2>&1)"
    status=$?
    ran=$((ran + 1))
    if [[ $status -eq 0 ]]; then
        printf 'passed   %s\n' "$name"
    else
        failed=$((failed + 1))
        printf 'failed   %s (exit %d)\n%s\n' "$name" "$status" "$(tail -n 12 <<< "$output")"
    fi
}
refuses() { ! "$@"; }
says() { local text="$1"; shift; grep -qF -- "$text" <<< "$("$@" 2>&1)"; }
unchanged() { [[ -z "$(git status --porcelain)" ]]; }
commit() { git add -A && git commit -qm "$1"; }
http() { [[ "$(curl -s -o "$root/body" -w '%{http_code}' "${@:2}")" == "$1" ]]; }

cd "$root" || exit 1
"${kcli[@]}" --version
check 'new creates and installs an API application' "${kcli[@]}" new shop --preset=api --install --git
cd shop || exit 1
check 'new commits what it generated' unchanged
check 'new refuses a directory that is not empty' refuses "${kcli[@]}" new . --install
check 'composer.json is valid and the lock has no advisory' bash -c 'composer validate --strict -q && composer audit --locked -q'

for package in cache orm queue i18n; do
    check "add $package installs the package and its recipe" "${kcli[@]}" add "$package"
    check "add $package writes its settings" test -f "config/packages/$package.php"
done
commit 'Add the packages'
check 'add again refuses to write over the settings' refuses "${kcli[@]}" add orm
check 'and changes nothing' unchanged

echo '// changed by the application' >> config/packages/cache.php
commit 'Change a setting'
check 'remove refuses to delete a file the application changed' bash -c '! php "$0" remove cache || test -f config/packages/cache.php' "$root/kcli/bin/kcli"
check 'the changed file is still there' grep -q 'changed by the application' config/packages/cache.php
git checkout -q . && git clean -fdq && composer install -q

check 'the application lists the commands of its packages' says 'migrate:rollback' php bin/console list
check 'a migration is generated' php bin/console make:migration 'Create the items table'
check 'it is pending' says 'Create the items table' php bin/console migrate:status
check 'it is applied' php bin/console migrate
check 'a second run applies nothing' php bin/console migrate
check 'it is reverted' php bin/console migrate:rollback
# The recipe reads the server from .env; there is none here, and the worker must say so instead of waiting.
check 'the queue worker without its server fails and names it' says 'QueueDriver' timeout 20 php bin/console queue:work
check 'the cache is cleared' php bin/console cache:clear

check 'make:flow writes a flow with its edges' "${kcli[@]}" make:flow ReserveItem --fields=sku:string,quantity:int --http=POST:/reservations --console=items:reserve
# kcli prints the three lines to add; an application registers its edges itself.
sed -i 's|^\( *\)\$providers = \[\];|\1$providers = [new \\App\\Flow\\ReserveItem\\ReserveItemFlowProvider()];|' config/container.php
sed -i "s|return new RouteRegistry()|&->post('/reservations', \\\\App\\\\Flow\\\\ReserveItem\\\\ReserveItemHttp::class)|" config/routes.php
sed -i 's|return \[\];|return [\\App\\Flow\\ReserveItem\\ReserveItemConsole::class];|' config/commands.php
check 'the console lists the generated command' says 'items:reserve' php bin/console list
check 'the generated code parses' bash -c 'find src tests -name "*.php" -print0 | xargs -0 -n1 php -l > /dev/null'
# cache:build runs app.php, which an application writes to publish a release; the preset has none.
check 'cache:build refuses an application without app.php' refuses "${kcli[@]}" cache:build

# A process group of its own, so that the trap also stops the PHP server that kcli starts. Up to 5.4.0
# kcli leaves it running: without a container it would stay, and answer the next run from a directory
# that is gone.
set -m
"${kcli[@]}" serve --port=8099 > "$root/server.log" 2>&1 &
server=$!
set +m
for _ in $(seq 50); do curl -s -o /dev/null http://127.0.0.1:8099/ && break; sleep 0.2; done
check 'the server answers an unknown route with 404' http 404 http://127.0.0.1:8099/none
check 'the generated flow answers over HTTP' http 200 -X POST -H 'Content-Type: application/json' -d '{"sku":"sku-1","quantity":2}' http://127.0.0.1:8099/reservations
check 'and refuses input of another type' http 422 -X POST -H 'Content-Type: application/json' -d '{"sku":"sku-1","quantity":"many"}' http://127.0.0.1:8099/reservations
check 'the routes are exported as OpenAPI' php bin/console openapi:export

check 'remove takes the package and its settings away' "${kcli[@]}" remove i18n
check 'the settings are gone' test ! -e config/packages/i18n.php
check 'the application still starts' php bin/console list
printf '%d ran, %d failed\n' "$ran" "$failed"
exit $((failed > 0))

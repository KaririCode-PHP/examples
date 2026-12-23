#!/usr/bin/env bash
# Builds the application of the stock reservation. kcli creates it, adds the packages and writes the
# flow; reservation/ has what its owner writes then. bin/reservation.php runs it with real servers.
# It needs the network: kcli installs packages with Composer.
#
#     bin/reservation.sh <version of kariricode/cli> <directory to create>
#
# LAB_REQUIRE takes, separated by commas, what the application needs and has no release:
#     LAB_REQUIRE='kariricode/framework:dev-main#<commit> as 6.5.0'
set -euo pipefail
lab="$(cd "$(dirname "$0")/.." && pwd)"
target="$(realpath -m "$2")"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
export COMPOSER_NO_INTERACTION=1

step() { # step <name> <command…>: one line when it passes, and the whole output when it does not
    local name="$1" output
    shift
    if output="$("$@" 2>&1)"; then
        printf 'passed   %s\n' "$name"
    else
        printf 'failed   %s\n%s\n' "$name" "$output"
        exit 1
    fi
}

step "kariricode/cli $1 is installed" composer create-project --quiet --no-dev --no-plugins --no-scripts kariricode/cli "$work/kcli" "$1"
kcli=(php "$work/kcli/bin/kcli")
cd "$work"
step 'kcli new creates the application' "${kcli[@]}" new stock --install
cd stock
IFS=, read -ra unreleased <<< "${LAB_REQUIRE:-}"
for package in "${unreleased[@]}"; do step "$package" composer require --quiet --with-all-dependencies "$package"; done
for package in orm queue logging authenticator authorization tenancy idempotency; do
    step "kcli add $package" "${kcli[@]}" add "$package"
done
step 'kcli make:flow writes the flow and its edges' "${kcli[@]}" make:flow ReserveStock --fields=sku:string,quantity:int --http=POST:/reservations --console=stock:reserve
cp -R "$lab/reservation/." .
step 'the owner adds the lines that make:flow prints' php "$lab/bin/wire-reservation.php" .
step 'the tests of the application pass, with no server' vendor/bin/phpunit
mkdir -p "$target"
find "$target" -mindepth 1 -delete
cp -R . "$target/"
printf 'the application is in %s\n' "$target"

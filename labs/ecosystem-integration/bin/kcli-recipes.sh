#!/usr/bin/env bash
# Every recipe of kcli add, alone and with the others, in both presets of kcli new. Each one is added
# and the application is tested, compiled and tested again; then it is removed, and what is left is
# what was there before.
# It needs the network: kcli installs packages with Composer. bin/lab recipes runs it in a container.
#
#     bin/kcli-recipes.sh <version of kariricode/cli>
set -uo pipefail
root="$(mktemp -d)"
trap 'rm -rf "$root"' EXIT
composer create-project --quiet --no-interaction --no-dev --no-plugins --no-scripts kariricode/cli "$root/kcli" "$1" || exit 1
kcli=(php "$root/kcli/bin/kcli")
export COMPOSER_NO_INTERACTION=1 GIT_CONFIG_GLOBAL="$root/gitconfig"
git config --global user.name lab
git config --global user.email lab@example.com
ran=0
failed=0

# The php constraint moves in composer.json when Composer sorts the packages, and kcli keeps an empty lock.
same() { git add -A && [[ -z "$(git diff --cached --name-only HEAD -- . ':!composer.json' ':!composer.lock' ':!kariricode.lock' ':!var/.gitkeep')" ]] && [[ "$(packages)" == "$before" ]]; }
packages() { php -r 'foreach (["require", "require-dev"] as $k) { $p = json_decode(file_get_contents("composer.json"), true)[$k]; ksort($p); echo json_encode($p); }'; }

together() { # together <preset> <recipe…>
    local preset="$1" name="$1: ${*:2}" output i
    shift
    rm -rf "$root/app" && cp -R "$root/$preset" "$root/app" && cd "$root/app" || exit 1
    before="$(packages)"
    ran=$((ran + 1))
    output="$(
        exec 2>&1
        set -e
        for recipe in "$@"; do "${kcli[@]}" add "$recipe"; done
        composer validate --strict
        vendor/bin/phpunit
        php bin/console list
        php bin/console container:compile
        vendor/bin/phpunit
        rm var/cache/container.php
        for ((i = $#; i > 0; i--)); do "${kcli[@]}" remove "${!i}"; done
        php bin/console list
        same
    )"
    if [[ $? -eq 0 ]]; then
        printf 'passed   %s\n' "$name"
    else
        failed=$((failed + 1))
        printf 'failed   %s\n%s\n%s\n' "$name" "$(tail -n 12 <<< "$output")" "$(git status --short | head)"
    fi
}

cd "$root" || exit 1
"${kcli[@]}" --version
for preset in minimal api; do
    output="$("${kcli[@]}" new "$preset" --preset="$preset" --install --git 2>&1)" || { printf '%s\n' "$output"; exit 1; }
done
for recipe in cache i18n openapi orm queue rest-api; do together minimal "$recipe"; done
together minimal cache i18n openapi orm queue rest-api
for recipe in cache i18n orm queue; do together api "$recipe"; done
together api cache i18n orm queue
printf '%d ran, %d failed\n' "$ran" "$failed"
exit $((failed > 0))

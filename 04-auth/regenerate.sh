#!/usr/bin/env bash
# The kcli commands that wrote this example. CI runs them in an empty
# directory and checks that their output matches the committed files,
# except the files listed in EDITED, which were changed by hand.
#
# Usage: regenerate.sh EMPTY_DIRECTORY   (KCLI_BIN=/path/to/bin/kcli to use a checkout)
set -euo pipefail

if [[ -n "${KCLI_BIN:-}" ]]; then kcli() { php "$KCLI_BIN" "$@"; }; fi

cd "${1:?empty directory}"
kcli new 04-auth
cd 04-auth
kcli add rest-api
kcli add authenticator
kcli add authorization
composer require "kariricode/observability:^6.1.0" --no-update --no-interaction
kcli make:resource Book --fields=title:string,price:int

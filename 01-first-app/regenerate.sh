#!/usr/bin/env bash
# The kcli command that wrote this example. CI runs it in an empty
# directory and checks that its output matches the committed files.
#
# Usage: regenerate.sh EMPTY_DIRECTORY   (KCLI_BIN=/path/to/bin/kcli to use a checkout)
set -euo pipefail
if [[ -n "${KCLI_BIN:-}" ]]; then kcli() { php "$KCLI_BIN" "$@"; }; fi

cd "${1:?empty directory}"
kcli new 01-first-app
cd 01-first-app
composer require --dev 'kariricode/observability:^6.1' --no-interaction --no-progress --no-scripts --no-plugins --no-update

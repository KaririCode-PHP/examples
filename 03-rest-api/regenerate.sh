#!/usr/bin/env bash
# The kcli commands that wrote this example. CI runs them in an empty
# directory and checks that their output matches the committed files,
# except the files listed in EDITED, which were changed by hand.
#
# Usage: regenerate.sh EMPTY_DIRECTORY   (KCLI_BIN=/path/to/bin/kcli to use a checkout)
set -euo pipefail

if [[ -n "${KCLI_BIN:-}" ]]; then kcli() { php "$KCLI_BIN" "$@"; }; fi

cd "${1:?empty directory}"
kcli new 03-rest-api
cd 03-rest-api
kcli add rest-api
kcli add openapi
kcli make:resource Book --fields=title:string,price:int

# Normalize the OpenAPI 3.1.5 recipe's arrow function to the DevKit coding standard.
sed -i "s/static fn(): null => null, 'preview.get'/static fn (): null => null, 'preview.get'/" tests/OpenApiExportTest.php

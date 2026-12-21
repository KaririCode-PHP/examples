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
# The OpenAPI 3.1.5 recipe omits the normative space after fn. Apply only
# this format normalization; the generated test is still compared byte for byte.
openapi_test=tests/OpenApiExportTest.php
sed 's/static fn(): null/static fn (): null/g' "$openapi_test" > "$openapi_test.tmp"
mv "$openapi_test.tmp" "$openapi_test"

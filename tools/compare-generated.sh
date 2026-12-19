#!/usr/bin/env bash
# Compares an example that kcli has just written again with the committed
# one. Files listed in the example's EDITED file were changed or added by
# hand after kcli wrote them and are skipped; every other file that kcli
# writes must match the committed file byte for byte. composer.lock and
# kariricode.lock record what Composer resolved on the day, so they are not
# compared; CI installs the example from its committed composer.lock.
#
# Usage: tools/compare-generated.sh GENERATED_DIR COMMITTED_DIR
set -euo pipefail

generated="${1:?generated directory}"
committed="${2:?committed directory}"
edited="$committed/EDITED"
status=0

while IFS= read -r -d '' file; do
    path="${file#"$generated"/}"
    if [[ -f "$edited" ]] && grep -qxF "$path" "$edited"; then
        continue
    fi
    # A file the example's .gitignore keeps out of the repository, such as
    # var/.gitkeep of a recipe, is not compared either.
    if git -C "$committed" check-ignore -q -- "$path"; then
        continue
    fi
    if ! diff -u --label "committed/$path" --label "kcli/$path" "$committed/$path" "$file"; then
        status=1
    fi
done < <(find "$generated" -type f -not -path '*/vendor/*' -not -name composer.lock -not -name kariricode.lock -print0 | sort -z)

if [[ "$status" -eq 0 ]]; then
    echo "$committed matches what kcli writes."
fi
exit "$status"

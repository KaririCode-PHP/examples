#!/usr/bin/env bash
set -euo pipefail

repo="$(git rev-parse --show-toplevel)"
cd "$repo"
kcode="$(realpath "$1")"
evidence="$(realpath -m "$2")"
arfa="${3:---arfa=required}"
if [[ $# -gt 3 || ( "$arfa" != '--arfa=required' && "$arfa" != '--arfa=optional' ) ]]; then
  echo 'Usage: critical-conformance.sh KCODE_PHAR EVIDENCE_DIR [--arfa=required|optional]' >&2
  exit 2
fi
mkdir -p "$evidence"
readonly expected_devkit=af1dbe384f48608f66f9ab1ede4daa97fa38d9ee409a622127ed3253d8e72e5e
printf '%s  %s\n' "$expected_devkit" "$kcode" | sha256sum -c -
git rev-parse HEAD > "$evidence/revision.txt"
php --version > "$evidence/php.txt"
composer --version > "$evidence/composer.txt"
php "$kcode" --no-docker secret:scan --self-test > "$evidence/secret-self-test.txt"
php "$kcode" --no-docker secret:scan > "$evidence/secret-scan.txt"

# Track the scope by source path, not by the files an installer happened to create.
git ls-files -z -- 01-first-app 02-place-order 03-rest-api 04-auth 05-data labs field-guide/labs tools/catalog-edit-probe.php |
  while IFS= read -r -d '' file; do
    case "$file" in
      *.php|01-first-app/bin/console|02-place-order/bin/console|03-rest-api/bin/console|04-auth/bin/console|05-data/bin/console|*/bin/security-check)
        php -l "$file"
        ;;
    esac
  done > "$evidence/php-lint.txt"

status=0
git ls-files -- 01-first-app 02-place-order 03-rest-api 04-auth 05-data labs field-guide/labs |
  sed -n 's|/composer\.lock$||p' > "$evidence/scopes.txt"
printf 'package\tmanifest\taudit\tsbom\tspec_check\tasvs_automated\n' > "$evidence/results.tsv"
while IFS= read -r dir; do
  name="${dir//\//_}"
  out="$evidence/$name"
  mkdir -p "$out"
  (
    cd "$dir"
    declare -a flags=(--strict --no-check-publish)
    case "$dir" in
      field-guide/labs/checkout-recovery/adapters/laravel|field-guide/labs/checkout-recovery/adapters/symfony)
        # These are frozen comparator fixtures. Only best-practice constraint
        # warnings are disabled; schema, lock integrity and audit still block.
        flags+=(--no-check-all)
        ;;
    esac
    v=0 a=0 b=0 s=0 g=not-an-application
    composer validate "${flags[@]}" > "$out/validate.txt" 2>&1 || v=$?
    composer audit --locked --abandoned=fail --format=json > "$out/audit.json" 2> "$out/audit.stderr.txt" || a=$?
    php "$kcode" --no-docker sbom "$out/sbom.cdx.json" > "$out/sbom.txt" 2>&1 || b=$?
    if (( b == 0 )); then
      jq -e '.bomFormat == "CycloneDX" and (.components | type == "array")' "$out/sbom.cdx.json" >/dev/null || b=$?
    fi
    # This report is an input to admission, not an ASVS claim:
    # keep the exact status visible separately from the executable safety gates.
    php "$kcode" --no-docker spec:check --json > "$out/spec-check.json" 2> "$out/spec-check.stderr.txt" || s=$?
    if ! jq -e --argjson s "$s" '.exit_code == $s and (.checks | type == "array")' "$out/spec-check.json" >/dev/null; then
      echo "Missing or invalid official spec:check report for $dir" >&2
      exit 1
    fi
    if [[ -f regenerate.sh ]]; then
      g=0
      mkdir -p "$out/g6"
      # An owner can provide one config per application. Psalm’s canonical
      # executable path may differ between the five app toolchains.
      config="${KCODE_ASVS_CONFIG:-}"
      config_sha="${KCODE_ASVS_CONFIG_SHA256:-}"
      if [[ -n "${KCODE_ASVS_OWNER_INPUTS_DIR:-}" ]]; then
        config= config_sha=
        owner_root="$(realpath -e -- "$KCODE_ASVS_OWNER_INPUTS_DIR" 2>/dev/null)" || owner_root=
        if [[ -n "$owner_root" && -d "$owner_root" && "$owner_root" != "$repo" && "$owner_root/" != "$repo/"* ]]; then
          config="$owner_root/$name.config.json"
          digest_file="$owner_root/$name.config.sha256"
          if [[ -f "$digest_file" && ! -L "$digest_file" ]]; then
            config_sha="$(head -c 65 -- "$digest_file")" || config_sha=
          fi
        fi
      fi
      if [[ -z "$config" || ! -r "$config" || ! "$config_sha" =~ ^[0-9a-f]{64}$ ||
            -z "${KCODE_ASVS_POLICY:-}" || ! -r "${KCODE_ASVS_POLICY:-}" ||
            ! "${KCODE_ASVS_POLICY_SHA256:-}" =~ ^[0-9a-f]{64}$ ]]; then
        printf 'ASVS incomplete: configure the owner-approved provider file, policy and pinned digests for %s.\n' "$dir" > "$out/asvs-automated.txt"
        g=2
      else
        composer install --no-interaction --no-progress --no-plugins --no-scripts > "$out/asvs-install.txt" 2>&1 || g=2
      fi
      if [[ "$g" == 0 ]]; then
        KCODE_ASVS_CONFIG="$config" KCODE_ASVS_CONFIG_SHA256="$config_sha" \
          KCODE_ASVS_DEVKIT_PHAR="$kcode" KCODE_ASVS_EVIDENCE_DIR="$out/g6" \
          composer --no-interaction security > "$out/asvs-automated.txt" 2>&1 || g=$?
      fi
    fi
    printf '%s\t%d\t%d\t%d\t%d\t%s\n' "$dir" "$v" "$a" "$b" "$s" "$g" >> "$evidence/results.tsv"
    (( v == 0 && a == 0 && b == 0 )) && [[ "$g" == 0 || "$g" == not-an-application ]]
  ) || status=1
done < "$evidence/scopes.txt"
read -r inventoried failed_specs < <(awk -F '\t' 'NR > 1 {count++; if ($5 != 0) failed++} END {print count+0, failed+0}' "$evidence/results.tsv")
if (( inventoried == 0 )); then
  echo 'No tracked dependency scopes were audited.' >&2
  exit 1
fi
cat "$evidence/results.tsv"
if (( failed_specs > 0 )); then
  printf 'Formal certification BLOCKED: %s of %s official specification checks did not pass.\n' "$failed_specs" "$inventoried" |
    tee "$evidence/certification.txt"
else
  echo 'Formal certification not established by this job: review analyser, security and manual evidence.' |
    tee "$evidence/certification.txt"
fi
# Independently evaluate application eligibility. Do not short-circuit collection.
php tools/conformance-admission.php "$evidence/scopes.txt" "$evidence" "$arfa" || status=1
exit "$status"

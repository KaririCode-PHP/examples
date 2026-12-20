#!/usr/bin/env bash
set -euo pipefail

collector="$(realpath "$(dirname "${BASH_SOURCE[0]}")/critical-conformance.sh")"
scratch="$(mktemp -d)"
trap 'rm -rf -- "$scratch"' EXIT
git init -q "$scratch/repo"
cd "$scratch/repo"
printf 'candidate\n' > tracked.txt
git add tracked.txt
git -c user.name='Admission fixture' -c user.email='fixture@example.invalid' commit -qm 'Candidate'
revision="$(git rev-parse HEAD)"
printf 'Not an admitted DevKit PHAR\n' > "$scratch/devkit.phar"

expect_refusal() {
  local label="$1" pin="$2" diagnostic="$3" status=0
  KCODE_EXPECTED_REVISION="$pin" bash "$collector" "$scratch/devkit.phar" "$scratch/evidence" \
    > "$scratch/stdout" 2> "$scratch/stderr" || status=$?
  [[ "$status" == 2 && ! -e "$scratch/evidence" ]]
  grep -Fxq "$diagnostic" "$scratch/stderr"
  printf 'PASS: %s\n' "$label"
}

expect_refusal 'wrong expected revision' 0000000000000000000000000000000000000000 \
  'Checkout does not match the expected admission revision.'
expect_refusal 'empty expected revision' '' 'Checkout does not match the expected admission revision.'
printf 'edited\n' >> tracked.txt
expect_refusal 'modified tracked file' "$revision" 'Admission requires a clean checkout.'
git restore tracked.txt
printf 'new\n' > untracked.txt
expect_refusal 'unexpected untracked file' "$revision" 'Admission requires a clean checkout.'
rm untracked.txt

status=0
KCODE_EXPECTED_REVISION="$revision" bash "$collector" "$scratch/devkit.phar" "$scratch/evidence" \
  > "$scratch/stdout" 2> "$scratch/stderr" || status=$?
[[ "$status" == 1 && -d "$scratch/evidence" && ! -e "$scratch/evidence/revision.txt" ]]
grep -Fq ': FAILED' "$scratch/stdout"
printf 'PASS: clean matching revision reaches the independent DevKit pin check\n'

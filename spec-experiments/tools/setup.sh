#!/bin/sh
# Installs the analysis tools of SE-15 and SE-16 in this folder: nikic/php-parser 5.10.0 with
# Composer, and the analyzer of tomasvotruba/cognitive-complexity 1.3.0, the rule §29.1 runs in
# PHPStan, from its tag (its PHPStan rule classes are not loaded, so PHPStan is not needed).
set -eu
cd "$(dirname "$0")"
if [ ! -d cognitive-complexity ]; then
    git clone --quiet --depth 1 --branch 1.3.0 https://github.com/TomasVotruba/cognitive-complexity.git cognitive-complexity
fi
"${PHP84:-php8.4}" "$(command -v composer)" install --no-interaction --no-plugins --no-scripts --quiet

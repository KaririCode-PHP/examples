#!/bin/sh
# Installs the analysis tools of SE-15 to SE-21 in this folder: nikic/php-parser 5.10.0 with
# Composer, the analyzer of tomasvotruba/cognitive-complexity 1.3.0 from its tag (its PHPStan rule
# classes are not loaded, so PHPStan is not needed), and the two Python packages the naming
# experiments use to split and tag words.
set -eu
cd "$(dirname "$0")"
if [ ! -d cognitive-complexity ]; then
    git clone --quiet --depth 1 --branch 1.3.0 https://github.com/TomasVotruba/cognitive-complexity.git cognitive-complexity
fi
"${PHP84:-php8.4}" "$(command -v composer)" install --no-interaction --no-plugins --no-scripts --quiet
python3 -m pip install --quiet -r requirements.txt

# KaririCode Examples

> This was the README of the repository up to December 2026. It documents the
> records kept in this folder; their commands run from `evidence/`. The
> repository now starts at the [README](../README.md) one level up.

[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](../composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](../LICENSE)

Runnable examples, field guides and measured evidence for the KaririCode Framework and its libraries.

**Choose a problem, run the example, then break one assumption.** Every
project in this repository has its own Composer lock and its own tests, so it
runs alone, and its guide says what it proves and what it does not.

## Contents

- [Overview](#overview)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Field guide](#field-guide)
- [Framework examples](#framework-examples)
- [Library examples](#library-examples)
- [Evidence](#evidence)
- [Limits](#limits)
- [Development](#development)
- [Security](#security)
- [Contributing](#contributing)
- [License](#license)

## Overview

Choose by what you want to accomplish, not by directory name.

| Path | Start here | Next step |
| --- | --- | --- |
| **Start a project** | [Create and run a local Orders app](#usage) | [Adoption guide](adoption/README.md) |
| **Solve a business problem** | [Field Guide: checkout, telemetry and workspace](#field-guide) | [Engineering Journal](../journal/README.md) |
| **Learn an integration or library** | [Framework and transport examples](#framework-examples) | [Individual library examples](#library-examples) |
| **Check a technical claim** | [Benchmarks, reviews and experiments](#evidence) | Read the scenario, version and raw evidence before comparing numbers. |

Start with one example. Use the README and Composer lock in its directory; the
root manifest is a workspace anchor, not an installation for all examples.
The Field Guide teaches workflows; benchmark fixtures and experimental code
are evidence, not templates for production.

<details>
<summary>Directory map</summary>

```text
examples/
├── starter/                    a new orders project from the tested kernel
├── framework-orders/           orders through HttpKernel, the DI container and ARFA
├── transports/                 one quote over CLI, HTTP, gRPC and GraphQL
├── optional/                   SSE, WebSocket, escaped HTML and batch import
├── field-guide/                three domain workflows in SQLite
├── journal/                    tutorials paired with interactive models
├── adoption/                   the adoption guide, KC-25
├── libs/transformer/           6 examples · 32 rules
├── libs/sanitizer/             6 examples · 33 rules
├── libs/validator/             6 examples · 57 rules
├── libs/dotenv/                8 examples · the v5 workflows
├── libs/class-discovery/       13 examples · every scanner and filter
├── comparison/                 T-23, paired HTTP comparison
├── persistent/                 KC-28E and KC-28I, persistent HTTP on loopback
├── soak/                       KC-28F, ReleaseWorker stability
├── current-peers/              a matched HTTP screen against current PHP peers
├── benchmarks/http-capacity/   a complete HTTP application under a fixed budget
├── benchmarks/rosetta-duplicates/ exact-output duplicate detection across PHP, Go and Rust
├── results/                    the recorded results, KC-23 to KC-28I
└── spec-experiments/           23 preregistered tests of the specification's norms
```

</details>

## Requirements

- PHP 8.4 or 8.5 and Composer 2, for every project.
- mbstring, OpenSSL and tokenizer for the library examples.
- PDO SQLite for the field guide and the batch exercise.
- Linux and Python 3.12 for the transports and the optional exercises.
- Valgrind and Python 3 for the specification experiments.

Each project's README names anything else it needs.

## Installation

Clone the repository once. Each project installs its own locked packages, from
the repository root:

```bash
git clone --depth 1 https://github.com/KaririCode-PHP/examples.git
cd examples
composer -d validator-example install
composer -d validator-example test
```

The root `composer.json` installs nothing: it anchors the repository-wide
Devkit checks. To work on a library locally, configure a Composer path
repository in a disposable checkout and keep the published examples on
released packages.

## Usage

Create a local orders project and call it:

```bash
git clone --depth 1 https://github.com/KaririCode-PHP/examples.git
php examples/starter/create.php my-orders
cd my-orders
composer install
composer serve
```

Open <http://127.0.0.1:8000/health> and <http://127.0.0.1:8000/orders/1>. The
[starter](starter/README.md) copies the tested orders kernel, its tests and its
lock into a new, independent Composer project; it needs no global Devkit,
Docker, Node or database. For another port, run
`php local.php && php app.php doctor && php -S 127.0.0.1:8080 router.php` in the
generated directory and use port 8080 in both addresses.

## Field guide

Three domain workflows run their operations in SQLite. Each has an article that
asks one question, ties the output to the tests and says what the scenario does
not prove; the articles are in Portuguese. The [Engineering Journal](../journal/README.md) adds
interactive models of the clients and brokers around the same flows, in
English and Portuguese.

| Question | Concept | Code |
| --- | --- | --- |
| [The purchase went through. Why must a second attempt not charge again?](../field-guide/articles/checkout.md) | Idempotency and rollback | [Commerce](../field-guide/demo/checkout.php) |
| [Recover a lost checkout receipt](../field-guide/labs/checkout-recovery/README.md) | Lost response after commit, real lock timeout and retry | [Commerce lab](../field-guide/labs/checkout-recovery/) |
| [The oven sent reading 4 before reading 3. Which one should be confirmed?](../field-guide/articles/telemetry.md) | Continuous streams and recovery | [IoT](../field-guide/demo/telemetry.php) |
| [Two companies have a project 7. Which one was just changed?](../field-guide/articles/workspace.md) | Authorization and version control | [SaaS](../field-guide/demo/workspace.php) |

The suite checks the PHP snippets and the outputs the articles show. From the
repository root:

```bash
composer -d field-guide install
php field-guide/demo/checkout.php
php field-guide/demo/telemetry.php
php field-guide/demo/workspace.php
composer -d field-guide test
```

## Framework examples

| Example | What it shows | Needs, besides PHP and Composer |
| --- | --- | --- |
| [Orders](framework-orders/README.md) | one application on the real DI container, PSR-7 requests through HttpKernel, and the synchronous ARFA quote flow | nothing |
| [Transports](transports/README.md) | one quote over CLI, HTTP, gRPC and GraphQL behind the same access gate, case by case | mbstring, Python 3.12, Linux |
| [Optional exercises](optional/README.md) | SSE with resume, WebSocket, escaped HTML and a resumable batch import | mbstring, Python 3.12, Linux; PDO SQLite for batch |
| [Starter](starter/README.md) | a new Composer project from the tested orders kernel | nothing |

## Library examples

The five series install released packages from Packagist, and each supports
`composer test`. The guides separate attribute processing on typed objects
from the lower-level array APIs. Every script of every series runs, stopping at
the first failure, with:

```bash
set -e
for dir in transformer-example sanitizer-example validator-example dotenv-example classdiscovery-example; do
    composer -d "$dir" install --no-interaction
    composer -d "$dir" test
done
```

The validator scripts check their results with `assert()`. A `php.ini` with
`zend.assertions=-1`, the production default, compiles those checks out, so
`validator-example/run-all.php` runs each script with
`-d zend.assertions=1 -d assert.exception=1`; pass the same flags to run one of
them directly. The sanitizer scripts use a check that always runs.

### Transformer example

> **Turning raw data into clean, structured values** — 32 built-in transformation rules.

[`transformer-example/`](../transformer-example/) · [README](../transformer-example/README.md)

| # | Example | Highlights |
|---|---------|-----------|
| 01 | [user-profile.php](../transformer-example/examples/01-user-profile.php) | `#[Transform]` on a readonly DTO, `TransformedObject`, String + Brazilian + Date rules, `TransformationResult` inspection |
| 02 | [brazilian-documents.php](../transformer-example/examples/02-brazilian-documents.php) | CPF, CNPJ (alphanumeric too), CEP, phone — `AttributeTransformer` vs `TransformerEngine`, `isFieldTransformed()` |
| 03 | [product-import.php](../transformer-example/examples/03-product-import.php) | Numeric, Data (5), Encoding (3) rules, `TransformerConfiguration` |
| 04 | [data-pipeline.php](../transformer-example/examples/04-data-pipeline.php) | Structure (5) rules, dot notation, inline rules, two passes combined |
| 05 | [content-management.php](../transformer-example/examples/05-content-management.php) | Date (4) + Encoding (3), `timezone`, base64 round-trip, hash comparison |
| 06 | [all-rules.php](../transformer-example/examples/06-all-rules.php) | **All 32 rules** — parameter reference, expected outputs, registry coverage |

The 32 rules at a glance:

```text
Brazilian (4): cpf_to_digits  cnpj_to_digits  cep_to_digits  phone_format
Data      (5): csv_to_array  array_to_key_value  json_decode  json_encode  implode
Date      (4): age  date_to_iso8601  date_to_timestamp  relative_date
Encoding  (3): base64_encode  base64_decode  hash
Numeric   (4): currency_format  percentage  ordinal  number_to_words
String    (7): camel_case  snake_case  kebab_case  pascal_case  mask  reverse  repeat
Structure (5): flatten  unflatten  pluck  group_by  rename_keys
```

The array API, without a DTO:

```php
require getcwd() . '/transformer-example/vendor/autoload.php';

use KaririCode\Transformer\Core\TransformerEngine;

$engine = new TransformerEngine();       // the 32 built-in rules
$result = $engine->transform(
    ['name' => 'hello world', 'cpf' => '123.456.789-09'],
    ['name' => ['camel_case'], 'cpf' => ['cpf_to_digits']],
);

$result->get('name');                  // 'helloWorld'
$result->transformed;                  // ['name' => 'helloWorld', 'cpf' => '12345678909']
$result->wasTransformed();             // true
$result->transformedFields();          // ['name', 'cpf']
$result->isFieldTransformed('name');   // true
$result->transformationCount();        // 2
```

`#[Transform]` on objects goes through `AttributeTransformer`, which takes a
`PropertyInspector` and a `PropertyChangeApplier`; the example passes the
`ReflectionPropertyInspector` and `ReflectionChangeApplier` of
`kariricode/property-inspector`.

```bash
cd transformer-example && composer install && php examples/06-all-rules.php
```

### Sanitizer example

> **Cleaning and normalizing untrusted input** — 33 built-in sanitization rules.

[`sanitizer-example/`](../sanitizer-example/) · [README](../sanitizer-example/README.md) (in Portuguese)

| # | Example | Highlights |
|---|---------|-----------|
| 01 | [user-registration.php](../sanitizer-example/examples/01-user-registration.php) | `#[Sanitize]` DTO sanitized into a copy, trim/capitalize/email_filter/digits_only, normalized bio, `truncate` |
| 02 | [blog-post.php](../sanitizer-example/examples/02-blog-post.php) | `strip_tags` vs `html_purify`, slug generation, truncate |
| 03 | [brazilian-documents.php](../sanitizer-example/examples/03-brazilian-documents.php) | `format_cpf`, `format_cnpj` (alphanumeric CNPJ too), `format_cep`; why `digits_only` must not run before `format_cnpj` |
| 04 | [product-import.php](../sanitizer-example/examples/04-product-import.php) | `to_float → round → clamp`, `to_int`, `html_purify`, slug |
| 05 | [engine-api.php](../sanitizer-example/examples/05-engine-api.php) | `SanitizerEngine` on raw arrays, `SanitizationResult`, dot-notation nested fields, `normalize_date` |
| 06 | [all-rules-coverage.php](../sanitizer-example/examples/06-all-rules-coverage.php) | **All 33 rules** — the 14 that 01–05 skip, in depth, plus a smoke test of the other 19; fails if a registered rule goes unused |

The 33 rules at a glance:

```text
String    (12): trim  lower_case  upper_case  capitalize  slug  truncate
                normalize_whitespace  normalize_line_endings  pad  replace
                regex_replace  strip_non_printable
Html       (5): strip_tags  html_encode  html_decode  html_purify  url_encode
Numeric    (4): to_int  to_float  clamp  round
Type       (3): to_bool  to_string  to_array
Date       (2): normalize_date  timestamp_to_date
Filter     (4): digits_only  alpha_only  alphanumeric_only  email_filter
Brazilian  (3): format_cpf  format_cnpj  format_cep
```

The array API, without a DTO:

```php
require getcwd() . '/sanitizer-example/vendor/autoload.php';

use KaririCode\Sanitizer\Core\SanitizerEngine;

$engine = new SanitizerEngine();         // the 33 built-in rules
$result = $engine->sanitize(
    ['name' => '  walmir silva  ', 'price' => '-5'],
    [
        'name'  => ['trim', 'capitalize'],
        'price' => ['to_float', ['clamp', ['min' => 0.01, 'max' => 9999.99]]],
    ],
);

$result->sanitized;          // ['name' => 'Walmir Silva', 'price' => 0.01]
$result->modifiedFields();   // ['name', 'price']
```

`AttributeSanitizer` reads `#[Sanitize]` with the same two
`kariricode/property-inspector` classes and returns a sanitized copy; the object
it receives is never changed.

```bash
cd sanitizer-example && composer install && php examples/06-all-rules-coverage.php
```

### Validator example

> **Checking input against declarative rules** — 57 rules: 52 registered by alias, 5 built in code.

[`validator-example/`](../validator-example/) · [README](../validator-example/README.md)

| # | Example | Highlights |
|---|---------|-----------|
| 01 | [user-registration.php](../validator-example/examples/01-user-registration.php) | `#[Validate]`, `AttributeValidator`, every error of every field, `failedFields()`, `errorsFor()` |
| 02 | [ecommerce-product.php](../validator-example/examples/02-ecommerce-product.php) | Numeric, date and collection rules; `range` (inclusive) vs `between` (exclusive); one engine for DTOs and arrays |
| 03 | [brazilian-documents.php](../validator-example/examples/03-brazilian-documents.php) | `cpf`, `cnpj` (numeric and alphanumeric), `cep`, `pis`; batch checks with the engine |
| 04 | [crossfield-financial.php](../validator-example/examples/04-crossfield-financial.php) | `same_as`, `different_from`, `required_with`, `required_without`, `luhn`, `iban`, `bic` |
| 05 | [logic-advanced.php](../validator-example/examples/05-logic-advanced.php) | `#[ValidationGroup]`, `CallbackRule`, `CompositeRule`, `ConditionalRule`, `AtLeastOneOfRule`, `EachRule`, a custom alias |
| 06 | [all-rules-coverage.php](../validator-example/examples/06-all-rules-coverage.php) | **All 57 rules** — a valid and an invalid value per rule; fails unless every registered alias is exercised |

The 57 rules at a glance:

```text
Logic       (8): required  not_null  nullable  choice
                 + AtLeastOneOfRule  CallbackRule  CompositeRule  ConditionalRule
String     (15): email  url  length  pattern  not_empty  alpha  alphanumeric  uuid
                 ulid  ip  json  hostname  slug  starts_with  ends_with
Numeric     (6): integer  decimal  positive  negative  negative_or_zero  range
Comparison  (7): equal_to  not_equal_to  greater_than  greater_than_or_equal
                 less_than  less_than_or_equal  between
Date        (4): date_format  date_before  date_after  date_between
Type        (2): type  instance_of
Collection  (4): count  unique  key_exists  + EachRule
Cross-field (4): same_as  different_from  required_with  required_without
Financial   (3): luhn  iban  bic
Brazilian   (4): cpf  cnpj  cep  pis
```

The lower-case names are the 52 aliases `new ValidatorEngine()` registers. The
five `*Rule` classes wrap closures or other rules, so they are built in code.

The array API, without a DTO:

```php
require getcwd() . '/validator-example/vendor/autoload.php';

use KaririCode\Validator\Core\ValidatorEngine;

$engine = new ValidatorEngine();         // the 52 aliases
$result = $engine->validate(
    ['email' => 'ana@example', 'age' => 17],
    ['email' => ['required', 'email'], 'age' => ['integer', ['range', ['min' => 18]]]],
);

$result->isValid();                           // false
$result->failedFields();                      // ['email', 'age']
$result->messages();                          // ['email' => ['The email must be a valid email address.'],
                                              //  'age' => ['The age must be at least 18.']]
$result->firstErrorFor('email')?->errorCode;  // 'string.email'
```

`AttributeValidator` validates `#[Validate]` DTOs with the same engine and the
`ReflectionPropertyInspector` of `kariricode/property-inspector`.

```bash
cd validator-example && composer install && php run-all.php
```

### Dotenv example

> **Type-safe environment configuration** — loading, casting, validation, encryption, and cascading.

[`dotenv-example/`](../dotenv-example/) · [README](../dotenv-example/README.md)

| # | Example | Highlights |
|---|---------|-----------|
| 01 | [basic-loading.php](../dotenv-example/examples/01-basic-loading.php) | `$dotenv->load()`, `get()`, variable interpolation, `isLoaded()` |
| 02 | [type-casting.php](../dotenv-example/examples/02-type-casting.php) | Auto type detection: int, float, bool, null, JSON array |
| 03 | [validation-dsl.php](../dotenv-example/examples/03-validation-dsl.php) | Fluent DSL: `required`, `between`, `allowedValues`, `custom`, collect-all errors |
| 04 | [schema-validation.php](../dotenv-example/examples/04-schema-validation.php) | Declarative `.env.schema` — no PHP validation code needed |
| 05 | [encryption.php](../dotenv-example/examples/05-encryption.php) | AES-256-GCM: `KeyPair::generate()`, `Encryptor`, transparent decrypt on load |
| 06 | [processors.php](../dotenv-example/examples/06-processors.php) | `addProcessor()`: Trim, Base64, CSV, UrlNormalizer, custom by glob |
| 07 | [boot-env.php](../dotenv-example/examples/07-boot-env.php) | Cascade `.env → .env.local → .env.{env} → .env.{env}.local`, `debug()` |
| 08 | [env-helper.php](../dotenv-example/examples/08-env-helper.php) | `env()` helper (`use function KaririCode\Dotenv\env`) — typed, default-safe, Laravel-style |

The API in brief:

```php
require getcwd() . '/dotenv-example/vendor/autoload.php';

use KaririCode\Dotenv\Dotenv;
use KaririCode\Dotenv\Enum\LoadMode;
use KaririCode\Dotenv\ValueObject\DotenvConfiguration;
use function KaririCode\Dotenv\env;

$dotenv = new Dotenv(getcwd() . '/dotenv-example', new DotenvConfiguration(
    loadMode: LoadMode::Overwrite,
    typeCasting: true,
));
$dotenv->load();

env('DB_PORT');           // 5432 (int, auto-cast)
env('APP_DEBUG');         // false (bool)
env('MISSING', 'default'); // 'default' — never throws
```

```bash
cd dotenv-example && composer install && php run-all.php
```

### Class discovery example

> **Automatic class discovery** — token-based and reflection scanners, multi-tier caching, attribute filters.

[Registration and lifetimes](../classdiscovery-example/README.md)

| # | Example | Highlights |
|---|---------|-----------|
| 01 | [basic-file-scanner.php](../classdiscovery-example/examples/01-basic-file-scanner.php) | `FileScanner`, `DiscoveryResult`, scan timing; `ComposerNamespaceResolver` as a PSR-4 cross-check |
| 02 | [attribute-filter-route.php](../classdiscovery-example/examples/02-attribute-filter-route.php) | `AttributeFilter(Route::class)` — classes with `#[Route]` on the class, a method or a property |
| 03 | [service-auto-registration.php](../classdiscovery-example/examples/03-service-auto-registration.php) | Use `#[Service]` with ReflectionScanner and verify DI lifetimes |
| 04 | [event-listener-discovery.php](../classdiscovery-example/examples/04-event-listener-discovery.php) | Event dispatcher map from `#[EventListener]` |
| 05 | [file-cache-strategy.php](../classdiscovery-example/examples/05-file-cache-strategy.php) | `FileCacheStrategy` — cold vs warm performance comparison |
| 06 | [reflection-scanner.php](../classdiscovery-example/examples/06-reflection-scanner.php) | `ReflectionScanner` — full attribute instances, methods, properties |
| 07 | [attribute-scanner.php](../classdiscovery-example/examples/07-attribute-scanner.php) | `AttributeScanner` — `scanForAttribute()`, `scanForAttributes()`, `discover()`; never loads the scanned classes |
| 08 | [composite-filter.php](../classdiscovery-example/examples/08-composite-filter.php) | `new CompositeFilter(true\|false, …)` (all or any), `NamespaceFilter`, `InterfaceFilter`, `StructuralFilter` |
| 09 | [chain-cache-strategy.php](../classdiscovery-example/examples/09-chain-cache-strategy.php) | `ChainCacheStrategy` — Memory (L1) + File (L2) tiered cache |
| 10 | [directory-scanner.php](../classdiscovery-example/examples/10-directory-scanner.php) | `DirectoryScanner` — depth limit (a deeper tree is refused with error 8710), glob pattern, symlink policy |
| 11 | [dependency-analyzer.php](../classdiscovery-example/examples/11-dependency-analyzer.php) | `DependencyAnalyzer` — `DependencyGraph`, circular dependencies found by depth-first search as `DependencyCycle` |
| 12 | [result-methods.php](../classdiscovery-example/examples/12-result-methods.php) | `filter()`, `merge()`, `hasErrors()`, `hasClass()`, `getClass()` |
| 13 | [psr11-integration.php](../classdiscovery-example/examples/13-psr11-integration.php) | `ClassDiscoveryServiceProvider` in a `BindableContainer`, `ConfiguratorBridge` — framework integration |

The API in brief:

```php
require getcwd() . '/classdiscovery-example/vendor/autoload.php';

use KaririCode\ClassDiscovery\Example\Attribute\Route;
use KaririCode\ClassDiscovery\Core\Filter\AttributeFilter;
use KaririCode\ClassDiscovery\Core\Scanner\FileScanner;

$scanner = new FileScanner();                            // token-based, loads nothing
$scanner->addFilter(new AttributeFilter(Route::class));  // the attribute's FQCN

$result = $scanner->scan([getcwd() . '/classdiscovery-example/src/Controller']);

foreach ($result as $fqcn => $meta) {
    // $meta->filePath, $meta->attributes, $meta->methods, $meta->isFinal, ...
}

echo $result->count() . " controllers in "
   . round($result->getScanDuration() * 1000, 1) . " ms\n";
```

```bash
cd classdiscovery-example && composer install && php run-all.php
```

### Library versions

The lock of each example names the versions it was tested with.

| Library | Lock of the example | Examples | Rules / features |
|---------|---------------------|----------|------------------|
| [`kariricode/transformer`](https://github.com/KaririCode-PHP/transformer) | [libs/transformer](../libs/transformer/composer.lock) | 6 | 32 rules |
| [`kariricode/sanitizer`](https://github.com/KaririCode-PHP/sanitizer) | [libs/sanitizer](../libs/sanitizer/composer.lock) | 6 | 33 rules |
| [`kariricode/validator`](https://github.com/KaririCode-PHP/validator) | [libs/validator](../libs/validator/composer.lock) | 6 | 57 rules |
| [`kariricode/dotenv`](https://github.com/KaririCode-PHP/dotenv) | [libs/dotenv](../libs/dotenv/composer.lock) | 8 | Full feature set |
| [`kariricode/class-discovery`](https://github.com/KaririCode-PHP/class-discovery) | [libs/class-discovery](../libs/class-discovery/composer.lock) | 13 | All scanners & filters |
| [`kariricode/property-inspector`](https://github.com/KaririCode-PHP/property-inspector) | the locks of the first three | — | Attribute API of the transformer, sanitizer and validator examples |

## Evidence

Each record says how it was measured; read its scope before reusing a number.

| Study | Question | Records |
| --- | --- | --- |
| T-23, KC-23 | How does the KaririCode HTTP assembly compare with two alternatives in matched trials? | [protocol](comparison/README.md) · [results](results/kc23/README.md) |
| KC-26 | Which orders scenarios have evidence, and how strong is it? | [review](results/kc26/README.md) |
| KC-27 | What do isolated agent trials and the release checks show? | [results](results/kc27/README.md) |
| KC-28A | What do compiled route tables change? | [results](results/kc28a/README.md) |
| KC-28E | How do the adapters and workers behave at 1, 16 and 64 clients? | [protocol](persistent/README.md) · [results](results/kc28e/README.md) |
| KC-28F | Do memory, isolation and latency hold over 15 minutes in one worker? | [protocol](soak/README.md) · [results](results/kc28f/README.md) |
| KC-28G | What does building native PSR-7 messages cost? | [results](results/kc28g/README.md) |
| KC-28H | What did the native HTTP optimization change, with stream parity? | [results](results/kc28h/README.md) |
| KC-28I | Does that optimization hold under concurrent load? | [results](results/kc28i/README.md) |
| Current peers | How does the framework compare with current Laravel and Symfony components? | [screen](current-peers/README.md) |
| Rosetta duplicate detection | Can an exact mathematical filter and sparse index reduce duplicate-matching compute? | [benchmark](benchmarks/rosetta-duplicates/README.md) |
| HTTP capacity | How much does a complete HTTP application serve under a fixed resource budget? | [benchmark](benchmarks/http-capacity/README.md) |
| SE-01 to SE-23 | What do the specification's norms cost, and how does the ecosystem follow them? | [experiments](spec-experiments/README.md) |

## Limits

- **Local development only.** The starter, the built-in servers and the
  network tests bind to loopback and use synthetic data and identities; none of
  them is a production deployment ([starter](starter/README.md)).
- **Evidence is scoped.** A result holds for the machine, runner, PHP build and
  revision it names. The orders review holds production promotion and grants no
  support window or conformance upgrade ([KC-26](results/kc26/README.md)).
- **One machine for the specification experiments.** Their numbers come from
  one cloud VM and one build each of PHP 8.4 and 8.5; replication on a second
  machine is pending ([limits](spec-experiments/README.md#limits)).
- **Released packages only.** The library examples pin published versions; a
  change in a library shows here only after its release.

## Development

The Orders starter and the Field Guide use Framework 6.6; the library
examples use published releases from the post-refactor ecosystem.
[KaririCode Specification 4.8.1](https://github.com/KaririCode-PHP/specification/tree/v4.8.1)
is the engineering reference. This is an example workspace, not a released
component claiming ARFA or ASVS conformance. A root component-level
specification check does not certify the individual projects.

Each project owns its `composer.json`, its lock and its tests, run with
`composer -d <project> test`. The workflows in `.github/workflows/` run them in
CI: the field guide and the five library series on PHP 8.4 and 8.5
(`field-guide.yml`), the framework examples and the native HTTP integration on
both versions, and each study on the runner its record names. At the root, the workspace manifest anchors the
repository-wide checks of [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit):
`composer validate` and `kcode secret:scan`, with Devkit 1.9.1 pinned by its
SHA-256 in `.github/workflows/devkit-examples.yml`. The specification
experiments run with `python3 spec-experiments/harness/lab.py check`, as their
[README](spec-experiments/README.md#running) describes.

## Security

Report a vulnerability privately through
[GitHub security advisories](https://github.com/KaririCode-PHP/examples/security/advisories/new);
please do not open a public issue.

## Contributing

Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/examples/issues); pull
requests must pass the checks of the projects they touch.

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework

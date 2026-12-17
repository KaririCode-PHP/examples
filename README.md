# KaririCode Examples

[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)

**Choose a problem, run the example, then break one assumption.** Each
project has its own Composer lock. Start with [the field guide](field-guide/README.md)
for three domain workflows or [create an HTTP project](#start-a-local-orders-project).
[Comece aqui · English and português](adoption/README.md)

## Guia de campo · Artigos em português

Explore os fluxos no [Engineering Journal](journal/README.md). Os exemplos PHP
executam as operações em SQLite; as simulações do Journal explicam a interação
com clientes e brokers. Cada artigo liga a saída aos testes e explicita o que
o cenário não comprova.

| Pergunta | Conceito | Código |
| --- | --- | --- |
| [A compra deu certo. Por que a segunda tentativa não pode cobrar de novo?](field-guide/articles/checkout.md) | Idempotência e rollback | [Comércio](field-guide/demo/checkout.php) |
| [O forno enviou a leitura 4 antes da 3. Qual delas confirmar?](field-guide/articles/telemetry.md) | Fluxos contínuos e recuperação | [IoT](field-guide/demo/telemetry.php) |
| [Duas empresas têm um projeto 7. Qual delas acabou de ser alterada?](field-guide/articles/workspace.md) | Autorização e controle de versão | [SaaS](field-guide/demo/workspace.php) |

Os trechos de PHP e as saídas dos artigos são conferidos pela suíte.
Para executar a série a partir da raiz do repositório, use PHP 8.4 ou 8.5
com mbstring, PDO SQLite e Composer 2.

```sh
composer -d field-guide install
php field-guide/demo/checkout.php
php field-guide/demo/telemetry.php
php field-guide/demo/workspace.php
composer -d field-guide test
```

## Explore by task

| Goal | Start here |
| --- | --- |
| Follow a request through the framework | [Orders and attribute-driven preparation](framework-orders/README.md) |
| Compare one quote across protocols | [CLI, HTTP, gRPC and GraphQL](transports/README.md) |
| Stream events or resume a file import | [SSE, WebSocket, escaped HTML and batch](optional/README.md) |
| Learn individual libraries | [39 scripts across five packages](#overview) |
| Inspect the evidence behind a claim | [Benchmarks and adoption studies](#evidence) |

## Start a local orders project

With PHP 8.4 or 8.5 and Composer 2, run

```sh
git clone --depth 1 https://github.com/KaririCode-PHP/examples.git
php examples/starter/create.php my-orders
cd my-orders
composer install
composer serve
```

Open http://127.0.0.1:8000/health and http://127.0.0.1:8000/orders/1. The [starter candidate](starter/README.md) copies the tested orders kernel, tests and lock into a new independent Composer project. No global Devkit, Docker, Node or database is needed. Local development only.

For another local port, run `php local.php && php app.php doctor && php -S 127.0.0.1:8080 router.php` from the generated directory and use port 8080 in both URLs. The launcher uses the project root.

## Contents

- [Overview](#overview)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Framework orders](framework-orders/README.md)
- [Transformer example](#transformer-example)
- [Sanitizer example](#sanitizer-example)
- [Validator example](#validator-example)
- [Dotenv example](#dotenv-example)
- [ClassDiscovery example](#classdiscovery-example)
- [Library versions](#library-versions)
- [Security](#security)
- [Contributing](#contributing)
- [License](#license)

## Overview

The five standalone series below install released packages from Packagist.
Each project supports `composer test`. The guides distinguish attribute
processing on typed objects from the lower-level array APIs.

```
examples/
├── transformer-example/       # 6 examples · 32 rules
├── sanitizer-example/         # 6 examples · 33 rules
├── validator-example/         # 6 examples · 57 rules
├── dotenv-example/            # 8 examples · full v4 feature set
└── classdiscovery-example/    # 13 examples · all scanners & filters
```

## Requirements

- PHP 8.4 or newer
- Composer
- Enable mbstring, OpenSSL and tokenizer for the standalone series.
- The field guide also needs PDO SQLite.

## Installation

From the repository root, choose a project and install its locked packages.

```sh
composer -d validator-example install
composer -d validator-example test
```

To work on a library locally, configure a Composer path repository in a
disposable checkout. Keep the published examples on released packages.

## Usage

### Individual projects

Run one command from the repository root after installing that project.

```sh
php transformer-example/examples/06-all-rules.php
php sanitizer-example/examples/06-all-rules-coverage.php
php validator-example/run-all.php
php dotenv-example/run-all.php
php classdiscovery-example/run-all.php
```

The validator scripts check their results with `assert()`. A php.ini with
`zend.assertions=-1`, the production default, compiles those checks out, so
`validator-example/run-all.php` runs each script with
`-d zend.assertions=1 -d assert.exception=1`. Pass the same flags to run one of
them directly. The sanitizer scripts use a check that always runs.

### All at once

From the repository root, this runs every script of every example and stops at
the first failure:

```bash
set -e
for dir in transformer-example sanitizer-example validator-example dotenv-example classdiscovery-example; do
    composer -d "$dir" install --no-interaction
    composer -d "$dir" test
done
```

## Transformer example

> **Turning raw data into clean, structured values** — 32 built-in transformation rules.

[`transformer-example/`](transformer-example/) · [README](transformer-example/README.md)

### What it covers

| # | Example | Highlights |
|---|---------|-----------|
| 01 | [user-profile.php](transformer-example/examples/01-user-profile.php) | `#[Transform]` on a readonly DTO, `TransformedObject`, String + Brazilian + Date rules, `TransformationResult` inspection |
| 02 | [brazilian-documents.php](transformer-example/examples/02-brazilian-documents.php) | CPF, CNPJ (alphanumeric too), CEP, phone — `AttributeTransformer` vs `TransformerEngine`, `isFieldTransformed()` |
| 03 | [product-import.php](transformer-example/examples/03-product-import.php) | Numeric, Data (5), Encoding (3) rules, `TransformerConfiguration` |
| 04 | [data-pipeline.php](transformer-example/examples/04-data-pipeline.php) | Structure (5) rules, dot notation, inline rules, two passes combined |
| 05 | [content-management.php](transformer-example/examples/05-content-management.php) | Date (4) + Encoding (3), `timezone`, base64 round-trip, hash comparison |
| 06 | [all-rules.php](transformer-example/examples/06-all-rules.php) | **All 32 rules** — parameter reference, expected outputs, registry coverage |

### All 32 rules at a glance

```
Brazilian (4): cpf_to_digits  cnpj_to_digits  cep_to_digits  phone_format
Data      (5): csv_to_array  array_to_key_value  json_decode  json_encode  implode
Date      (4): age  date_to_iso8601  date_to_timestamp  relative_date
Encoding  (3): base64_encode  base64_decode  hash
Numeric   (4): currency_format  percentage  ordinal  number_to_words
String    (7): camel_case  snake_case  kebab_case  pascal_case  mask  reverse  repeat
Structure (5): flatten  unflatten  pluck  group_by  rename_keys
```

### Array API

```php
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

## Sanitizer example

> **Cleaning and normalizing untrusted input** — 33 built-in sanitization rules.

[`sanitizer-example/`](sanitizer-example/) · [README](sanitizer-example/README.md) (in Portuguese)

### What it covers

| # | Example | Highlights |
|---|---------|-----------|
| 01 | [user-registration.php](sanitizer-example/examples/01-user-registration.php) | `#[Sanitize]` DTO sanitized into a copy, trim/capitalize/email_filter/digits_only, normalized bio, `truncate` |
| 02 | [blog-post.php](sanitizer-example/examples/02-blog-post.php) | `strip_tags` vs `html_purify`, slug generation, truncate |
| 03 | [brazilian-documents.php](sanitizer-example/examples/03-brazilian-documents.php) | `format_cpf`, `format_cnpj` (alphanumeric CNPJ too), `format_cep`; why `digits_only` must not run before `format_cnpj` |
| 04 | [product-import.php](sanitizer-example/examples/04-product-import.php) | `to_float → round → clamp`, `to_int`, `html_purify`, slug |
| 05 | [engine-api.php](sanitizer-example/examples/05-engine-api.php) | `SanitizerEngine` on raw arrays, `SanitizationResult`, dot-notation nested fields, `normalize_date` |
| 06 | [all-rules-coverage.php](sanitizer-example/examples/06-all-rules-coverage.php) | **All 33 rules** — the 14 that 01–05 skip, in depth, plus a smoke test of the other 19; fails if a registered rule goes unused |

### All 33 rules at a glance

```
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

### Array API

```php
use KaririCode\Sanitizer\Core\SanitizerEngine;

// Array API — no DTO needed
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

## Validator example

> **Checking input against declarative rules** — 57 rules: 52 registered by alias, 5 built in code.

[`validator-example/`](validator-example/) · [README](validator-example/README.md)

### What it covers

| # | Example | Highlights |
|---|---------|-----------|
| 01 | [user-registration.php](validator-example/examples/01-user-registration.php) | `#[Validate]`, `AttributeValidator`, every error of every field, `failedFields()`, `errorsFor()` |
| 02 | [ecommerce-product.php](validator-example/examples/02-ecommerce-product.php) | Numeric, date and collection rules; `range` (inclusive) vs `between` (exclusive); one engine for DTOs and arrays |
| 03 | [brazilian-documents.php](validator-example/examples/03-brazilian-documents.php) | `cpf`, `cnpj` (numeric and alphanumeric), `cep`, `pis`; batch checks with the engine |
| 04 | [crossfield-financial.php](validator-example/examples/04-crossfield-financial.php) | `same_as`, `different_from`, `required_with`, `required_without`, `luhn`, `iban`, `bic` |
| 05 | [logic-advanced.php](validator-example/examples/05-logic-advanced.php) | `#[ValidationGroup]`, `CallbackRule`, `CompositeRule`, `ConditionalRule`, `AtLeastOneOfRule`, `EachRule`, a custom alias |
| 06 | [all-rules-coverage.php](validator-example/examples/06-all-rules-coverage.php) | **All 57 rules** — a valid and an invalid value per rule; fails unless every registered alias is exercised |

### All 57 rules at a glance

```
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

### Array API

```php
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

## Dotenv example

> **Type-safe environment configuration** — loading, casting, validation, encryption, and cascading.

[`dotenv-example/`](dotenv-example/) · [README](dotenv-example/README.md)

### What it covers

| # | Example | Highlights |
|---|---------|-----------|
| 01 | [basic-loading.php](dotenv-example/examples/01-basic-loading.php) | `$dotenv->load()`, `get()`, variable interpolation, `isLoaded()` |
| 02 | [type-casting.php](dotenv-example/examples/02-type-casting.php) | Auto type detection: int, float, bool, null, JSON array |
| 03 | [validation-dsl.php](dotenv-example/examples/03-validation-dsl.php) | Fluent DSL: `required`, `between`, `allowedValues`, `custom`, collect-all errors |
| 04 | [schema-validation.php](dotenv-example/examples/04-schema-validation.php) | Declarative `.env.schema` — no PHP validation code needed |
| 05 | [encryption.php](dotenv-example/examples/05-encryption.php) | AES-256-GCM: `KeyPair::generate()`, `Encryptor`, transparent decrypt on load |
| 06 | [processors.php](dotenv-example/examples/06-processors.php) | `addProcessor()`: Trim, Base64, CSV, UrlNormalizer, custom by glob |
| 07 | [boot-env.php](dotenv-example/examples/07-boot-env.php) | Cascade `.env → .env.local → .env.{env} → .env.{env}.local`, `debug()` |
| 08 | [env-helper.php](dotenv-example/examples/08-env-helper.php) | `env()` helper (`use function KaririCode\Dotenv\env`) — typed, default-safe, Laravel-style |

### Quick API

```php
use KaririCode\Dotenv\Dotenv;
use KaririCode\Dotenv\Enum\LoadMode;
use KaririCode\Dotenv\ValueObject\DotenvConfiguration;
use function KaririCode\Dotenv\env;

$dotenv = new Dotenv(__DIR__, new DotenvConfiguration(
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

## ClassDiscovery example

> **Automatic class discovery** — token-based and reflection scanners, multi-tier caching, attribute filters.

[Registration and lifetimes](classdiscovery-example/README.md)

### What it covers

| # | Example | Highlights |
|---|---------|-----------|
| 01 | [basic-file-scanner.php](classdiscovery-example/examples/01-basic-file-scanner.php) | `FileScanner`, `DiscoveryResult`, scan timing; `ComposerNamespaceResolver` as a PSR-4 cross-check |
| 02 | [attribute-filter-route.php](classdiscovery-example/examples/02-attribute-filter-route.php) | `AttributeFilter(Route::class)` — classes with `#[Route]` on the class, a method or a property |
| 03 | [service-auto-registration.php](classdiscovery-example/examples/03-service-auto-registration.php) | Use `#[Service]` with ReflectionScanner and verify DI lifetimes |
| 04 | [event-listener-discovery.php](classdiscovery-example/examples/04-event-listener-discovery.php) | Event dispatcher map from `#[EventListener]` |
| 05 | [file-cache-strategy.php](classdiscovery-example/examples/05-file-cache-strategy.php) | `FileCacheStrategy` — cold vs warm performance comparison |
| 06 | [reflection-scanner.php](classdiscovery-example/examples/06-reflection-scanner.php) | `ReflectionScanner` — full attribute instances, methods, properties |
| 07 | [attribute-scanner.php](classdiscovery-example/examples/07-attribute-scanner.php) | `AttributeScanner` — `scanForAttribute()`, `scanForAttributes()`, `discover()`; never loads the scanned classes |
| 08 | [composite-filter.php](classdiscovery-example/examples/08-composite-filter.php) | `new CompositeFilter(true\|false, …)` (all or any), `NamespaceFilter`, `InterfaceFilter`, `StructuralFilter` |
| 09 | [chain-cache-strategy.php](classdiscovery-example/examples/09-chain-cache-strategy.php) | `ChainCacheStrategy` — Memory (L1) + File (L2) tiered cache |
| 10 | [directory-scanner.php](classdiscovery-example/examples/10-directory-scanner.php) | `DirectoryScanner` — depth limit (a deeper tree is refused with error 8710), glob pattern, symlink policy |
| 11 | [dependency-analyzer.php](classdiscovery-example/examples/11-dependency-analyzer.php) | `DependencyAnalyzer` — `DependencyGraph`, circular dependencies found by depth-first search as `DependencyCycle` |
| 12 | [result-methods.php](classdiscovery-example/examples/12-result-methods.php) | `filter()`, `merge()`, `hasErrors()`, `hasClass()`, `getClass()` |
| 13 | [psr11-integration.php](classdiscovery-example/examples/13-psr11-integration.php) | `ClassDiscoveryServiceProvider` in a `BindableContainer`, `ConfiguratorBridge` — framework integration |

### Quick API

```php
use KaririCode\ClassDiscovery\Example\Attribute\Route;
use KaririCode\ClassDiscovery\Filter\AttributeFilter;
use KaririCode\ClassDiscovery\Scanner\FileScanner;

$scanner = new FileScanner();                            // token-based, loads nothing
$scanner->addFilter(new AttributeFilter(Route::class));  // the attribute's FQCN

$result = $scanner->scan([__DIR__ . '/src/Controller']);

foreach ($result as $fqcn => $meta) {
    // $meta->filePath, $meta->attributes, $meta->methods, $meta->isFinal, ...
}

echo $result->count() . " controllers in "
   . round($result->getScanDuration() * 1000, 1) . " ms\n";
```

```bash
cd classdiscovery-example && composer install && php run-all.php
```

## Library versions

| Library | Tested with | Constraint in the example | Examples | Rules / features |
|---------|-------------|---------------------------|----------|------------------|
| [`kariricode/transformer`](https://github.com/KaririCode-PHP/transformer) | 3.2.0 | `^3.2` | 6 | 32 rules |
| [`kariricode/sanitizer`](https://github.com/KaririCode-PHP/sanitizer) | 2.2.0 | `^2.2` | 6 | 33 rules |
| [`kariricode/validator`](https://github.com/KaririCode-PHP/validator) | 3.2.0 | `^3.2` | 6 | 57 rules |
| [`kariricode/dotenv`](https://github.com/KaririCode-PHP/dotenv) | 4.5.0 | `^4.5` | 8 | Full feature set |
| [`kariricode/class-discovery`](https://github.com/KaririCode-PHP/class-discovery) | 2.1.0 | `^2.1` | 13 | All scanners & filters |
| [`kariricode/property-inspector`](https://github.com/KaririCode-PHP/property-inspector) | 3.0.0 | `^3.0` | — | Attribute API of the transformer, sanitizer and validator examples |

## Evidence

[Orders evidence review](results/kc26/README.md) documents the open acceptance criteria.
[Agent trials and HTTP investigation](results/kc27/README.md) follow up on those observations.

See the [paired HTTP benchmark](comparison/README.md) for methodology, limitations and reproducible runs. Review the [measured results and raw histograms](results/kc23/README.md).
See the [persistent HTTP results](results/kc28e/README.md) for adapter and worker measurements at 1, 16 and 64 clients.
See the [worker stability study](results/kc28f/README.md) for memory, isolation and latency over 15 minutes.
See the [native HTTP measurements](results/kc28g/README.md) for stream and message construction costs.
See the [paired native HTTP optimization study](results/kc28h/README.md) for before-and-after measurements and stream parity.
See the [paired framework and runtime results](results/kc28i/README.md) for the HTTP optimization under concurrent load.
The [specification experiments](spec-experiments/README.md) test, one preregistered hypothesis at a time, the norms of the KaririCode Specification that trade readability against performance.

---

<div align="center">

Part of the [KaririCode Framework](https://kariricode.org) ecosystem.

[GitHub Organization](https://github.com/KaririCode-PHP) · [Packagist](https://packagist.org/packages/kariricode/) · [Community](https://kariricode.org/community) · [Docs](https://docs.kariricode.org)

*Built with ❤️ by [Walmir Silva](https://github.com/walmirsilva) · KaririCode Framework*

</div>

## Security

Report a vulnerability privately through
[GitHub security advisories](https://github.com/KaririCode-PHP/examples/security/advisories/new);
please do not open a public issue.

## Contributing

Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/examples/issues); pull
requests must pass the CI gates.

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework

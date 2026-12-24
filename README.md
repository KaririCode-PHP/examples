# KaririCode Examples

Runnable applications and library walkthroughs for the
[KaririCode Framework](https://github.com/KaririCode-PHP/framework). The
framework examples are written by [kcli](https://github.com/KaririCode-PHP/cli),
and CI checks on every change that they still match what kcli writes.

## Build an application, step by step

[Build a bookshop](tutorials/bookshop/en/README.md) starts from an empty folder and ends with a
catalog, orders, keys for the staff and a release: seven chapters, with each command, each file
and each answer. It is also [in Portuguese](tutorials/bookshop/pt-br/README.md). CI follows it
from an empty folder, so what the text shows is what the application answers.

## Start here

| Example | What it shows |
|---|---|
| [01-first-app](01-first-app) | What `kcli new` writes: a health check and a first flow served over HTTP and the console, with tests |
| [02-place-order](02-place-order) | A second flow from `kcli make:flow` with a business rule: a catalog check and a price |
| [03-rest-api](03-rest-api) | A REST resource from `kcli make:resource`: pages, ETags, 304, merge patch with If-Match and 412, problem details, and its OpenAPI document |
| [04-auth](04-auth) | The same API with its writes guarded: API keys from kariricode/authenticator and a policy of kariricode/authorization; 401 and 403 as problem details |
| [05-data](05-data) | The same API on a database with kariricode/orm: a migration, an entity and a store on the ORM session, built by the container |
| [06-bookshop](06-bookshop) | The application of the tutorial: orders priced from a catalog in a database, over HTTP and the console, with the writes of the catalog guarded |

```bash
git clone https://github.com/KaririCode-PHP/examples.git
cd examples/01-first-app
composer install && kcli serve
```

Then, in another terminal, `curl http://127.0.0.1:8000/health` answers
`{"status":"ok"}`. Each example's README has the rest of its requests.

You need PHP 8.4 or 8.5, Composer 2 and
[KaririCode CLI](https://github.com/KaririCode-PHP/cli) 5.6.0 or newer
(`composer global require kariricode/cli`), which serves the examples and
runs the migrations of 05-data. CI writes the five again with the 5.6.0
release and tests them on PHP 8.4 and 8.5.

## Reserve stock on PostgreSQL

The [stock reservation lab](labs/orm-stock-reservation) starts with five units. It
reserves two, retries the same request without charging stock twice, and forces a
failure after the ORM flush so you can see stock and the outbox roll back together.
It uses KaririCode ORM and a disposable PostgreSQL database, without changing the
generated 05-data example. The lab includes DevKit prompts for a blind adoption
review.

## Boot the ecosystem together

The [ecosystem integration lab](labs/ecosystem-integration) configures fifteen providers
with one sealed configuration and checks how they behave together: names, order, broken
settings, fibers, tenants and the recipes of `kcli add`. It runs with the published
versions and with the corrections in `main` that no release has yet.

## Scan in development, compile for production

The [discovered services lab](labs/discovered-services) declares services with
attributes and builds the same checkout twice: from a scan of `src/` and from the
compiled container. It compares what the checkout received, breaks a dependency to see
the deployment stop, and asks for one service from two Fibers.

## One use case for HTTP and MCP

The [books lab](labs/books-http-mcp) joins 04-auth and 05-data without changing them, and
adds an authenticated tenant and a key that commits with the book and its result. It kills
the process before and after the commit, repeats the call, and shows one book. A key used at
one door is used at the other. The MCP door runs on kariricode/mcp, which is in review and has
no release.

## Library examples

Each folder under `libs/` pins one library in its `composer.lock`.
`composer install` and `composer test` in a folder run its scripts with
assertions on, as CI does; the snippets below run from the repository root.

### Transformer

[libs/transformer](libs/transformer), kariricode/transformer:

```php
require getcwd() . '/libs/transformer/vendor/autoload.php';

use KaririCode\Transformer\Core\TransformerEngine;

$engine = new TransformerEngine();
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

### Sanitizer

[libs/sanitizer](libs/sanitizer), kariricode/sanitizer:

```php
require getcwd() . '/libs/sanitizer/vendor/autoload.php';

use KaririCode\Sanitizer\Core\SanitizerEngine;

$engine = new SanitizerEngine();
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

### Validator

[libs/validator](libs/validator), kariricode/validator:

```php
require getcwd() . '/libs/validator/vendor/autoload.php';

use KaririCode\Validator\Core\ValidatorEngine;

$engine = new ValidatorEngine();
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

### Dotenv

[libs/dotenv](libs/dotenv), kariricode/dotenv:

```php
require getcwd() . '/libs/dotenv/vendor/autoload.php';

use KaririCode\Dotenv\Dotenv;
use KaririCode\Dotenv\Enum\LoadMode;
use KaririCode\Dotenv\ValueObject\DotenvConfiguration;
use function KaririCode\Dotenv\env;

$dotenv = new Dotenv(getcwd() . '/libs/dotenv', new DotenvConfiguration(
    loadMode: LoadMode::Overwrite,
    typeCasting: true,
));
$dotenv->load();

env('DB_PORT');           // 5432 (int, auto-cast)
env('APP_DEBUG');         // false (bool)
env('MISSING', 'default'); // 'default' — never throws
```

### Class discovery

[libs/class-discovery](libs/class-discovery), kariricode/class-discovery:

```php
require getcwd() . '/libs/class-discovery/vendor/autoload.php';

use KaririCode\ClassDiscovery\Example\Attribute\Route;
use KaririCode\ClassDiscovery\Core\Filter\AttributeFilter;
use KaririCode\ClassDiscovery\Core\Scanner\FileScanner;

$scanner = new FileScanner();                            // token-based, loads nothing
$scanner->addFilter(new AttributeFilter(Route::class));  // the attribute's FQCN

$result = $scanner->scan([getcwd() . '/libs/class-discovery/src/Controller']);

foreach ($result as $fqcn => $meta) {
    // $meta->filePath, $meta->attributes, $meta->methods, $meta->isFinal, ...
}

echo $result->count() . " controllers in "
   . round($result->getScanDuration() * 1000, 1) . " ms\n";
```

## Guides

- [field-guide](field-guide): three ARFA workflows and what the application
  actually commits.
- [journal](journal): tutorials that pair a runnable example with an
  interactive model.

## Evidence

[evidence](evidence) keeps the records of the 5.0 reviews: the orders
starter, the KC reviews, the benchmarks and comparisons with other
frameworks, the soak runs and the specification experiments. They are
measurements, not tutorials, and their commands run from `evidence/`.

- [Rosetta duplicate detection](evidence/benchmarks/rosetta-duplicates/README.md):
  exact-result compute benchmark with KaririCode Queue and Dependency Injection,
  compared with the pinned upstream PHP, Go and Rust implementations.

## How the framework examples are checked

The [framework examples workflow](.github/workflows/framework-examples.yml)
runs each example's `regenerate.sh` in an empty directory with kcli and
compares the result with the committed files. A file changed by hand after
kcli wrote it is listed in the example's `EDITED` file; every other file
must match byte for byte. The workflow then installs the example from its
lock, runs `kcode quality` and calls the health check over HTTP.

## License

MIT; see [LICENSE](LICENSE).

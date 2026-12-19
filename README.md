# KaririCode Examples

Runnable applications and library walkthroughs for the
[KaririCode Framework](https://github.com/KaririCode-PHP/framework). The
framework examples are written by [kcli](https://github.com/KaririCode-PHP/cli),
and CI checks on every change that they still match what kcli writes.

## Start here

| Example | What it shows |
|---|---|
| [01-first-app](01-first-app) | What `kcli new` writes: a health check and a first flow served over HTTP and the console, with tests |
| [02-place-order](02-place-order) | A second flow from `kcli make:flow` with a business rule: a catalog check and a price |

```bash
git clone https://github.com/KaririCode-PHP/examples.git
cd examples/01-first-app
composer install && composer serve
```

Then, in another terminal, `curl http://127.0.0.1:8000/health` answers
`{"status":"ok"}`. Each example's README has the rest of its requests.

You need PHP 8.4 or 8.5 and Composer 2.

## Library examples

Each folder runs one script per rule of its library. After `composer install`
in a folder, the snippet below runs from the repository root.

### Transformer

[transformer-example](transformer-example), kariricode/transformer:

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

### Sanitizer

[sanitizer-example](sanitizer-example), kariricode/sanitizer:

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

### Validator

[validator-example](validator-example), kariricode/validator:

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

### Dotenv

[dotenv-example](dotenv-example), kariricode/dotenv:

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

### Class discovery

[classdiscovery-example](classdiscovery-example), kariricode/class-discovery:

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

## How the framework examples are checked

The [framework examples workflow](.github/workflows/framework-examples.yml)
runs each example's `regenerate.sh` in an empty directory with kcli and
compares the result with the committed files. A file changed by hand after
kcli wrote it is listed in the example's `EDITED` file; every other file
must match byte for byte. The workflow then installs the example from its
lock, runs `kcode quality` and calls the health check over HTTP.

## License

MIT; see [LICENSE](LICENSE).

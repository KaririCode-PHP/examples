# KaririCode Transformer — Examples

Real-world examples for [`kariricode/transformer`](https://github.com/KaririCode-PHP/transformer) **v4.3.0**.

## Requirements

- PHP **8.4+** with `ext-mbstring`
- Composer

## Installation

```bash
composer install
```

Run `composer test` to execute all six scripts with the locked release.

`#[Transform]` on objects goes through two kariricode/contract ports: a
`PropertyInspector` reads the attributes and a `PropertyChangeApplier` writes
the transformed values into a copy. The attribute API uses
`kariricode/property-inspector` (^4.1.1, required in `composer.json`), whose
`ReflectionPropertyInspector` and `ReflectionChangeApplier` implement them.

## Running

```bash
php examples/01-user-profile.php
php examples/02-brazilian-documents.php
php examples/03-product-import.php
php examples/04-data-pipeline.php
php examples/05-content-management.php
php examples/06-all-rules.php       # smoke test — all 32 rules, every output checked (exit 1 on a failure)
composer test     # the six scripts, with assertions on, as CI runs them
```

## Examples

| File | Scenario | Key topics |
|------|----------|------------|
| `01-user-profile.php` | User profile normalization | `#[Transform]` on a readonly DTO, `TransformedObject`, String, Brazilian, Date, `TransformationResult` |
| `02-brazilian-documents.php` | CPF, CNPJ (alphanumeric too), CEP, phone | Attribute API vs Engine API, `isFieldTransformed()` |
| `03-product-import.php` | Product import pipeline | Numeric, Data (5), Encoding (3), `TransformerConfiguration` |
| `04-data-pipeline.php` | Analytics ETL | Structure (5), dot notation, inline rules, combining two passes, pipeline log |
| `05-content-management.php` | CMS article metadata | Date (4) + Encoding (3), `timezone`, base64 round-trip, hash comparison |
| `06-all-rules.php` | **All 32 rules smoke test** | Complete parameter reference, expected outputs, registry coverage |

---

## API Quick Reference

```php
use KaririCode\Transformer\Core\TransformerEngine;

// 1. Engine API (raw array) — new TransformerEngine() holds the 32 built-in aliases
$engine = new TransformerEngine();
$result = $engine->transform(
    ['name' => 'hello world', 'cpf' => '123.456.789-09'],
    ['name' => ['camel_case'], 'cpf' => ['cpf_to_digits']]
);
$result->get('name');                  // "helloWorld" (dotted paths too: get('user.name'))
$result->transformed;                  // full transformed array
$result->original;                     // the input, as given
$result->wasTransformed();             // bool
$result->transformedFields();          // list of changed field names
$result->isFieldTransformed('name');   // bool
$result->transformationCount();        // int — number of recorded changes (0 if tracking disabled)
$result->transformations;              // list<FieldTransformation>: field, ruleName, before, after
$result->transformationsFor('name');   // the changes of one field

// 2. Attribute API (DTO) — returns a transformed copy; the DTO passed in is never modified
use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;
use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;
use KaririCode\Transformer\Attribute\Transform;
use KaririCode\Transformer\Core\AttributeTransformer;

final readonly class MyDto {
    public function __construct(
        #[Transform('camel_case')]
        public string $name,
        #[Transform(['hash', ['algo' => 'sha256']])]
        public string $token,
    ) {}
}
$transformer = new AttributeTransformer($engine, new ReflectionPropertyInspector(), new ReflectionChangeApplier());
$transformed = $transformer->transform($dto);
$transformed->object;                  // the transformed copy (the same instance when nothing changed)
$transformed->result;                  // the TransformationResult

// 3. Inline rule instance (no alias needed), alone or with parameters
use KaririCode\Transformer\Core\Rule\String\CamelCaseRule;
use KaririCode\Transformer\Core\Rule\String\MaskRule;
$engine->transform(['v' => 'hello'], ['v' => [new CamelCaseRule()]]);
$engine->transform(['card' => '4111111111111111'], ['card' => [[new MaskRule(), ['keep_start' => 0, 'keep_end' => 4]]]]);

// 4. Multi-rule ordered pipeline (rules run sequentially)
$engine->transform(['v' => 'Hello World'], ['v' => ['snake_case', 'reverse']]);

// 5. Dot notation (nested keys; the value is written back at the same path)
$engine->transform($nested, ['user.profile.name' => ['pascal_case']]);

// 6. TransformerConfiguration
use KaririCode\Transformer\Configuration\TransformerConfiguration;
$engine = new TransformerEngine(
    configuration: new TransformerConfiguration(trackTransformations: false)  // no log overhead
);

// 7. Combining two passes — results are immutable, so build a new one
use KaririCode\Transformer\Core\Result\TransformationResult;
$merged = new TransformationResult(
    original: [...$r1->original, ...$r2->original],
    transformed: [...$r1->transformed, ...$r2->transformed],
    transformations: [...$r1->transformations, ...$r2->transformations],
);
```

### Notes for v4

- `TransformerServiceProvider` has no `createEngine()` or
  `createAttributeTransformer()` since 3.0: it registers the registry, the engine and
  the `AttributeTransformer` in a kariricode/contract container. Without a
  container, build `new TransformerEngine()`, as these scripts do.
- `AttributeTransformer::transform()` returns a `TransformedObject`; read
  `->object`, because the object passed in is not modified. A property that
  a rule turns into another type must declare it (`string|int $age`).
- `TransformationResult` is immutable: `getTransformedData()` and
  `getTransformations()` are the `transformed` and `transformations`
  properties, and `merge()` is gone.
- A misconfigured rule (an unknown alias, a parameter of the wrong type, a
  negative count, an unknown hash algorithm) throws `InvalidRuleException`
  with a TRF code (3401–3406). A parameter name that a rule does not read is
  refused too, with TRF_3407: 3.0 ignored a misspelt `keep_start` and used the
  default.
- Upgrading from 2.x: see the library's
  [upgrade notes](https://github.com/KaririCode-PHP/transformer/blob/main/CHANGELOG.md#upgrading-from-2x-or-the-tarball).

---

## All 32 Rules — Parameter Reference

> Parameters shown are confirmed from the actual rule implementations. Every
> rule returns a value it does not handle, or cannot convert without loss,
> unchanged.

### Brazilian (4)

> The document rules convert only the shapes kariricode/validator accepts and
> leave anything else unchanged; they check the shape, not the check digits.

| Alias | Input | Output | Params |
|-------|-------|--------|--------|
| `cpf_to_digits` | `123.456.789-09` | `12345678909` | none; `000.000.000-00` or 11 digits |
| `cnpj_to_digits` | `11.222.333/0001-81` · `12.ABC.345/01DE-35` | `11222333000181` · `12ABC34501DE35` | none; letters kept (alphanumeric CNPJ, IN RFB nº 2.229/2024) |
| `cep_to_digits` | `60175-110` | `60175110` | none; `00000-000` or 8 digits — `60.175-110` stays unchanged |
| `phone_format` | `88999998888` · `+55 85 3030-4040` | `(88) 99999-8888` · `(85) 3030-4040` | none; 10 or 11 digits with spaces, dots, hyphens or parentheses, optionally after `+55` |

### Data (5)

| Alias | Params | Notes |
|-------|--------|-------|
| `csv_to_array` | `separator(',')`, `enclosure('"')`, `header(true)` | RFC 4180. `header=true` → first row used as keys; `header=false` → indexed rows. With a header, repeated names or a record of another width return the string unchanged |
| `json_decode` | `assoc(true)`, `flags(JSON_BIGINT_AS_STRING)`, `depth(512)` | Converts JSON string to PHP array; integers beyond PHP's range come back as strings |
| `json_encode` | `flags(JSON_UNESCAPED_UNICODE\|SLASHES\|PRESERVE_ZERO_FRACTION)`, `depth(512)` | Converts any value to JSON string; `JSON_PARTIAL_OUTPUT_ON_ERROR` is refused |
| `array_to_key_value` | `key('id')`, `value('name')` | **Input must be a list of objects**, e.g. `[['id'=>1,'name'=>'A'],…]`; unchanged when a record lacks a field |
| `implode` | `separator(',')` | Joins int, float, string or Stringable items into a string; unchanged otherwise |

### Date (4)

> **IMPORTANT:** Each date rule parses strictly with its input-format param
> and reads the text in `timezone` (default `'UTC'`). If the input does not
> match — another format, trailing characters, an impossible date such as
> `2026-02-30` — the rule returns the original value unchanged.

| Alias | Input format param | Output | Other params |
|-------|--------------------|--------|--------------|
| `age` | `from('Y-m-d')` | `int` (years) | `timezone`, `now(DateTimeInterface)`; a future date stays unchanged |
| `date_to_iso8601` | `from('d/m/Y')` | ISO 8601 string with the zone's offset | `timezone('UTC')` |
| `date_to_timestamp` | **`format('Y-m-d')` — not `from`** | Unix timestamp (int) | `timezone` |
| `relative_date` | `from('Y-m-d H:i:s')` | `"3 hours ago"`, `"3 days from now"`, `"just now"` | `timezone`, `now(DateTimeInterface)` for testing |

### Encoding (3)

| Alias | Params | Notes |
|-------|--------|-------|
| `base64_encode` | none | Standard base64 |
| `base64_decode` | none | Returns original if not canonical base64 |
| `hash` | **`algo('sha256')`** | ⚠️ param is `algo`, **NOT** `algorithm`; an algorithm `hash_algos()` lacks throws. For checksums, not passwords |

Hash output lengths: `md5` = 32 chars, `sha1` = 40 chars, `sha256` = 64 chars.

### Numeric (4)

> ⚠️ `currency_format` has **NO** `locale` or `currency` params. Use `prefix`, `suffix`, `dec_point`, `thousands`.

| Alias | Params | Example |
|-------|--------|---------|
| `currency_format` | `prefix('')`, `suffix('')`, `dec_point('.')`, `thousands(',')`, `decimals(2)` | BRL: `prefix='R$ '`, `dec_point=','`, `thousands='.'` → `R$ 1.990,50` |
| `percentage` | `decimals(2)`, `dec_point('.')`, `thousands(',')`, `suffix('%')` | `0.15` → `"15.00%"`; with `decimals=0` → `"15%"` |
| `ordinal` | none | `21` → `"21st"` |
| `number_to_words` | none | `42` → `"forty-two"`; `1234` → `"one thousand two hundred and thirty-four"` (every int but `PHP_INT_MIN`) |

### String (7)

The four case rules split words at anything that is not a letter or digit and
at case changes: `"KaririCode"` → `kariri` + `code`, `"HTTPServer"` → `http_server`.

| Alias | Params | Example |
|-------|--------|---------|
| `camel_case` | none | `"hello world"` → `"helloWorld"` |
| `snake_case` | none | `"Hello World"` → `"hello_world"` |
| `kebab_case` | none | `"Hello World"` → `"hello-world"` |
| `pascal_case` | none | `"hello world"` → `"HelloWorld"` |
| `mask` | `char('*')`, `keep_start(3)`, `keep_end(3)` | `keep_start=3, keep_end=2`: `"secret123"` → `"sec****23"` |
| `reverse` | none | `"KaririCode"` → `"edoCiriraK"` (accents and emoji stay whole) |
| `repeat` | `times(2)`, `separator('')` | `"KC-"` × 4 → `"KC-KC-KC-KC-"`; `"KC"`, 3, `'-'` → `"KC-KC-KC"` |

### Structure (5)

| Alias | Params | Notes |
|-------|--------|-------|
| `flatten` | `separator('.')` | Nested array → flat dotted keys |
| `unflatten` | `separator('.')` | Flat dotted keys → nested array |
| `pluck` | `field` (**required**) | Extracts one field (a dotted path) from each record of a list |
| `group_by` | `field` (**required**) | Partitions list by field value → `['A' => [...], 'B' => [...]]` |
| `rename_keys` | `map` (**required**, non-empty) | `['old' => 'new']` — renames the top-level keys of the field's array, order kept |

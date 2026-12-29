# KaririCode Validator — Examples

Real-world examples for [`kariricode/validator`](https://github.com/KaririCode-PHP/validator)
**5.1.0**: 57 rules, 52 of them registered by alias and 5 built in code.

## Requirements

- PHP **8.4+** with `ext-mbstring`
- Composer

## Installation

```bash
composer install
```

Run `composer test` to enable assertions for every script. The locked
Property Inspector reads the `#[Validate]` attributes.

## Running

```bash
php run-all.php                          # all six examples, assertions enabled
php examples/01-user-registration.php
php examples/02-ecommerce-product.php
php examples/03-brazilian-documents.php
php examples/04-crossfield-financial.php
php examples/05-logic-advanced.php
php examples/06-all-rules-coverage.php   # all 57 rules
```

The examples check their results with `assert()`. A php.ini with
`zend.assertions=-1` (the production default) compiles those checks out,
so `run-all.php` runs each example with `-d zend.assertions=1 -d
assert.exception=1`. Pass the same flags to run one example with its checks:

```bash
php -d zend.assertions=1 -d assert.exception=1 examples/05-logic-advanced.php
```

## Examples

| File | Scenario | Key topics |
|------|----------|------------|
| `01-user-registration.php` | Sign-up form | `#[Validate]`, `AttributeValidator`, every error of every field, `failedFields()`, `errorsFor()` |
| `02-ecommerce-product.php` | Product catalog | Numeric, date and collection rules; `range` (inclusive) vs `between` (exclusive); one engine for DTOs and arrays |
| `03-brazilian-documents.php` | Fintech onboarding | `cpf`, `cnpj` (numeric and alphanumeric), `cep`, `pis`; batch checks with the engine |
| `04-crossfield-financial.php` | Password change, bank transfer, card | `same_as`, `different_from`, `required_with`, `required_without`, `luhn`, `iban`, `bic` |
| `05-logic-advanced.php` | Multi-step checkout | `#[ValidationGroup]`, the engine API, `CallbackRule`, `CompositeRule`, `ConditionalRule`, `AtLeastOneOfRule`, `EachRule`, a custom alias |
| `06-all-rules-coverage.php` | **All 57 rules** | A valid and an invalid value per rule; fails unless every registered alias is exercised |

## The 57 rules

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

The 52 lower-case names are the aliases `InMemoryRuleRegistry::withDefaults()`
registers, which `new ValidatorEngine()` uses. The five `*Rule` classes wrap
closures or other rules, so they are built in code; register one under an
alias of your own to use it like a built-in rule.

## API quick reference

```php
use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;
use KaririCode\Validator\Attribute\Validate;
use KaririCode\Validator\Core\AttributeValidator;
use KaririCode\Validator\Core\ValidatorEngine;
use KaririCode\Validator\Core\Rule\Logic\CallbackRule;

// 1. Engine API (raw array): field => list of rule definitions
$engine = new ValidatorEngine();
$result = $engine->validate(
    ['email' => 'ana@example', 'age' => 17],
    ['email' => ['required', 'email'], 'age' => ['integer', ['range', ['min' => 18]]]],
);
$result->isValid();                           // false
$result->messages();                          // ['email' => ['The email must be a valid email address.'],
                                              //  'age' => ['The age must be at least 18.']]
$result->failedFields();                      // ['email', 'age']
$result->firstErrorFor('email')?->errorCode;  // 'string.email'
$result->errors;                              // list<ValidationError>: field, errorCode, message, parameters

// 2. Attribute API (DTO)
final class SignUp
{
    #[Validate('required', 'email')]
    public string $email = 'ana@example.com';
}
$validator = new AttributeValidator($engine, new ReflectionPropertyInspector());
$validator->validate(new SignUp())->isValid(); // true; validate($dto, group: 'payment') for a group

// 3. A rule built in code, registered under an alias of your own
$engine->registry->register('even', new CallbackRule(static fn (mixed $v): bool => is_int($v) && $v % 2 === 0));
$engine->validate(['n' => 4], ['n' => ['even']])->isValid(); // true
```

`AttributeValidator` reads `#[Validate]` through the kariricode/contract
`PropertyInspector` port. kariricode/validator only suggests an
implementation; this project requires kariricode/property-inspector and
passes its `ReflectionPropertyInspector`, which caches the reflection per
class and throws for an annotated property that is not initialized. Array
validation through the engine needs no inspector.

## What changed in 3.0

The examples were written against the pre-3.0 API and ported to 3.0.0:

| Topic | 3.0 |
|---|---|
| Setup | `ValidatorServiceProvider` implements the kariricode/contract `ServiceProvider` and registers the services in a container; `createEngine()` and `createAttributeValidator()` are gone. Build `new ValidatorEngine()` and `new AttributeValidator($engine, $inspector)` directly. |
| Attributes | `AttributeValidator` takes a kariricode/contract `PropertyInspector`; kariricode/property-inspector 4 provides `ReflectionPropertyInspector`. |
| Results | `ValidationResult` is immutable: `errors`, `messages()`, `failedFields()`, `errorsFor()`, `firstErrorFor()`, `errorCount()`; `getErrors()` is gone. Every `ValidationError` has an `errorCode`. |
| `nullable` | Always passes; a null value skips the field's other rules. |
| `range`, `between` | `range` includes its bounds, `between` excludes them. |
| `url` | http and https only, unless `schemes` lists others. |
| `cnpj` | Numeric and alphanumeric CNPJs (IN RFB nº 2.229/2024), upper case. |
| `ConditionalRule` | The condition reads other fields: `$context->fieldValue('role')`. |
| Composite rules | `EachRule` joins `CallbackRule`, `CompositeRule`, `ConditionalRule` and `AtLeastOneOfRule`; any of them can be registered under an alias. |
| Misconfiguration | A missing or mistyped parameter throws `InvalidRuleException` (VAL 3201–3206) instead of passing or failing silently. |

## What changed since

- 3.1 refuses a parameter name that a rule does not read, with VAL 3207. 3.0 ignored it.
- 5.0 gives each code its own exception class: `DuplicateRuleAliasException` (3201),
  `UnknownRuleAliasException` (3202), `InvalidRuleException` (3203 only),
  `MissingRuleParameterException` (3204), `InvalidRuleParameterException` (3205),
  `NamedAttributeArgumentsException` (3206) and `UnknownRuleParameterException` (3207).
  The codes are the same, and `ValidatorException` covers them all. The six examples
  catch none of these classes, so they needed no change.

See the library's [CHANGELOG](https://github.com/KaririCode-PHP/validator/blob/main/CHANGELOG.md)
for the full list.

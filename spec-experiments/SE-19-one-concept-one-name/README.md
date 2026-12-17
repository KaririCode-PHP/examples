# SE-19 · Does one type keep one name across the ecosystem?

Status: preregistered on 2026-12-17 · Specification: §15, §16 · Literature:
Deissenboeck and Pizka (2006), Allamanis et al. (2014), Feitelson et al. (2022)

## Question

Consistent naming maps each concept to one name (Deissenboeck and Pizka, 2006).
In typed PHP the type already names the concept of a parameter, so the simplest
consistent rule is to name a parameter after its type, qualified by its role
where two of the same type meet (`$source`, `$fallbackCache`). How often does
the ecosystem do that, and which types have several names?

## Hypothesis

- **H19.** At least 80% of the parameters whose declared type is one class or
  interface end in the head noun of that type: the last word of the type's
  short name, without an `Interface` suffix (`ServerRequestInterface $request`,
  `CacheItemPoolInterface $pool`, `ResponseFactoryInterface $responseFactory`).

Descriptive: for each type used by 10 or more parameters, the number of
distinct names and the share of the most common one.

## Decision rule

| Outcome | Condition | Consequence |
| --- | --- | --- |
| Practice | share ≥ 90% | propose §16.4 to state the practice: a parameter or property of a domain type ends in the type's head noun, qualified by its role when needed; Devkit lists the exceptions as hints |
| In between | 80% to 90% | the same text, with a glossary per component for the synonyms found |
| Below | under 80% | no rule; propose the glossary Deissenboeck and Pizka describe, per component, as the place where a concept's one name is recorded |

## Method

- Corpus and inventory: those of SE-17. Parameters of methods, functions and
  constructors, promoted ones included.
- Excluded types, whose parameters are named by their role rather than by what
  they are: `Closure`, `callable`, `iterable`, `object`, `mixed`, `array`,
  `self`, `static`, `Traversable`, `Iterator`, `IteratorAggregate`, `Generator`,
  `Countable`, `Stringable`, `ArrayAccess`, `JsonSerializable`, `Throwable`,
  `Exception`, `Error`, `DateTimeInterface`, `DateTimeImmutable`, `DateTime`,
  `DateInterval`, `DateTimeZone`, `SplObjectStorage`, `WeakMap`, `stdClass`.
  Union and intersection types are excluded; `?Type` counts as `Type`.
- A match compares the last word of the parameter name with the head noun,
  case-insensitively, and accepts the plural of either.

## Devkit path

Whatever the verdict, Devkit can print the synonyms per type as a hint; only a
"practice" verdict makes it a conformance rule.

## Results

7,170 parameters have one class or interface type outside the exclusions; 5,297
(73.9%) end in the head noun of their type. Per type, names are far more
consistent than that share suggests: of the 150 types used by 10 or more
parameters, 73 have a single name, and the median share of a type's most
common name is 98%.

| Type | Parameters | Repositories | Most common name | Others |
| --- | ---: | ---: | --- | --- |
| `BindableContainer` | 70 | 24 | `$container` 100% | – |
| `ClockInterface` | 54 | 14 | `$clock` 100% | – |
| `ServerRequestInterface` | 42 | 7 | `$request` 100% | – |
| `ClassMetadata` | 61 | 1 | `$meta` 69% | `$metadata` 11, `$parentMeta` 6 |
| `ReflectionClass` | 53 | 7 | `$ref` 47% | `$class` 11, `$concrete` 6, `$reflection` 3, `$reflector` 3 |
| `Node` (parser) | 501 | 1 | `$node` 49% | `$ast` 27, `$value` 26, `$left` 17, `$body` 14 |

Most of the remaining 26% are role names, which name what a value does rather
than what it is (`$left`, `$parent`, `$target`, `$input`), and a few synonyms
for one concept (`$meta` and `$metadata`; `$ref`, `$reflection` and
`$reflector`). The full tables are in `data/report.md`.

## Verdict

H19, **below the threshold**: 73.9% against 80%. By the decision rule:
**no rule** that a parameter takes its type's name, since role names are a
legitimate and common choice. Recommendation: the glossary Deissenboeck and
Pizka describe, one per component (`docs/glossary.md`), recording each
concept's one name and the role names that may qualify it, and a Devkit hint
that lists the synonyms per type (`$meta`/`$metadata`, `$ref`/`$reflection`),
which are the real defects; consistency per type is already high.

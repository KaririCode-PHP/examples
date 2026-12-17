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

Pending.

## Verdict

Pending.

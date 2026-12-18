# SE-17 · Does the ecosystem follow the naming rules the specification already has?

Status: preregistered on 2026-12-17 · Specification: §16, §18, §29.2 ·
Literature: Alsuhaibani et al. (2021), Newman et al. (2020)

## Question

§16 sets the shape of boolean methods, exceptions, events and interfaces, and
§18 forbids vague class names and accessors over stored state. Only the
interface suffix is checked by a tool. Does the code follow the rest, and where
it does not, is the rule incomplete or merely unchecked?

## Hypotheses

- **H17a, boolean methods.** At least 85% of methods declared to return `bool`
  start with a prefix of §16.1 (`is`, `has`, `can`, `should`, `was`, `needs`).
- **H17b, boolean properties.** At least 85% of properties typed `bool` start
  with the same prefixes.
- **H17c, exceptions.** At least 95% of exception classes end in `Exception`.
- **H17d, events.** At least 80% of event classes end in a past participle,
  as §16.3 asks (`OrderConfirmed`).
- **H17e, forbidden names.** No class name contains `Manager`, `Helper` or
  `Util`, and no method is a zero-argument `getX()` that only returns
  `$this->x` or a `setX()` that only assigns it.
- **Descriptive, E-043.** Interfaces with and without the `Interface` suffix,
  inside and outside `KaririCode\Contract`.

## Decision rule

| Outcome | Condition | Consequence |
| --- | --- | --- |
| Rule describes practice | the share meets its threshold | keep the rule; add a Devkit check if none exists |
| Rule incomplete | below the threshold, and the other names share a pattern the rule does not list (for H17a: verbs in the third person, such as `contains` or `supports`) | amend the rule with that pattern |
| Rule unchecked | below the threshold, with no common pattern among the other names | keep the rule and add the check |

## Method

- Corpus: the `src/` of the 58 repositories of SE-15, at the commits recorded in
  `data/`.
- An inventory of declarations is extracted with nikic/php-parser 5.10 and its
  name resolver (`harness/inventory.php`); names are split into words at case,
  underscore and digit boundaries, keeping acronyms whole.
- Boolean: a declared type of `bool`, `true` or `false`. Excluded: magic
  methods and the method names PHP's own interfaces impose (`valid`,
  `offsetExists`).
- Exception classes: classes whose name ends in `Exception` or `Error`, that
  extend a class whose name does, or that live in an `Exception` namespace
  segment; interfaces, traits and enums excluded.
- Event classes: concrete classes in an `Event` or `Events` namespace segment,
  except those whose last word is `Dispatcher`, `Listener`, `Subscriber`,
  `Provider`, `Bus`, `Store`, `Handler`, `Factory`, `Collection`, `Registry`,
  `Interface`, `Exception` or `Trait`. A trailing `Event` is dropped before the
  check, and counted. The last word, or the one before a trailing particle
  (`In`, `Out`, `Up`, `Down`, `Off`, `On`, `Over`, `Back`), is a past participle
  when lemminflect 0.2.3 lists it as the `VBN` form of a verb.

## Devkit path

Each rule that describes practice becomes a conformance check in Devkit's
naming rules, next to the existing interface-suffix check: boolean prefixes,
the exception suffix, past-tense events.

## Results

Run on 2026-12-17 over 3,351 types, 16,526 methods and 6,343 properties; the
full lists are in `data/report.md`.

| Rule | Conforming | Threshold |
| --- | ---: | ---: |
| H17a boolean methods start with a §16.1 prefix | 44.9% (804/1,790) | 85% |
| H17b boolean properties start with a §16.1 prefix | 17.2% (77/448) | 85% |
| H17c exception classes end in `Exception` | 96.8% (333/344) | 95% |
| H17d event classes end in a past participle | 90.5% (67/74) | 80% |
| H17e `Manager`, `Helper` or `Util` classes | 2 | 0 |
| H17e accessors over stored state | 38 | 0 |

What starts the boolean names that do not use a §16.1 prefix (exploratory,
classified with lemminflect after the data):

| Kind of first word | Methods | Properties |
| --- | ---: | ---: |
| §16.1 prefix | 44.9% | 17.2% |
| verb, third person (`supports`, `requires`, `exists`, `accepts`, `matches`, `contains`, `equals`, `allows`) | 20.1% | 3.1% |
| past participle (`supported`, `declared`, `required`, `closed`, `deprecated`) | 4.4% | 21.7% |
| adjective (`equivalent`, `same`, `eligible`, `nullable`, `unique`) | 7.5% | 16.1% |
| verb, base form (`validate`, `remove`, `write`, `delete`, `flush`, `track`, `include`) | 18.4% | 21.9% |
| other | 4.7% | 20.1% |

- **Exceptions.** The eleven classes outside the rule are mostly not
  exceptions at all: value objects named `…Error` (`ValidationError`,
  `ProcessingError`, `GraphQLError`) and classes of the exception component's
  own namespace (`CodeBlock`, `ErrorCodeTable`).
- **Events.** The seven outside the rule: two events named as errors
  (`ConfigLoadError`, `ConnectionError`), one adjective (`TranslationMissing`),
  and infrastructure in an `Event` folder (`EventSink`, `EventSerializer`,
  `DomainEventPublisher`, `SseEvent`).
- **Forbidden names.** `Contract\Logging\LoggingManager` and
  `Container\Helpers\ReflectionUtilsTrait`. Of the 38 accessors, 24 carry the
  names PSR-7 and PSR-6 impose (`kariricode/http`, `kariricode/cache`); 14 are
  the ecosystem's own (container 7, class-discovery 3, contract,
  observability, orm and processor-pipeline 1 each).
- **E-043.** Of the 92 interfaces in `KaririCode\Contract`, two keep the suffix,
  `Exception\ExceptionInterface` (the sanctioned carve-out) and
  `Logging\LoggerExtendedInterface`; none of the 351 component-local
  interfaces does.

## Verdict

- H17a, **rule incomplete**: 44.9% against 85%. A fifth of boolean methods
  ask their question with a verb in the third person, a pattern §16.1 does not
  list; another 18.4% are commands returning a success flag (`remove(): bool`,
  `validate(): bool`), which §16.2's command–query separation already
  discourages, many of them with names PSR-16 imposes.
- H17b, **rule incomplete**: 17.2% against 85%. Boolean properties are named by
  adjectives and past participles (`$nullable`, `$required`, `$deprecated`),
  which read as predicates without a prefix; 21.9% are verbs in the base form
  (`$track`, `$include`, `$log`), which read as commands.
- H17c and H17d, **the rules describe practice**.
- H17e, **rules unchecked**: 2 forbidden class names and 14 accessors outside
  PSR names exist although §29.2 lists both.

Recommendation: **amend §16.1** with two rows, a verb in the third person for
methods (`contains()`, `supports()`) and an adjective or past participle for
properties and parameters (`$nullable`, `$required`), and say that a bare verb
is not a predicate. **Close E-043**: the ecosystem has chosen no suffix; one
interface remains to rename or sanction. Devkit gains the checks of H17c and
H17d, and the existing checks of H17e must actually run, with PSR names exempt.

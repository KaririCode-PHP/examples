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

Pending.

## Verdict

Pending.

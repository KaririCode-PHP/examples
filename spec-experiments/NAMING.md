# Naming in the KaririCode Specification

How the specification (V4.7.0) tells a developer to name things, what the
literature on identifier names adds, and the experiments (SE-17 to SE-21) that
check the rules against the code of the ecosystem. Results and proposals are at
the end; the sources are in [LITERATURE.md](LITERATURE.md), theme G.

## What the specification says

| Where | Rule | Checked by |
| --- | --- | --- |
| PSR-1, PER-CS 3.1 (§01) | `StudlyCaps` types, `camelCase` methods, `UPPER_CASE` constants | PHP-CS-Fixer |
| §14 | name an extracted method after the *why*, not the *what*: `calculateLateFee()`, not `processStep2()` | review |
| §15 | across a public API only connascence of Name and Type: a name is a contract | review |
| §16.1 | boolean methods start with `is`, `has`, `can`, `should`, `was` or `needs`, each with a meaning | review |
| §16.2 | a method is a command (returns `void` or a Result) or a query (returns a value, no side effect), never both; patterns `verbNoun()`, `processVerb()`, `parseType()`, `toFormat()`, `withProperty()` | review |
| §16.3 | classes by category: service, `EntityRepository`, value object, event in the past tense, command in the imperative, `ProblemException`, interfaces without a suffix (carve-out for root contracts, E-043 open) | conformance (interface suffix only) |
| §18, §29.2 | no zero-argument `getX()` or `setX()` over stored state; no `Manager`, `Helper` or `Util`; no `…Interface` on capability interfaces | conformance tests |
| §30 | named arguments at three or more parameters or for an ambiguous boolean | review |
| §31 | accepted abbreviations: `ct`, `conn`, `tx`, `cmd`, `ctx`, `db`, `i`/`j`, `_`, `sw` | none |

The rules cover the shape of a name for methods and classes. Five things are
left open:

1. **How to choose a name.** Nothing describes the step every developer finds
   hard: picking the concepts a name carries and the words for them.
2. **Vocabulary.** Nothing asks one concept to keep one name across a
   component, so a `ServerRequestInterface` can arrive as `$request`,
   `$serverRequest` or `$req`.
3. **Names that contradict their code.** §18 forbids one mismatch (accessors).
   Others, such as an `is…()` method that does not return a boolean, are not
   named.
4. **Properties, parameters, constants, enum cases and tests.** No rule beyond
   casing, and no rule at all for the names of tests (§19).
5. **Abbreviations.** §31 lists nine accepted forms but does not say whether
   the others must be expanded.

§16 also disagrees with itself in two places: a service is described as
"VerbNoun + scope" while its example, `ProviderResolver`, is a scope plus an
agent noun; and `processVerb()` is offered as a pattern while §14 gives
`processStep2()` as the example of a name that says what instead of why.

## What the literature adds

- A name is chosen in three steps: the concepts it includes, a word for each,
  and their order. Two developers pick the same name for the same thing rarely
  (Feitelson et al., 2022), which is why a convention has to name the steps, not
  only the result.
- Consistency is a property of the whole vocabulary: one concept, one name, and
  one name, one concept (Deissenboeck and Pizka, 2006). A glossary per component
  is their tool for it.
- Full words help comprehension; abbreviations help less, and single letters
  least (Lawrie et al., 2006; Hofmeister et al., 2019; Schankin et al., 2018).
- Names that say something their code does not do, linguistic antipatterns,
  are judged poor practice by most developers and raise cognitive load
  (Arnaoudova et al., 2016; Fakhoury et al., 2018); many can be found by a tool
  (Høst and Østvold, 2009).
- Developers agree widely on method-naming standards (Alsuhaibani et al., 2021),
  names follow a small set of grammar patterns (Newman et al., 2020), and test
  names should state the scenario and the expected outcome (Wu and Clause,
  2020).

## Experiments

| Id | Question | Bears on |
| --- | --- | --- |
| [SE-17](SE-17-naming-conformance/README.md) | Does the ecosystem follow the naming rules the specification already has? | §16, §18 |
| [SE-18](SE-18-linguistic-antipatterns/README.md) | Which names contradict their declared types, and can a tool find them without false alarms? | §16, §18, §29.2 |
| [SE-19](SE-19-one-concept-one-name/README.md) | Does one type keep one name across the ecosystem? | §15, §16 |
| [SE-20](SE-20-abbreviations/README.md) | Which abbreviations does the ecosystem use, and does §31 describe them? | §31 |
| [SE-21](SE-21-test-names/README.md) | How are tests named, and do their names state a behaviour? | §19 |

All five are corpus studies over the `src/` (and, for SE-21, `tests/`) of the
same 58 repositories as SE-15 and SE-16. Their hypotheses and thresholds were
committed before the scans ran.

## Results and proposals

Pending.

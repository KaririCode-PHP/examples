# SE-20 · Which abbreviations does the ecosystem use, and does §31 describe them?

Status: preregistered on 2026-12-17 · Specification: §31 · Literature: Lawrie
et al. (2006), Hofmeister et al. (2019), Schankin et al. (2018), Feitelson et
al. (2022)

## Question

§31 lists nine accepted abbreviations ("do not expand") and says nothing of the
others. The literature finds full words easier to understand, with many
abbreviations close behind and single letters worst. How much do the
ecosystem's declared names abbreviate, with which forms, and does the list of
§31 match them?

## The abbreviation list

A word counts as an abbreviation when it is one of these shortened forms, fixed
before the scan: the nine of §31 (`ct`, `conn`, `tx`, `cmd`, `ctx`, `db`, `i`,
`j`, `sw`) and

`abs acc addr alloc alt app arg args arr attr attrs auth avg buf calc cb cert
cfg chk cmp cnt col cols cond conf config coord cur curr dec decl def del desc
dest dev diff dir dirs dist doc docs dst dt dup elem env eq err errs eval evt ex
exc exec expr ext fmt fn func gen hdr hdrs hex id ids idx img impl inc info init
iter kw lang len lib libs loc max mem meta mgr mid min misc mod msg msgs mut ns
num obj objs op ops opt opts param params perm perms pkg pos prev proc prod prop
props ptr qty rand ref refs reg regex rel rem repo req res resp ret rnd sec seq
sig src srv stat stats std str sub svc sym sync sys temp tmp tok ts txt typ usr
util utils val vals var vars ver vec`

## Hypotheses

- **H20a.** Abbreviations are at most 5% of the words of declared names
  (classes, interfaces, traits, enums, methods, functions, properties,
  parameters, constants and enum cases).
- **H20b.** The nine forms of §31 account for at least 50% of the abbreviations
  used.
- **H20c.** Single-letter names are at most 1% of parameters and properties.

## Decision rule

| Outcome | Condition | Consequence |
| --- | --- | --- |
| List describes practice | H20b holds | keep §31's list; state that other forms are expanded |
| List does not | H20b fails | replace the list with the forms the ecosystem uses widely (in 3 or more repositories), and state that the others are expanded; Devkit warns on the rest |
| Heavy abbreviation | H20a fails | the same, with the warning as a conformance rule |
| Single letters | H20c fails | §16 forbids single-letter parameters and properties outside loop counters |

## Method

- Corpus and inventory: those of SE-17. Words are split as in SE-17 and
  compared in lower case.
- Descriptive: the words not in pyspellchecker 0.8.3's English dictionary and
  not abbreviations, the 50 most frequent, so a reader can see what the
  dictionary misses (acronyms, product names, technical words).

## Devkit path

The list in §31 moves into the specification's manifest; a Devkit naming check
reads it and reports a word that is a known abbreviation outside it.

## Results

| Measure | Value | Threshold |
| --- | ---: | ---: |
| H20a abbreviations among the words of declared names | 2.86% (2,160/75,406) | ≤ 5% |
| H20b share of abbreviations that §31 lists | 3.6% (77/2,160) | ≥ 50% |
| H20c single-letter parameters and properties | 0.56% (167/30,065) | ≤ 1% |

The forms used most: `id` (670 times, 43 repositories), `max` (374, 38),
`config` (132, 21), `params` (91, 7), `meta` (79, 7), `info` (57, 15), `ref`
(52, 5), `min` (47, 20). Twenty-eight forms appear in three or more
repositories and cover 85% of abbreviation use. Of the nine forms of §31,
`ct`, `tx` and `sw` appear nowhere, in declared names or local variables, and
`cmd` and `ctx` twice each.

Exploratory, added after the data, for local variables: 5.6% of their words
are abbreviations, of which §31 lists 15.4%, and 3.1% of them are a single
letter, led by `$e` (138, the caught exception), `$i` (116), `$m` (45) and
`$a`/`$b` (the two sides of a comparison).

## Verdict

- H20a, **supported**: the ecosystem abbreviates little (2.9% of words).
- H20b, **refuted**: §31's list covers 3.6% of the abbreviations in use.
- H20c, **supported**: 0.56%.

Recommendation: **amend §31**. Replace the list with the forms the ecosystem
uses widely (`id`, `ids`, `max`, `min`, `config`, `param`, `params`, `args`,
`meta`, `info`, `ref`, `ns`, `col`, `db`, `doc`, `regex`, `expr`, `env`,
`var`, `dir`, `auth`, `exec`, `sub`, `hex`, `prev`, `desc`, `eq`), keep `i`/`j`
for loop counters and `_` for an ignored value, add `e` for a caught exception
and `a`/`b` for the two sides of a comparison, drop `ct`, `tx` and `sw`, and
state that other forms are written out. The author may shorten the list; the
data only say which forms are in use. Devkit warns on a known abbreviation
outside it.

# Literature review: readability, performance and how to measure both

This review looks for evidence that bears on one question of the KaririCode
Specification: when the rules that make code readable (§13, §14, §15, §18, §25,
§30) and the rules that make it fast (§13.3, §13.4) pull in different
directions, what should decide, and how is the decision measured? Each source
below is read for what it supports and what it does not, and each theme ends in
the opportunities it opens for the specification and the experiments that test
them.

Sources were searched in the venues of the field (ICSE, ESEM, OOPSLA, PLDI,
ASPLOS, ISMM, ICPE, TSE, EMSE, JSEP) and in the PHP RFCs that define the engine
features the specification names. Practitioner sources are marked as such and
used only for a claim that an experiment then measures.

## A. When may performance override readability?

- **Knuth (1974)** put the line where most readers forget it: small
  efficiencies should be ignored about 97% of the time, and the critical 3%
  should not be passed up. The argument is for locating the critical code by
  measurement, not for a general licence.
- **Ousterhout (2018), chapter 20**, argues that clean design and high
  performance are compatible: measure before modifying, design around the
  critical path, and expect simple code to be fast enough most of the time. His
  RAMCloud Buffer rewrite became twice as fast while its code shrank by a fifth.
- **Muratori (2023)**, a practitioner essay, measured the textbook "clean code"
  shapes example in C++: about 35 cycles per shape through virtual dispatch
  against about 24 with a switch. The essay is about compiled C++; whether the
  gap survives in an interpreter is an open question.
- **Selakovic and Pradel (ICSE 2016)** studied 98 fixed performance issues in
  JavaScript projects: inefficient use of APIs was the most common cause, and
  most fixes changed a few lines without making the code noticeably more
  complex.
- **Jin et al. (PLDI 2012)** studied 109 real performance bugs from Apache,
  Chrome, GCC, Mozilla and MySQL and turned 25 of their patches into
  efficiency rules that found further bugs.

**Opportunities.** (1) The specification already relaxes nothing globally; what
it lacks is the lane Knuth describes: a declared, measured critical path where a
readability rule may yield, with the measurement as the price of entry
(SE-03 to SE-06). (2) Before granting such a lane, check whether the clean form
is actually slower in PHP: the C++ result may not transfer (SE-07, SE-08).
(3) Many performance fixes cost no readability (Selakovic and Pradel), which is
the case for the three KC-PERF remedies; more rules of that kind are worth
finding (SE-14, SE-15).

## B. How to measure performance so that a decision can rest on it

- **Mytkowicz et al. (ASPLOS 2009)** showed that innocuous setup changes, the
  size of the UNIX environment and the link order, shift execution time enough
  to reverse a conclusion, and that the bias is unpredictable.
- **Georges, Buytaert and Eeckhout (OOPSLA 2007)** showed that common ways of
  reporting managed-runtime performance (best run, a single mean) can mislead,
  and argued for confidence intervals over repeated runs.
- **Kalibera and Jones (ISMM 2013)** gave a method to place repetitions at the
  level where the variance is, and to report a change as an effect size with a
  confidence interval.
- **Barrett et al. (OOPSLA 2017)** found that only 30.0 to 43.5% of the
  benchmark and VM pairs they ran consistently reached a steady state of peak
  performance; "warm up, then measure" is an assumption to check.
- **Laaber, Scheuner and Leitner (EMSE 2019)** measured microbenchmarks on
  three public clouds: variability differs widely between benchmarks and
  instance types, and detecting a small slowdown needs care.
- **Bulej et al. (ICPE 2020)**, *duet benchmarking*, ran the two versions in
  parallel on the same machine and compared them together, improving accuracy
  by about five times on average for the JVM suites they tested.
- **Daly et al. (ICPE 2020)** reported that at MongoDB neither manual inspection
  nor fixed thresholds found regressions in time; change-point detection over
  the series did.
- **SQLite** measures CPU with Cachegrind because the counts repeat to seven or
  more significant digits, which lets the developers measure changes of 0.1%
  or less that wall-clock timing cannot resolve.

**Opportunities.** (1) §13.4 claims that counts are deterministic for one PHP
build and that a run needs no repeats; that claim is testable, including
against the environment-size effect Mytkowicz found and against Valgrind's
handling of JIT-emitted code (SE-01). (2) §29.1 requires the instruction gate
only from a component that states a performance number, so a constant-factor
regression in any other component passes every gate; whether a time-based
check could replace it in CI is a question of detection power (SE-02).
(3) Instruction history per lane is the series change-point detection needs, a
later Devkit step.

## C. How to measure readability

- **Buse and Weimer (TSE 2010)** learned a readability metric from 120
  annotators and found it correlated with code changes and defect reports;
  blank lines mattered more to local readability judgments than comments.
- **Scalabrino et al. (JSEP 2018)** showed that textual features of identifiers
  and comments complement structural ones in predicting readability.
- **Muñoz Barón, Wyrich and Wagner (ESEM 2020)** meta-analysed ten studies
  (427 snippets): cognitive complexity correlated with comprehension time and
  with subjective difficulty, less clearly with correctness.
- **Peitek et al. (ICSE 2021)**, an fMRI study, found that textual size drives
  programmers' attention and that vocabulary size loads working memory.
- **Landman et al. (JSEP 2016)** found only a moderate correlation between
  cyclomatic complexity and lines of code over 17.6 million Java methods and
  6.3 million C functions, so the two are not redundant at method level.
- **Gil and Lalouche (EMSE 2017)** argued that the validity of many metrics is
  explained by their correlation with size.
- **Palomba et al. (EMSE 2018)**, over 395 releases of 30 projects, found that
  smells of long or complex code are widespread and that smelly classes change
  and fail more often.

**Opportunities.** (1) §25 calls beauty "measurable", and §13 measures it with
two budgets; whether the cyclomatic and the cognitive budgets flag the same
methods in this ecosystem decides whether both are needed (SE-16). (2) Size is
the confound to control for in any such analysis (Gil and Lalouche).
(3) Readability evidence is about people; these experiments measure costs and
code, and leave comprehension studies to the human and agent protocol of
ADR-012.

## D. Arguments and parameters

- **Rice et al. (OOPSLA 2017)** detected argument selection defects at Google
  from the names of arguments and parameters, and found that the probability of
  such a defect rises markedly for methods with more than five parameters.
- **Pradel and Gross (ISSTA 2011)** detected swapped arguments of the same type
  as anomalies of their order.
- **The named-arguments RFC (PHP 8.0)** gives three benefits: arguments that
  document themselves, order independence and skipping defaults.
- **Parser ADR-022** measured that PHP's tracing JIT compiles no argument passed
  by name and that the parser's hottest calls paid for it.

**Opportunities.** §30 asks for named arguments from three parameters, and §15
already says that a stronger connascence is acceptable when the elements are
close. The defect risk concentrates in long lists and same-typed neighbours, and
the JIT cost in hot internal calls; the rule could follow both (SE-03).

## E. Algorithmic performance bugs

- **Olivo, Dillig and Lin (PLDI 2015)** formalised *redundant traversal* bugs, a
  traversal repeated inside a loop over the same collection, and their tool
  found 92 of them in 1.6 million lines of Java with 5 false positives.

**Opportunity.** KC-PERF-001 to 003 are redundant traversals of exactly this
kind. Other PHP forms of the same shape (a prepend, a shrinking string, a
loop-invariant `array_keys()`) can be proved or rejected with the same protocol
(SE-14) and counted in the ecosystem (SE-15).

## F. PHP engine facts the experiments depend on

- **JIT RFC (PHP 8.0)** and **IR JIT RFC (PHP 8.4)**: the tracing and function
  JITs; the IR-based JIT keeps the same features.
- **Property hooks RFC (PHP 8.4)** and its **improvements RFC**: the overhead of
  a hook was reduced to close to that of a method call. A practitioner
  benchmark (Tideways) measured hooks and getters about 9% apart.
- **array_find RFC (PHP 8.4)**: `array_find`, `array_find_key`, `array_any` and
  `array_all`, the functions §30 prefers to manual loops.
- **Clone with v2 RFC (PHP 8.5)**: `clone($object, [...])` can change readonly
  properties while cloning, a new way to write a wither.
- **`zend.exception_ignore_args`** (PHP 7.4+) leaves arguments out of exception
  traces; a PHP 8.5 RFC proposed turning it on by default.

## G. Names

- **How names are chosen.** Feitelson et al. (2022) asked 334 developers to name
  the same things in given scenarios: the median probability that two of them
  chose the same name was 6.9%, yet a chosen name was usually understood. Names
  form in three steps (the concepts to include, a word for each, their order),
  and names produced with that model in mind were judged better two to one.
  Alpern et al. (2024) reproduced the low agreement.
- **Consistency.** Deissenboeck and Pizka (2006) define consistent naming as a
  one-to-one map between concepts and names, so that synonyms (two names, one
  concept) and homonyms (one name, two concepts) are the defects, and keep an
  identifier dictionary per system to enforce it. Allamanis et al. (2014)
  learn a project's conventions from its own code: 94% accuracy on their top
  name suggestions, and 14 of 18 patches accepted.
- **Words, abbreviations, letters.** Over 100 programmers understood full words
  best, often with no significant difference from abbreviations (Lawrie et al.,
  2006). Words led to 19% faster defect detection than abbreviations or single
  letters (Hofmeister et al., 2019). Descriptive compound names made 88 Java
  developers find a semantic defect about 14% faster, the more experienced
  ones especially (Schankin et al., 2018). Parameter names weigh more than
  local variable names, and a misleading name can be worse than none (Avidan and
  Feitelson, 2017).
- **Names that contradict their code.** Arnaoudova et al. (2016) catalogue 17
  linguistic antipatterns; 69% of external and 51% of internal developers judged
  them poor practice. Their presence raises developers' cognitive load,
  measured by fNIRS (Fakhoury et al., 2018). Høst and Østvold (2009) found
  "naming bugs", names that do not match their implementation, mechanically.
  Flawed identifiers go with more static-analysis warnings in 8 Java libraries
  (Butler et al., 2010).
- **Shared standards.** More than 1,100 professional developers agreed with a
  set of method-naming standards, regardless of experience or language
  (Alsuhaibani et al., 2021). Identifiers follow a small set of grammar patterns
  by kind (Newman et al., 2020). A test name is descriptive when it states the
  scenario and the expected outcome; a pattern-based detector separates
  descriptive from non-descriptive names with a 95% true-positive rate (Wu and
  Clause, 2020).
- **Practitioners.** Ousterhout (2018, ch. 14) asks a name to create an image,
  be precise and be consistent; Evans (2003) asks the code to speak the
  ubiquitous language of its domain; Meyer's command–query separation is
  already §16.2.

## H. Compound conditions

- **Negations and operators.** With 222 professional programmers, some but not
  all negations made predicates harder (Ajami et al., 2019). With 205
  professional developers, expressions with more negations took longer and
  double negations were especially troublesome (Baron et al., 2024). With 362
  participants, expressions with `||` were harder than with `&&`, but only when
  the task was to generalise what the code does rather than trace one input
  (Baron and Feitelson, 2026).
- **Confusing patterns.** Atoms of confusion, among them logic used as control
  flow, raised misreading among 73 programmers in C (Gopstein et al., 2017);
  in Java, 132 students found the confusing version harder or less readable for
  10 of 14 atoms (Langhout and Aniche, 2021).
- **Naming intermediate results.** With 113 subjects, meaningful intermediate
  variables helped in the hardest function only, and meaningless ones could
  hurt (Cates et al., 2021).
- **The metric.** Cognitive complexity counts a sequence of like logical
  operators once (Campbell, 2018).
- **Practitioners.** Fowler (2018): *Extract Variable*, *Decompose
  Conditional*, *Consolidate Conditional Expression*, *Replace Nested
  Conditional with Guard Clauses*. Evans and Fowler: the Specification pattern.

## Opportunities and the experiments that test them

| # | Opportunity | Section | Experiment |
| --- | --- | --- | --- |
| O1 | Counts are deterministic and immune to layout and JIT translation | §13.4 | SE-01 |
| O2 | The instruction gate should cover every request-path component | §13.4, §29.1 | SE-02 |
| O3 | Named arguments follow connascence locality inside a class | §30, §15 | SE-03 |
| O4 | A measured hot-path lane for complexity budgets | §13.2, §14 | SE-04 |
| O5 | A list of JIT-hostile constructs for declared hot lanes | §13.4 | SE-05 |
| O6 | Callbacks in place of loops have a measurable price | §30 | SE-06 |
| O7 | Polymorphism does not cost what it costs in C++ | §14, §18 | SE-07 |
| O8 | Properties over accessors is also the fast choice | §18, §30 | SE-08 |
| O9 | The price of "Type-Safety > Performance Raw" | §1 | SE-09 |
| O10 | "Small, workload-dependent" immutability, measured | §1.1 | SE-10 |
| O11 | Result objects for expected failures are also cheaper | §8 | SE-11 |
| O12 | Value objects cost little on the way through | §6, §18 | SE-12 |
| O13 | ARFA state cost is linear in the serialized size | ARFA §11.2 | SE-13 |
| O14 | More quadratic forms for `perf:audit` | §13.3 | SE-14 |
| O15 | Which forms the ecosystem actually contains | §13.3 | SE-15 |
| O16 | Whether both complexity budgets are needed | §13 | SE-16 |
| O17 | Check the naming rules §16 already has | §16, §18 | SE-17 |
| O18 | Linguistic antipatterns a tool can find from declarations | §18, §29.2 | SE-18 |
| O19 | One concept, one name across the ecosystem | §15, §16 | SE-19 |
| O20 | An allow-list of abbreviations grounded in use | §31 | SE-20 |
| O21 | A naming rule for tests | §19 | SE-21 |
| O22 | A rule for the shape of one condition | §13, §14, §25 | SE-22 |
| O23 | The cost of each way to name a condition | §13.4, §14 | SE-23 |

## References

- Barrett, E., Bolz-Tereick, C. F., Killick, R., Mount, S., Tratt, L. (2017).
  Virtual machine warmup blows hot and cold. *PACMPL* 1(OOPSLA), 52.
  https://doi.org/10.1145/3133876
- Bulej, L., Horký, V., Tůma, P., Farquet, F., Prokopec, A. (2020). Duet
  benchmarking: improving measurement accuracy in the cloud. *ICPE '20*,
  100–107. https://doi.org/10.1145/3358960.3379132
- Buse, R. P. L., Weimer, W. (2010). Learning a metric for code readability.
  *IEEE TSE* 36(4), 546–558. https://doi.org/10.1109/TSE.2009.70
- Daly, D., Brown, W., Ingo, H., O'Leary, J., Bradford, D. (2020). The use of
  change point detection to identify software performance regressions in a
  continuous integration system. *ICPE '20*, 67–75.
  https://doi.org/10.1145/3358960.3375791
- Georges, A., Buytaert, D., Eeckhout, L. (2007). Statistically rigorous Java
  performance evaluation. *OOPSLA '07*, 57–76.
  https://doi.org/10.1145/1297027.1297033
- Gil, Y., Lalouche, G. (2017). On the correlation between size and metric
  validity. *Empirical Software Engineering* 22, 2585–2611.
  https://doi.org/10.1007/s10664-017-9513-5
- Jin, G., Song, L., Shi, X., Scherpelz, J., Lu, S. (2012). Understanding and
  detecting real-world performance bugs. *PLDI '12*, 77–88.
  https://doi.org/10.1145/2254064.2254075
- Kalibera, T., Jones, R. (2013). Rigorous benchmarking in reasonable time.
  *ISMM '13*, 63–74. https://doi.org/10.1145/2464157.2464160
- Knuth, D. E. (1974). Structured programming with go to statements. *ACM
  Computing Surveys* 6(4), 261–301. https://doi.org/10.1145/356635.356640
- Laaber, C., Scheuner, J., Leitner, P. (2019). Software microbenchmarking in
  the cloud. How bad is it really? *Empirical Software Engineering* 24(4),
  2469–2508. https://doi.org/10.1007/s10664-019-09681-1
- Landman, D., Serebrenik, A., Bouwers, E., Vinju, J. J. (2016). Empirical
  analysis of the relationship between CC and SLOC in a large corpus of Java
  methods and C functions. *JSEP* 28(7), 589–618.
  https://doi.org/10.1002/smr.1760
- Muñoz Barón, M., Wyrich, M., Wagner, S. (2020). An empirical validation of
  cognitive complexity as a measure of source code understandability. *ESEM
  '20*. https://doi.org/10.1145/3382494.3410636
- Muratori, C. (2023). "Clean" code, horrible performance. Computer, Enhance!
  (practitioner essay). https://www.computerenhance.com/p/clean-code-horrible-performance
- Mytkowicz, T., Diwan, A., Hauswirth, M., Sweeney, P. F. (2009). Producing
  wrong data without doing anything obviously wrong! *ASPLOS '09*.
  https://doi.org/10.1145/1508244.1508275
- Olivo, O., Dillig, I., Lin, C. (2015). Static detection of asymptotic
  performance bugs in collection traversals. *PLDI '15*, 369–378.
  https://doi.org/10.1145/2737924.2737966
- Ousterhout, J. (2018). *A Philosophy of Software Design*, chapter 20,
  "Designing for Performance". Yaknyam Press.
- Palomba, F., Bavota, G., Di Penta, M., Fasano, F., Oliveto, R., De Lucia, A.
  (2018). On the diffuseness and the impact on maintainability of code smells: a
  large scale empirical investigation. *Empirical Software Engineering* 23(3),
  1188–1221. https://doi.org/10.1007/s10664-017-9535-z
- Peitek, N., Apel, S., Parnin, C., Brechmann, A., Siegmund, J. (2021). Program
  comprehension and code complexity metrics: an fMRI study. *ICSE '21*,
  524–536. https://doi.org/10.1109/ICSE43902.2021.00056
- Pradel, M., Gross, T. R. (2011). Detecting anomalies in the order of
  equally-typed method arguments. *ISSTA '11*.
- Rice, A., Aftandilian, E., Jaspan, C., Johnston, E., Pradel, M.,
  Arroyo-Paredes, Y. (2017). Detecting argument selection defects. *PACMPL*
  1(OOPSLA), 104. https://doi.org/10.1145/3133928
- Scalabrino, S., Linares-Vásquez, M., Oliveto, R., Poshyvanyk, D. (2018). A
  comprehensive model for code readability. *JSEP* 30(6), e1958.
  https://doi.org/10.1002/smr.1958
- Selakovic, M., Pradel, M. (2016). Performance issues and optimizations in
  JavaScript: an empirical study. *ICSE '16*, 61–72.
  https://doi.org/10.1145/2884781.2884829
- SQLite. Measuring and reducing CPU usage in SQLite.
  https://sqlite.org/cpu.html
- PHP RFCs: JIT (https://wiki.php.net/rfc/jit); JIT based on IR
  (https://wiki.php.net/rfc/jit-ir); Named arguments
  (https://wiki.php.net/rfc/named_params); Property hooks
  (https://wiki.php.net/rfc/property-hooks) and Property hook improvements
  (https://wiki.php.net/rfc/hook_improvements); array_find
  (https://wiki.php.net/rfc/array_find); Clone with v2
  (https://wiki.php.net/rfc/clone_with_v2); Change default
  zend.exception_ignore_args (https://wiki.php.net/rfc/exception_ignore_args_default_value).
- Tideways (2024). PHP 8.4 property hooks: can we get rid of getters/setters
  now? A benchmark (practitioner).
  https://tideways.com/profiler/blog/php-8-4-property-hooks-can-we-get-rid-of-getters-setters-now-a-benchmark
- KaririCode sources: parser ADR-021 and ADR-022; Devkit ADR-027 and SPEC-015;
  examples KC-28A, KC-28H and KC-28I; specification §13.3, §13.4 and
  proposals/fluency.

### Names (theme G)

- Allamanis, M., Barr, E. T., Bird, C., Sutton, C. (2014). Learning natural
  coding conventions. *FSE 2014*. https://doi.org/10.1145/2635868.2635883
- Alpern, R., Lazer, I., Tzachor, I., Hakim, H., Weissbuch, S., Feitelson, D. G.
  (2024). Reproducing, extending, and analyzing naming experiments.
  arXiv:2402.10022
- Alsuhaibani, R. S., Newman, C. D., Decker, M. J., Collard, M. L., Maletic,
  J. I. (2021). On the naming of methods: a survey of professional developers.
  *ICSE 2021*, 587–599. https://doi.org/10.1109/ICSE43902.2021.00061
- Arnaoudova, V., Di Penta, M., Antoniol, G. (2016). Linguistic antipatterns:
  what they are and how developers perceive them. *Empirical Software
  Engineering* 21(1), 104–158. https://doi.org/10.1007/s10664-014-9350-8
- Avidan, E., Feitelson, D. G. (2017). Effects of variable names on
  comprehension: an empirical study. *ICPC 2017*, 55–65.
  https://doi.org/10.1109/ICPC.2017.27
- Butler, S., Wermelinger, M., Yu, Y., Sharp, H. (2010). Exploring the
  influence of identifier names on code quality: an empirical study. *CSMR
  2010*, 156–165. https://doi.org/10.1109/CSMR.2010.27
- Deissenboeck, F., Pizka, M. (2006). Concise and consistent naming. *Software
  Quality Journal* 14(3), 261–282. https://doi.org/10.1007/s11219-006-9219-1
- Evans, E. (2003). *Domain-Driven Design*. Addison-Wesley.
- Fakhoury, S., Ma, Y., Arnaoudova, V., Adesope, O. (2018). The effect of poor
  source code lexicon and readability on developers' cognitive load. *ICPC
  2018*, 286–296.
- Feitelson, D. G., Mizrahi, A., Noy, N., Ben Shabat, A., Eliyahu, O., Sheffer,
  R. (2022). How developers choose names. *IEEE TSE* 48(1), 37–52.
  https://doi.org/10.1109/TSE.2020.2976920
- Hofmeister, J. C., Siegmund, J., Holt, D. V. (2019). Shorter identifier names
  take longer to comprehend. *Empirical Software Engineering* 24, 417–443
  (first at SANER 2017). https://doi.org/10.1007/s10664-018-9621-x
- Høst, E. W., Østvold, B. M. (2009). Debugging method names. *ECOOP 2009*,
  LNCS 5653, 294–317. https://doi.org/10.1007/978-3-642-03013-0_14
- Lawrie, D., Morrell, C., Feild, H., Binkley, D. (2006). What's in a name? A
  study of identifiers. *ICPC 2006*.
- Newman, C. D., AlSuhaibani, R. S., Decker, M. J., Peruma, A., Kaushik, D.,
  Mkaouer, M. W., Hill, E. (2020). On the generation, structure, and semantics
  of grammar patterns in source code identifiers. *Journal of Systems and
  Software* 170, 110740. https://doi.org/10.1016/j.jss.2020.110740
- Ousterhout, J. (2018). *A Philosophy of Software Design*, ch. 14. Yaknyam
  Press.
- Schankin, A., Berger, A., Holt, D. V., Hofmeister, J. C., Riedel, T., Beigl,
  M. (2018). Descriptive compound identifier names improve source code
  comprehension. *ICPC 2018*, 31–40. https://doi.org/10.1145/3196321.3196332
- Wu, J., Clause, J. (2020). A pattern-based approach to detect and improve
  non-descriptive test names. *Journal of Systems and Software*, 110639.
  https://doi.org/10.1016/j.jss.2020.110639

### Compound conditions (theme H)

- Ajami, S., Woodbridge, Y., Feitelson, D. G. (2019). Syntax, predicates,
  idioms — what really affects code complexity? *Empirical Software
  Engineering* 24(1), 287–328 (first at ICPC 2017).
  https://doi.org/10.1007/s10664-018-9628-3
- Baron, A., Feitelson, D. G. (2026). Tracing vs. comprehension: on different
  levels of understanding Boolean expressions. *Empirical Software Engineering*
  31(3), 79. https://doi.org/10.1007/s10664-026-10818-2
- Baron, A., Granot, I., Yosef, R., Feitelson, D. G. (2024). Understanding
  logical expressions with negations: its complicated. *EASE 2024*, 303–312.
  https://doi.org/10.1145/3661167.3661180
- Campbell, G. A. (2018). *Cognitive Complexity: a new way of measuring
  understandability*. SonarSource white paper.
- Cates, R., Yunik, N., Feitelson, D. G. (2021). Does code structure affect
  comprehension? On using and naming intermediate variables. *ICPC 2021*,
  118–126. https://doi.org/10.1109/ICPC52881.2021.00020
- Evans, E., Fowler, M. Specifications. https://martinfowler.com/apsupp/spec.pdf
- Fowler, M. (2018). *Refactoring*, 2nd ed. Addison-Wesley.
- Gopstein, D., Iannacone, J., Yan, Y., DeLong, L., Zhuang, Y., Yeh, M. K.-C.,
  Cappos, J. (2017). Understanding misunderstandings in source code. *ESEC/FSE
  2017*.
- Langhout, C., Aniche, M. (2021). Atoms of confusion in Java. *ICPC 2021*,
  25–35. https://doi.org/10.1109/ICPC52881.2021.00012

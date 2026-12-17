15,250 methods with a body in 58 repositories.

| Pair | Spearman's ρ |
| --- | ---: |
| cyclomatic – loc | 0.744 |
| cognitive – cyclomatic | 0.965 |
| cognitive – loc | 0.757 |
| cognitive – nesting | 0.860 |
| cyclomatic – nesting | 0.813 |
| cognitive – cyclomatic, lines of code held fixed | 0.919 |

Methods above the budgets of §13: cyclomatic > 10: 14; cognitive > 15: 21; both: 10.

| Overlap | Share |
| --- | ---: |
| above the cognitive budget that are also above the cyclomatic one | 0.48 (10/21) |
| above the cyclomatic budget that are also above the cognitive one | 0.71 (10/14) |

Exploratory: the 5% of methods (762) highest on each metric.

| Overlap of the top sets | Share |
| --- | ---: |
| cognitive top that is in the cyclomatic top | 0.64 (484/762) |
| cyclomatic top that is in the cognitive top | 0.64 (484/762) |
| cognitive top that is in the lines-of-code top | 0.49 (373/762) |

Methods above either budget:

| Repository | Method | Cyclomatic | Cognitive | Nesting | Lines |
| --- | --- | ---: | ---: | ---: | ---: |
| parser | `PhpLexer::scanPhp` | 52 | 71 | 3 | 121 |
| parser | `ExpressionParser::parse` | 51 | 67 | 3 | 172 |
| parser | `NativeTokenStream::project` | 35 | 62 | 3 | 107 |
| parser | `TokenCursor::join` | 22 | 31 | 2 | 40 |
| parser | `PrettyPrinter::exprRaw` | 15 | 27 | 1 | 66 |
| parser | `PrettyPrinter::statement` | 15 | 27 | 1 | 52 |
| template | `ExpressionCompiler::parsePostfix` | 10 | 20 | 3 | 41 |
| parser | `StringInterpolation::parse` | 15 | 20 | 2 | 60 |
| parser | `WriteTargets::verdict` | 15 | 20 | 3 | 30 |
| parser | `PhpParser::parseClassLike` | 16 | 19 | 2 | 52 |
| parser | `ZendTypeString::of` | 10 | 19 | 3 | 26 |
| service-client | `SseParser::events` | 8 | 18 | 3 | 22 |
| parser | `ExpressionParser::parseClosure` | 10 | 17 | 3 | 34 |
| devkit | `ProcessExecutor::drain` | 10 | 17 | 3 | 29 |
| template | `TemplateCompiler::resolveImports` | 10 | 17 | 3 | 41 |
| configurator | `TypeCastProcessor::defaultCasters` | 10 | 17 | 1 | 49 |
| parser | `ArraySnapshot::joinShapeKeys` | 10 | 16 | 3 | 22 |
| devkit | `DocumentationApiSurface::build` | 10 | 16 | 3 | 35 |
| parser | `PhpParser::parseParameterList` | 11 | 16 | 2 | 37 |
| parser | `PhpSequentialArrayLiteral::footprint` | 10 | 16 | 3 | 30 |
| parser | `PropertyDeclarations::inherit` | 10 | 16 | 2 | 18 |
| parser | `StringInterpolation::layout` | 16 | 13 | 1 | 21 |
| parser | `PhpLexer::scanIdentifierOrKeyword` | 11 | 12 | 2 | 29 |
| parser | `PrettyPrinter::printProperty` | 13 | 9 | 0 | 17 |
| parser | `PrettyPrinter::callee` | 12 | 3 | 0 | 8 |

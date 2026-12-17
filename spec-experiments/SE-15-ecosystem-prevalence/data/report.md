Corpus: 58 repositories with a src/ directory (3,352 PHP files); 2 without one; commits in data/prevalence.json.

| Rule | Findings | Repositories |
| --- | ---: | --- |
| C1 | 3 | devkit, parser |
| C2 | 2 | dataflow, webhook |
| C3 | 0 | – |
| C4 | 0 | – |
| C5 | 36 | class-discovery, configurator, devkit, event-dispatcher, graphql, hateoas, logging, orm, parser, redis, template |
| C6 | 0 | – |
| C7 | 0 | – |
| KC-PERF-001 | 0 | – |
| KC-PERF-002 | 0 | – |
| KC-PERF-003 | 0 | – |

Findings by place:

| Rule | Repository | File | Line |
| --- | --- | --- | ---: |
| C5 | class-discovery | `Core/Analyzer/DependencyAnalyzer.php` | 66 |
| C5 | class-discovery | `Core/Scanner/ClassBodyParser.php` | 169 |
| C5 | class-discovery | `Core/Scanner/DirectoryScanner.php` | 52 |
| C5 | class-discovery | `Core/Scanner/DirectoryScanner.php` | 155 |
| C5 | class-discovery | `Core/Scanner/FileScanner.php` | 239 |
| C5 | class-discovery | `Core/Scanner/ImportTable.php` | 57 |
| C5 | configurator | `Core/Validator/CompositeValidator.php` | 55 |
| C2 | dataflow | `Core/Source/JsonSource.php` | 106 |
| C1 | devkit | `Core/DocumentationDeclarationDetails.php` | 31 |
| C1 | devkit | `Core/DocumentationDeclarationDetails.php` | 45 |
| C5 | devkit | `Command/AssureCommand.php` | 553 |
| C5 | devkit | `Security/DependencyReview.php` | 187 |
| C5 | event-dispatcher | `Core/Deferred/DeferredDispatcher.php` | 77 |
| C5 | graphql | `Core/Validation/MergeChecker.php` | 94 |
| C5 | hateoas | `Core/Link/UriTemplate.php` | 107 |
| C5 | logging | `Core/Formatter/LogfmtFormatter.php` | 119 |
| C5 | orm | `Core/Bulk/BulkOperator.php` | 382 |
| C5 | orm | `Core/Bulk/BulkOperator.php` | 414 |
| C5 | orm | `Core/Bulk/BulkOperator.php` | 452 |
| C5 | orm | `Core/Hydration/ReadonlyHydrator.php` | 111 |
| C5 | orm | `Core/Migration/MigrationGenerator.php` | 127 |
| C5 | orm | `Core/Relation/RelationLoader.php` | 774 |
| C5 | orm | `Core/Repository/AbstractRepository.php` | 203 |
| C1 | parser | `Semantic/PhpArrayValues.php` | 123 |
| C5 | parser | `Parser/Deprecations.php` | 538 |
| C5 | parser | `Parser/PhpParser.php` | 1594 |
| C5 | parser | `Parser/PhpParser.php` | 2584 |
| C5 | parser | `Parser/PhpParser.php` | 2639 |
| C5 | parser | `Semantic/CallGraphBuilder.php` | 175 |
| C5 | parser | `Semantic/ClassNameRules.php` | 218 |
| C5 | parser | `Semantic/ControlFlowFunctionEffects.php` | 123 |
| C5 | parser | `Semantic/OverrideConstantRules.php` | 275 |
| C5 | parser | `Semantic/PhpReferenceArrayLiteral.php` | 63 |
| C5 | parser | `Semantic/PhpReferenceArrayLiteral.php` | 64 |
| C5 | parser | `Semantic/ReceiverBranchCondition.php` | 90 |
| C5 | parser | `Semantic/ReceiverMethodExecution.php` | 138 |
| C5 | parser | `Semantic/SymbolicPredicateRefinement.php` | 55 |
| C5 | redis | `Core/Catalog/KeyExtractor.php` | 68 |
| C5 | redis | `Core/Catalog/KeyExtractor.php` | 74 |
| C5 | template | `Core/Compiler/CodeGenerator/AbstractCodeGenerator.php` | 611 |
| C2 | webhook | `Core/Delivery/HttpStream.php` | 144 |

Files that did not parse: 0.

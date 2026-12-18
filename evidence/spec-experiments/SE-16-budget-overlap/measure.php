<?php

declare(strict_types=1);

/*
 * SE-16 measurements, one line per method of a source directory: cyclomatic complexity, nesting
 * and parameters counted as Devkit's resources/quality/complexity.php (b9e8c91) counts them for
 * §13.1 (DECISIONS, NESTERS and the Parameter Object exemption are copied from it), cognitive
 * complexity as tomasvotruba/cognitive-complexity 1.3.0 computes it for PHPStan (§29.1), and the
 * lines of code of the method without blank and comment-only lines.
 *
 * Usage: php measure.php <autoload.php> <source-directory>. Prints JSON lines.
 */

use PhpParser\Error as ParseError;
use PhpParser\Node;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\BinaryOp\BooleanOr;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BinaryOp\LogicalAnd;
use PhpParser\Node\Expr\BinaryOp\LogicalOr;
use PhpParser\Node\Expr\BinaryOp\LogicalXor;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Case_;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\ElseIf_;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Switch_;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\Node\Stmt\While_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use TomasVotruba\CognitiveComplexity\AstCognitiveComplexityAnalyzer;
use TomasVotruba\CognitiveComplexity\DataCollector\CognitiveComplexityDataCollector;
use TomasVotruba\CognitiveComplexity\NodeAnalyzer\ComplexityAffectingNodeFinder;
use TomasVotruba\CognitiveComplexity\NodeTraverser\ComplexityNodeTraverserFactory;
use TomasVotruba\CognitiveComplexity\NodeVisitor\ComplexityNodeVisitor;
use TomasVotruba\CognitiveComplexity\NodeVisitor\NestingNodeVisitor;

[, $autoload, $directory] = $argv;
require $autoload;

const DECISIONS = [
    If_::class, ElseIf_::class, For_::class, Foreach_::class,
    While_::class, Do_::class, Catch_::class, Case_::class,
    Ternary::class, Match_::class, Coalesce::class,
    BooleanAnd::class, BooleanOr::class,
    LogicalAnd::class, LogicalOr::class, LogicalXor::class,
];

const NESTERS = [
    If_::class, For_::class, Foreach_::class, While_::class,
    Do_::class, Switch_::class, TryCatch::class, Match_::class,
];

function cyclomatic(ClassMethod $method): int
{
    $nodes = new NodeFinder()->find($method->stmts ?? [], static fn(Node $node): bool => in_array($node::class, DECISIONS, true));

    return 1 + count($nodes);
}

/** @param array<mixed> $nodes */
function nesting(array $nodes, int $depth = 0): int
{
    $deepest = $depth;
    foreach ($nodes as $node) {
        if (is_array($node)) {
            $deepest = max($deepest, nesting($node, $depth));

            continue;
        }
        if (! $node instanceof Node) {
            continue;
        }
        $inner = in_array($node::class, NESTERS, true) ? $depth + 1 : $depth;
        $deepest = max($deepest, $inner);
        foreach ($node->getSubNodeNames() as $name) {
            $deepest = max($deepest, nesting([$node->{$name}], $inner));
        }
    }

    return $deepest;
}

function isParameterObjectConstructor(ClassLike $type, ClassMethod $method): bool
{
    return $method->name->toString() === '__construct'
        && $type instanceof Class_
        && $type->isReadonly()
        && array_all($method->params, static fn(Param $param): bool => $param->flags !== 0);
}

/** Lines of the method that hold a token other than whitespace or a comment. */
function linesOfCode(string $source, ClassMethod $method): int
{
    $lines = [];
    $start = $method->getStartFilePos();
    $tokens = PhpToken::tokenize('<?php ' . substr($source, $start, $method->getEndFilePos() - $start + 1));
    $line = $method->getStartLine();
    foreach ($tokens as $index => $token) {
        if ($index === 0) {
            continue;
        }
        if (! $token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])) {
            $lines[$line + $token->line - 1] = true;
        }
    }

    return count($lines);
}

$collector = new CognitiveComplexityDataCollector();
$finder = new ComplexityAffectingNodeFinder();
$cognitive = new AstCognitiveComplexityAnalyzer(
    new ComplexityNodeTraverserFactory(new NestingNodeVisitor($collector, $finder), new ComplexityNodeVisitor($collector, $finder)),
    $collector,
);

$parser = new ParserFactory()->createForHostVersion();
$paths = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
        $paths[] = $file->getPathname();
    }
}
sort($paths);
foreach ($paths as $path) {
    $source = (string) file_get_contents($path);
    try {
        $ast = $parser->parse($source) ?? [];
    } catch (ParseError) {
        fwrite(STDERR, "unparsed: {$path}\n");

        continue;
    }
    foreach (new NodeFinder()->findInstanceOf($ast, ClassLike::class) as $type) {
        foreach ($type->getMethods() as $method) {
            if ($method->stmts === null) {
                continue;
            }
            echo json_encode([
                'file' => substr($path, strlen(rtrim($directory, '/')) + 1),
                'method' => ($type->name?->toString() ?? '(anonymous)') . '::' . $method->name->toString(),
                'cyclomatic' => cyclomatic($method),
                'cognitive' => $cognitive->analyzeFunctionLike($method),
                'nesting' => nesting($method->stmts),
                'parameters' => isParameterObjectConstructor($type, $method) ? 0 : count($method->params),
                'loc' => linesOfCode($source, $method),
            ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
        }
    }
}

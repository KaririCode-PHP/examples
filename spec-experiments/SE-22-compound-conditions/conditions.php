<?php

declare(strict_types=1);

/*
 * SE-22 scanner. Two kinds of JSON line per source directory:
 *
 *   k=cond      every condition of an if, elseif, while, do-while, for, full ternary and match (true)
 *               arm, with its shape: operands, operators, families, negations, how cyclomatic and
 *               cognitive complexity charge it, lines, calls, and whether it runs in a loop;
 *   k=compound  every maximal tree of `&&`, `||`, `and`, `or`, `xor` (and `!` over them) with two or
 *               more operands, wherever it is, with its position: a condition, the return value of a
 *               method declared `bool`, the right-hand side of an assignment, a statement of its own
 *               (logic as control flow), an argument, or another place.
 *
 * The method is keyed as SE-16 keys it (short type name :: method), so the budgets can be joined.
 * Usage: php conditions.php <autoload.php> <source-directory>.
 */

use PhpParser\Error as ParseError;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\BinaryOp\BooleanOr;
use PhpParser\Node\Expr\BinaryOp\Equal;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\LogicalAnd;
use PhpParser\Node\Expr\BinaryOp\LogicalOr;
use PhpParser\Node\Expr\BinaryOp\LogicalXor;
use PhpParser\Node\Expr\BinaryOp\NotEqual;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\MatchArm;
use PhpParser\Node\Scalar;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\ElseIf_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\While_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\ParentConnectingVisitor;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;

[, $autoload, $directory] = $argv;
require $autoload;

const FAMILIES = [
    BooleanAnd::class => 'and', LogicalAnd::class => 'and',
    BooleanOr::class => 'or', LogicalOr::class => 'or',
    LogicalXor::class => 'xor',
];
const LOOPS = [For_::class, Foreach_::class, While_::class, Do_::class];
const CALLS = [MethodCall::class, NullsafeMethodCall::class, StaticCall::class, FuncCall::class, New_::class];

function isLogical(Node $node): bool
{
    return isset(FAMILIES[$node::class]) || ($node instanceof BooleanNot && isLogical($node->expr));
}

/** The operands of a logical tree: its leaves once `&&`, `||`, `and`, `or`, `xor` are flattened, `!` looked through. */
function operands(Expr $expr): array
{
    if (isset(FAMILIES[$expr::class])) {
        return [...operands($expr->left), ...operands($expr->right)];
    }
    if ($expr instanceof BooleanNot && isLogical($expr->expr)) {
        return operands($expr->expr);
    }

    return [$expr instanceof BooleanNot ? $expr->expr : $expr];
}

/** Operator tokens in reading order; a negated group is fenced by breaks, as Sonar counts it. */
function tokens(Expr $expr): array
{
    if (isset(FAMILIES[$expr::class])) {
        return [...tokens($expr->left), FAMILIES[$expr::class], ...tokens($expr->right)];
    }
    if ($expr instanceof BooleanNot && isLogical($expr->expr)) {
        return ['|', ...tokens($expr->expr), '|'];
    }

    return [];
}

/** Cognitive complexity's charge: one per run of like operators (Campbell, 2018). */
function runs(array $tokens): int
{
    $count = 0;
    $previous = '|';
    foreach ($tokens as $token) {
        if ($token !== '|' && $token !== $previous) {
            ++$count;
        }
        $previous = $token;
    }

    return $count;
}

/** `!` nodes along the logical tree, and whether a negated group holds another negation. */
function negations(Expr $expr, bool $underNegation = false): array
{
    if (isset(FAMILIES[$expr::class])) {
        [$leftCount, $leftNested, $leftGroup] = negations($expr->left, $underNegation);
        [$rightCount, $rightNested, $rightGroup] = negations($expr->right, $underNegation);

        return [$leftCount + $rightCount, $leftNested || $rightNested, $leftGroup || $rightGroup];
    }
    if ($expr instanceof BooleanNot) {
        [$count, $nested, $group] = negations($expr->expr, true);

        return [$count + 1, $nested || $underNegation, $group || isLogical($expr->expr)];
    }

    return [0, false, false];
}

/** Leaves of a chain of binary logical operators, without looking through `!`. */
function leaves(Expr $expr): array
{
    return isset(FAMILIES[$expr::class]) ? [...leaves($expr->left), ...leaves($expr->right)] : [$expr];
}

function isLiteral(Expr $expr): bool
{
    return $expr instanceof Scalar || $expr instanceof ConstFetch || $expr instanceof ClassConstFetch;
}

/** Leaves of an `||` chain (or an `&&` chain of `!==`) that compare one subject with literals: a membership test. */
function membership(Expr $expr, array $families, Standard $printer): int
{
    if (count($families) !== 1 || ! in_array($families[0], ['or', 'and'], true) || ! isset(FAMILIES[$expr::class])) {
        return 0;
    }
    $leaves = leaves($expr);
    $positive = $families === ['or'] ? [Identical::class, Equal::class] : [NotIdentical::class, NotEqual::class];
    $subject = null;
    foreach ($leaves as $leaf) {
        if (! in_array($leaf::class, $positive, true)) {
            return 0;
        }
        $side = isLiteral($leaf->right) ? $leaf->left : (isLiteral($leaf->left) ? $leaf->right : null);
        if ($side === null) {
            return 0;
        }
        $printed = $printer->prettyPrintExpr($side);
        if ($subject !== null && $printed !== $subject) {
            return 0;
        }
        $subject = $printed;
    }

    return count($leaves);
}

function owner(Node $node): array
{
    $closure = false;
    for ($current = $node->getAttribute('parent'); $current !== null; $current = $current->getAttribute('parent')) {
        if ($current instanceof Closure || $current instanceof ArrowFunction) {
            $closure = true;
        }
        if ($current instanceof ClassMethod) {
            $type = $current->getAttribute('parent');
            $name = $type instanceof ClassLike ? ($type->name?->toString() ?? '(anonymous)') : '(unknown)';

            return [$name . '::' . $current->name->toString(), $current, $closure];
        }
        if ($current instanceof Function_) {
            return ['function:' . $current->name->toString(), $current, $closure];
        }
    }

    return [null, null, $closure];
}

/** Whether the node runs once per iteration of a loop of its own function. */
function inLoop(Node $node): bool
{
    $child = $node;
    for ($current = $node->getAttribute('parent'); $current !== null; $child = $current, $current = $current->getAttribute('parent')) {
        if ($current instanceof FunctionLike) {
            return false;
        }
        if (in_array($current::class, LOOPS, true) && in_array($child, $current->stmts, true)) {
            return true;
        }
    }

    return false;
}

function text(string $source, Node $node): string
{
    $raw = substr($source, $node->getStartFilePos(), $node->getEndFilePos() - $node->getStartFilePos() + 1);
    $flat = (string) preg_replace('/\s+/', ' ', $raw);

    return mb_strlen($flat) > 300 ? mb_substr($flat, 0, 297) . '...' : $flat;
}

function condition(Expr $cond, string $context, bool $loopCondition, string $source, Standard $printer): array
{
    $leaves = operands($cond);
    $tokens = tokens($cond);
    $families = array_values(array_unique(array_filter($tokens, static fn(string $token): bool => $token !== '|')));
    sort($families);
    [$negationCount, $nested, $negatedGroup] = negations($cond);
    $finder = new NodeFinder();
    $negativeComparisons = count($finder->find($leaves, static fn(Node $node): bool => $node instanceof NotIdentical || $node instanceof NotEqual));
    $calls = count(array_filter($leaves, static fn(Expr $leaf): bool => $finder->findFirst($leaf, static fn(Node $node): bool => in_array($node::class, CALLS, true)) !== null));
    $assignments = count($finder->find($leaves, static fn(Node $node): bool => $node instanceof Assign));
    [$method, , $closure] = owner($cond);

    return [
        'k' => 'cond',
        'method' => $method,
        'line' => $cond->getStartLine(),
        'ctx' => $context,
        'operands' => count($leaves),
        'operators' => count(array_filter($tokens, static fn(string $token): bool => $token !== '|')),
        'families' => $families,
        'cognitive' => runs($tokens),
        'negations' => $negationCount,
        'negated_group' => $negatedGroup,
        'nested_negation' => $nested,
        'negative_comparisons' => $negativeComparisons,
        'calls' => $calls,
        'assignments' => $assignments,
        'membership' => membership($cond, $families, $printer),
        'lines' => $cond->getEndLine() - $cond->getStartLine() + 1,
        'chars' => mb_strlen(text($source, $cond)),
        'loop' => $loopCondition || inLoop($cond),
        'loop_condition' => $loopCondition,
        'closure' => $closure,
        'text' => text($source, $cond),
    ];
}

/** @return list<array{Expr, string, bool}> */
function conditionsOf(Node $node): array
{
    return match (true) {
        $node instanceof If_ => [[$node->cond, 'if', false]],
        $node instanceof ElseIf_ => [[$node->cond, 'elseif', false]],
        $node instanceof While_ => [[$node->cond, 'while', true]],
        $node instanceof Do_ => [[$node->cond, 'do', true]],
        $node instanceof For_ => array_map(static fn(Expr $cond): array => [$cond, 'for', true], $node->cond),
        $node instanceof Ternary && $node->if !== null => [[$node->cond, 'ternary', false]],
        $node instanceof Match_ && $node->cond instanceof ConstFetch && strtolower($node->cond->name->toString()) === 'true' => array_merge(
            ...array_map(static fn(MatchArm $arm): array => array_map(static fn(Expr $cond): array => [$cond, 'match-true', false], $arm->conds ?? []), $node->arms),
        ),
        default => [],
    };
}

function position(Expr $root): array
{
    $parent = $root->getAttribute('parent');
    if ($parent instanceof If_ || $parent instanceof ElseIf_ || $parent instanceof While_ || $parent instanceof Do_) {
        return $parent->cond === $root ? ['condition', null] : ['other', null];
    }
    if ($parent instanceof For_) {
        return in_array($root, $parent->cond, true) ? ['condition', null] : ['other', null];
    }
    if ($parent instanceof Ternary) {
        return $parent->cond === $root && $parent->if !== null ? ['condition', null] : ['other', null];
    }
    if ($parent instanceof MatchArm) {
        $match = $parent->getAttribute('parent');
        $isTrue = $match instanceof Match_ && $match->cond instanceof ConstFetch && strtolower($match->cond->name->toString()) === 'true';

        return $isTrue && in_array($root, $parent->conds ?? [], true) ? ['condition', null] : ['other', null];
    }
    if ($parent instanceof Return_) {
        [, $function] = owner($root);
        $closure = false;
        for ($current = $parent->getAttribute('parent'); $current !== null && ! $current instanceof ClassMethod && ! $current instanceof Function_; $current = $current->getAttribute('parent')) {
            $closure = $closure || $current instanceof Closure;
        }
        $type = $function?->getReturnType();
        if (! $closure && $type instanceof Identifier && $type->toLowerString() === 'bool') {
            return ['named-return', $function->name->toString()];
        }

        return ['other', null];
    }
    if ($parent instanceof ArrowFunction) {
        $type = $parent->getReturnType();

        return $type instanceof Identifier && $type->toLowerString() === 'bool' ? ['named-return', '(arrow function)'] : ['other', null];
    }
    if ($parent instanceof Assign && $parent->expr === $root) {
        if ($parent->var instanceof Variable && is_string($parent->var->name)) {
            return ['named-variable', $parent->var->name];
        }
        if ($parent->var instanceof PropertyFetch && $parent->var->name instanceof Identifier) {
            return ['named-property', $parent->var->name->toString()];
        }

        return ['other', null];
    }
    if ($parent instanceof Expression) {
        return ['control-flow', null];
    }
    if ($parent instanceof Arg) {
        return ['argument', null];
    }

    return ['other', null];
}

$parser = new ParserFactory()->createForHostVersion();
$printer = new Standard();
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
        echo json_encode(['k' => 'unparsed', 'file' => $path]), "\n";

        continue;
    }
    $traverser = new NodeTraverser(new ParentConnectingVisitor());
    $ast = $traverser->traverse($ast);
    $relative = substr($path, strlen(rtrim($directory, '/')) + 1);
    $finder = new NodeFinder();
    foreach ($finder->find($ast, static fn(Node $node): bool => conditionsOf($node) !== []) as $node) {
        foreach (conditionsOf($node) as [$cond, $context, $loopCondition]) {
            echo json_encode(['file' => $relative, ...condition($cond, $context, $loopCondition, $source, $printer)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR), "\n";
        }
    }
    $roots = $finder->find($ast, static function (Node $node): bool {
        $parent = $node->getAttribute('parent');

        return $node instanceof Expr && isLogical($node) && ! ($parent instanceof Expr && isLogical($parent));
    });
    foreach ($roots as $root) {
        $count = count(operands($root));
        if ($count < 2) {
            continue;
        }
        [$where, $name] = position($root);
        [$method] = owner($root);
        echo json_encode([
            'k' => 'compound',
            'file' => $relative,
            'method' => $method,
            'line' => $root->getStartLine(),
            'position' => $where,
            'name' => $name,
            'operands' => $count,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
    }
}

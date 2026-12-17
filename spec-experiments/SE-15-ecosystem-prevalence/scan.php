<?php

declare(strict_types=1);

/*
 * SE-15 scanner: the loops of the SE-14 candidates in one source directory, found with the scope
 * and access-path rules of Devkit's resources/quality/perf-audit.php (b9e8c91): a loop is its body
 * and, for while and do, its condition; the nodes of a closure, a function or a class declared in
 * the loop are not the loop's; an array is followed by its access path, a variable or a property
 * of $this, and a path the loop body resets (`$path = <value that does not read it>`) starts again
 * on each iteration, so it is not reported. Nested loops report a node once.
 *
 *   C1  array_unshift($path, ...)
 *   C2  $path = substr($path, ...) or mb_substr()
 *   C3  in_array(..., array_keys(...)) or array_search(..., array_keys(...))
 *   C4  array_splice($path, 0, ...)
 *   C5  $path = [...$path, ...]
 *   C6  $path = $path + [...]
 *   C7  $path = $path . ...
 *
 * Usage: php scan.php <autoload.php> <source-directory>. Prints one JSON document.
 */

use PhpParser\Error as ParseError;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\BinaryOp\Plus;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\While_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;

[, $autoload, $directory] = $argv;
require $autoload;

final class CandidateScanner
{
    /** @var array<string, true> */
    private array $reported = [];

    /** @var list<array{rule: string, line: int}> */
    private array $hits = [];

    /**
     * @param array<Stmt> $ast
     *
     * @return list<array{rule: string, line: int}>
     */
    public function scan(array $ast): array
    {
        $this->reported = [];
        $this->hits = [];
        $loops = new NodeFinder()->find($ast, static fn(Node $node): bool => $node instanceof For_ || $node instanceof Foreach_ || $node instanceof While_ || $node instanceof Do_);
        foreach ($loops as $loop) {
            $this->loop($loop);
        }

        return $this->hits;
    }

    private function loop(Node $loop): void
    {
        $condition = $loop instanceof While_ || $loop instanceof Do_ ? [$loop->cond] : [];
        $reset = $this->resetPaths($loop->stmts);
        foreach ($this->within([...$condition, ...$loop->stmts]) as $node) {
            if ($node instanceof FuncCall) {
                $this->call($node, $reset);
            } elseif ($node instanceof Assign) {
                $this->assignment($node, $reset);
            }
        }
    }

    /** @param array<string, true> $reset */
    private function call(FuncCall $call, array $reset): void
    {
        $name = $this->functionName($call);
        $target = $this->argumentPath($call, 0);
        $kept = null !== $target && ! isset($reset[$target]);
        if ('array_unshift' === $name && $kept) {
            $this->report('C1', $call);
        } elseif (('in_array' === $name || 'array_search' === $name) && $this->isKeys($call->args[1] ?? null)) {
            $this->report('C3', $call);
        } elseif ('array_splice' === $name && $kept && $this->isZero($call->args[1] ?? null)) {
            $this->report('C4', $call);
        }
    }

    /** @param array<string, true> $reset */
    private function assignment(Assign $assignment, array $reset): void
    {
        $target = $this->path($assignment->var);
        if (null === $target || isset($reset[$target])) {
            return;
        }
        $value = $assignment->expr;
        if ($value instanceof FuncCall && \in_array($this->functionName($value), ['substr', 'mb_substr'], true) && $this->argumentPath($value, 0) === $target) {
            $this->report('C2', $assignment);
        } elseif ($value instanceof Array_ && \array_any($value->items, fn(?Node $item): bool => null !== $item && $item->unpack && $this->path($item->value) === $target)) {
            $this->report('C5', $assignment);
        } elseif ($value instanceof Plus && $value->right instanceof Array_ && $this->path($value->left) === $target) {
            $this->report('C6', $assignment);
        } elseif ($value instanceof Concat && $this->path($value->left) === $target) {
            $this->report('C7', $assignment);
        }
    }

    /**
     * @param array<Stmt> $statements
     *
     * @return array<string, true>
     */
    private function resetPaths(array $statements): array
    {
        $paths = [];
        foreach ($statements as $statement) {
            if (! $statement instanceof Expression || ! $statement->expr instanceof Assign) {
                continue;
            }
            $path = $this->path($statement->expr->var);
            if (null !== $path && ! isset($this->accessPaths([$statement->expr->expr])[$path])) {
                $paths[$path] = true;
            }
        }

        return $paths;
    }

    /**
     * @param array<Node> $expressions
     *
     * @return array<string, true>
     */
    private function accessPaths(array $expressions): array
    {
        $paths = [];
        foreach ($this->within($expressions) as $node) {
            $path = $node instanceof Expr ? $this->path($node) : null;
            if (null !== $path) {
                $paths[$path] = true;
            }
        }

        return $paths;
    }

    /**
     * @param array<Node> $scope
     *
     * @return list<Node>
     */
    private function within(array $scope): array
    {
        $found = [];
        $pending = \array_values($scope);
        while ([] !== $pending) {
            $node = \array_pop($pending);
            $found[] = $node;
            if ($node instanceof Closure || $node instanceof ArrowFunction || $node instanceof Function_ || $node instanceof ClassLike) {
                continue;
            }
            foreach ($node->getSubNodeNames() as $name) {
                $child = $node->{$name};
                foreach (\is_array($child) ? $child : [$child] as $item) {
                    if ($item instanceof Node) {
                        $pending[] = $item;
                    }
                }
            }
        }

        return $found;
    }

    private function path(Expr $expression): ?string
    {
        if ($expression instanceof Variable && \is_string($expression->name)) {
            return '$' . $expression->name;
        }
        if ($expression instanceof PropertyFetch && $expression->var instanceof Variable && 'this' === $expression->var->name && $expression->name instanceof Identifier) {
            return '$this->' . $expression->name->toString();
        }

        return null;
    }

    private function argumentPath(FuncCall $call, int $position): ?string
    {
        $argument = $call->args[$position] ?? null;

        return $argument instanceof Arg && ! $argument->name instanceof Identifier && ! $argument->unpack ? $this->path($argument->value) : null;
    }

    private function isKeys(?Node $argument): bool
    {
        return $argument instanceof Arg && $argument->value instanceof FuncCall && 'array_keys' === $this->functionName($argument->value);
    }

    private function isZero(?Node $argument): bool
    {
        return $argument instanceof Arg && $argument->value instanceof Int_ && 0 === $argument->value->value;
    }

    private function functionName(FuncCall $call): string
    {
        return $call->name instanceof Name ? \strtolower($call->name->getLast()) : '';
    }

    private function report(string $rule, Node $node): void
    {
        $key = $rule . '@' . $node->getStartFilePos();
        if (! isset($this->reported[$key])) {
            $this->reported[$key] = true;
            $this->hits[] = ['rule' => $rule, 'line' => \max(1, $node->getStartLine())];
        }
    }
}

$parser = new ParserFactory()->createForHostVersion();
$scanner = new CandidateScanner();
$result = ['files' => 0, 'unparsed' => [], 'hits' => []];
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
$paths = [];
foreach ($files as $file) {
    if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
        $paths[] = $file->getPathname();
    }
}
sort($paths);
foreach ($paths as $path) {
    ++$result['files'];
    $relative = substr($path, strlen(rtrim($directory, '/')) + 1);
    try {
        $ast = $parser->parse((string) file_get_contents($path)) ?? [];
    } catch (ParseError) {
        $result['unparsed'][] = $relative;

        continue;
    }
    foreach ($scanner->scan($ast) as $hit) {
        $result['hits'][] = ['rule' => $hit['rule'], 'file' => $relative, 'line' => $hit['line']];
    }
}

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";

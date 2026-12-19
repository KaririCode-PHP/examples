<?php

declare(strict_types=1);

/*
 * Inventory of the declarations of one source tree, for the naming experiments SE-17 to SE-21:
 * classes, interfaces, traits and enums with their methods, properties, constants and enum cases,
 * and namespaced functions. Names in types and attributes are resolved with nikic/php-parser's
 * NameResolver. Anonymous classes are skipped. One JSON object per line on standard output.
 *
 * Usage: php inventory.php <autoload.php> <directory> <label>
 */

use PhpParser\Error as ParseError;
use PhpParser\Node;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\IntersectionType;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Trait_;
use PhpParser\Node\UnionType;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

[, $autoload, $directory, $label] = $argv;
require $autoload;

function typeOf(?Node $type): ?string
{
    return match (true) {
        $type === null => null,
        $type instanceof Identifier, $type instanceof Name => $type->toString(),
        $type instanceof NullableType => '?' . typeOf($type->type),
        $type instanceof UnionType => implode('|', array_map(typeOf(...), $type->types)),
        $type instanceof IntersectionType => implode('&', array_map(typeOf(...), $type->types)),
        default => null,
    };
}

/** @return list<array{n: string, t: ?string, p: bool, v: bool}> */
function paramsOf(array $params): array
{
    return array_map(static fn(Param $param): array => [
        'n' => is_string($param->var->name) ? $param->var->name : '',
        't' => typeOf($param->type),
        'p' => $param->flags !== 0,
        'v' => $param->variadic,
    ], $params);
}

/** @return list<string> */
function attributesOf(array $groups): array
{
    $names = [];
    foreach ($groups as $group) {
        foreach ($group->attrs as $attribute) {
            $names[] = $attribute->name->getLast();
        }
    }

    return $names;
}

function thisProperty(?Node $node): ?string
{
    return $node instanceof PropertyFetch && $node->var instanceof Variable && $node->var->name === 'this' && $node->name instanceof Identifier
        ? $node->name->toString()
        : null;
}

/** The property a method only returns, `return $this->x;`, or null. */
function getterOf(ClassMethod $method): ?string
{
    $statements = $method->stmts ?? [];

    return count($statements) === 1 && $statements[0] instanceof Return_ ? thisProperty($statements[0]->expr) : null;
}

/** The property a method only assigns from a parameter, `$this->x = $value;`, or null. */
function setterOf(ClassMethod $method): ?string
{
    $statements = $method->stmts ?? [];
    if (count($statements) !== 1 || ! $statements[0] instanceof Expression || ! $statements[0]->expr instanceof Assign) {
        return null;
    }
    $assignment = $statements[0]->expr;

    return $assignment->expr instanceof Variable ? thisProperty($assignment->var) : null;
}

/**
 * The names of the variables a method body uses, other than `$this` and its own parameters, closures' included.
 *
 * @return list<string>
 */
function localsOf(ClassMethod $method): array
{
    $parameters = array_map(static fn(Param $param): string => is_string($param->var->name) ? $param->var->name : '', $method->params);
    $names = [];
    foreach (new NodeFinder()->findInstanceOf($method->stmts ?? [], Variable::class) as $variable) {
        if (is_string($variable->name) && $variable->name !== 'this' && ! in_array($variable->name, $parameters, true)) {
            $names[$variable->name] = true;
        }
    }

    return array_keys($names);
}

function kindOf(ClassLike $type): string
{
    return match (true) {
        $type instanceof Interface_ => 'interface',
        $type instanceof Trait_ => 'trait',
        $type instanceof Enum_ => 'enum',
        default => 'class',
    };
}

function emit(array $record): void
{
    echo json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
}

$parser = new ParserFactory()->createForHostVersion();
$finder = new NodeFinder();
$paths = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
        $paths[] = $file->getPathname();
    }
}
sort($paths);

foreach ($paths as $path) {
    $relative = substr($path, strlen(rtrim($directory, '/')) + 1);
    try {
        $ast = $parser->parse((string) file_get_contents($path)) ?? [];
    } catch (ParseError) {
        emit(['k' => 'unparsed', 'label' => $label, 'file' => $relative]);

        continue;
    }
    $traverser = new NodeTraverser(new NameResolver());
    $ast = $traverser->traverse($ast);

    foreach ($finder->findInstanceOf($ast, ClassLike::class) as $type) {
        if ($type->name === null) {
            continue;
        }
        $fqcn = $type->namespacedName?->toString() ?? $type->name->toString();
        $kind = kindOf($type);
        $base = ['label' => $label, 'file' => $relative, 'owner' => $fqcn, 'okind' => $kind];
        $extends = $type instanceof Class_ && $type->extends !== null ? $type->extends->toString() : null;
        $implements = match (true) {
            $type instanceof Class_, $type instanceof Enum_ => array_map(static fn(Name $name): string => $name->toString(), $type->implements),
            $type instanceof Interface_ => array_map(static fn(Name $name): string => $name->toString(), $type->extends),
            default => [],
        };
        emit([
            'k' => 'type', 'label' => $label, 'file' => $relative, 'line' => $type->getStartLine(), 'kind' => $kind,
            'name' => $type->name->toString(), 'fqcn' => $fqcn,
            'abstract' => $type instanceof Class_ && $type->isAbstract(),
            'final' => $type instanceof Class_ && $type->isFinal(),
            'readonly' => $type instanceof Class_ && $type->isReadonly(),
            'extends' => $extends, 'implements' => $implements,
        ]);

        foreach ($type->getMethods() as $method) {
            $doc = $method->getDocComment()?->getText() ?? '';
            emit($base + [
                'k' => 'method', 'line' => $method->getStartLine(), 'name' => $method->name->toString(),
                'vis' => $method->isPublic() ? 'public' : ($method->isProtected() ? 'protected' : 'private'),
                'static' => $method->isStatic(), 'abstract' => $method->isAbstract() || $method->stmts === null,
                'params' => paramsOf($method->params), 'ret' => typeOf($method->returnType),
                'getter' => getterOf($method), 'setter' => setterOf($method),
                'attrs' => attributesOf($method->attrGroups), 'doctest' => str_contains($doc, '@test'),
                'locals' => localsOf($method),
            ]);
            foreach ($method->params as $param) {
                if ($param->flags !== 0 && is_string($param->var->name)) {
                    emit($base + [
                        'k' => 'prop', 'line' => $param->getStartLine(), 'name' => $param->var->name, 't' => typeOf($param->type),
                        'static' => false, 'readonly' => (bool) ($param->flags & Class_::MODIFIER_READONLY) || ($type instanceof Class_ && $type->isReadonly()),
                        'promoted' => true, 'hooks' => array_map(static fn($hook): string => $hook->name->toString(), $param->hooks),
                    ]);
                }
            }
        }
        foreach ($type->getProperties() as $group) {
            foreach ($group->props as $property) {
                emit($base + [
                    'k' => 'prop', 'line' => $property->getStartLine(), 'name' => $property->name->toString(), 't' => typeOf($group->type),
                    'static' => $group->isStatic(), 'readonly' => $group->isReadonly() || ($type instanceof Class_ && $type->isReadonly()),
                    'promoted' => false, 'hooks' => array_map(static fn($hook): string => $hook->name->toString(), $group->hooks),
                ]);
            }
        }
        foreach ($type->getConstants() as $group) {
            foreach ($group->consts as $constant) {
                emit($base + ['k' => 'const', 'line' => $constant->getStartLine(), 'name' => $constant->name->toString()]);
            }
        }
        if ($type instanceof Enum_) {
            foreach ($type->stmts as $statement) {
                if ($statement instanceof Node\Stmt\EnumCase) {
                    emit($base + ['k' => 'case', 'line' => $statement->getStartLine(), 'name' => $statement->name->toString()]);
                }
            }
        }
    }

    foreach ($finder->findInstanceOf($ast, Function_::class) as $function) {
        emit([
            'k' => 'func', 'label' => $label, 'file' => $relative, 'line' => $function->getStartLine(),
            'name' => $function->name->toString(), 'fqcn' => $function->namespacedName?->toString() ?? $function->name->toString(),
            'params' => paramsOf($function->params), 'ret' => typeOf($function->returnType),
        ]);
    }
}

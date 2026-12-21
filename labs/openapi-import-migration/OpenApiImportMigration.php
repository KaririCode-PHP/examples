<?php

declare(strict_types=1);

use KaririCode\Parser\Contract\NodeVisitor;
use KaririCode\Parser\Core\AST\Decl\UseNode;
use KaririCode\Parser\Core\AST\Expr\NameNode;
use KaririCode\Parser\Core\AST\Expr\NewNode;
use KaririCode\Parser\Core\AST\Expr\VariableNode;
use KaririCode\Parser\Core\AST\Node;
use KaririCode\Parser\Core\AST\Stmt\UseGroupNode;
use KaririCode\Parser\Core\Parser\PhpParser;
use KaririCode\Parser\Core\Visitor\NodeTraverser;

final class OpenApiImportMigration implements NodeVisitor
{
    private const array MOVED = [
        'KaririCode\\OpenApi\\Model\\Info' => 'KaririCode\\OpenApi\\Core\\Model\\Info',
        'KaririCode\\OpenApi\\Writer\\JsonWriter' => 'KaririCode\\OpenApi\\Core\\Writer\\JsonWriter',
    ];

    /** @var array<int,array{old:string,new:string}> */
    private array $edits = [];

    /** @var list<string> */
    private array $review = [];

    private function __construct(private readonly string $source) {}

    /** @return array{code:string,edits:int,review:list<string>} */
    public static function plan(string $source): array
    {
        $parsed = new PhpParser()->parse($source);
        if ($parsed->ast === null || $parsed->diagnostics->errors() !== []) {
            return ['code' => $source, 'edits' => 0, 'review' => ['Parse errors: no edits planned.']];
        }
        $visitor = new self($source);
        new NodeTraverser()->addVisitor($visitor)->traverse($parsed->ast);
        if ($visitor->review !== []) {
            return ['code' => $source, 'edits' => 0, 'review' => array_values(array_unique($visitor->review))];
        }

        $output = $source;
        krsort($visitor->edits);
        foreach ($visitor->edits as $offset => $edit) {
            $output = substr_replace($output, $edit['new'], $offset, strlen($edit['old']));
        }

        return ['code' => $output, 'edits' => count($visitor->edits), 'review' => []];
    }

    #[\Override]
    public function enterNode(Node $node): ?Node
    {
        if ($node instanceof UseGroupNode) {
            foreach ($node->uses() as $import) {
                if ($this->moved($import->name()) !== null) {
                    $this->review[] = 'Grouped OpenAPI import: review the whole file.';
                }
            }
        }
        if ($node instanceof UseNode && $node->type() === 'class' && $this->review === []) {
            $mapped = $this->moved($node->name());
            if ($mapped !== null) {
                $this->capture($node, $node->name(), $mapped);
            }
        }
        if ($node instanceof NewNode) {
            $receiver = $node->class_();
            if ($receiver instanceof VariableNode) {
                $this->review[] = 'Dynamic constructor: review the whole file.';
            }
            if ($receiver instanceof NameNode) {
                $span = $receiver->span();
                $literal = substr($this->source, $span->startOffset, $span->endOffset - $span->startOffset);
                if (str_starts_with($literal, '\\') && ($mapped = $this->moved($literal)) !== null) {
                    $this->capture($receiver, $literal, '\\' . $mapped);
                }
            }
        }
        return null;
    }

    #[\Override]
    public function leaveNode(Node $node): ?Node
    {
        return null;
    }

    private function moved(string $name): ?string
    {
        $name = ltrim($name, '\\');
        foreach (self::MOVED as $old => $new) {
            if (strcasecmp($name, $old) === 0) {
                return $new;
            }
        }

        return null;
    }

    private function capture(Node $node, string $name, string $replacement): void
    {
        $span = $node->span();
        $slice = substr($this->source, $span->startOffset, $span->endOffset - $span->startOffset);
        foreach (PhpToken::tokenize('<?php ' . $slice) as $token) {
            if (!in_array($token->id, [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)
                || strcasecmp(ltrim($token->text, '\\'), ltrim($name, '\\')) !== 0) {
                continue;
            }
            $offset = $span->startOffset + $token->pos - strlen('<?php ');
            $this->edits[$offset] = [
                'old' => $token->text,
                'new' => str_starts_with($token->text, '\\') ? '\\' . ltrim($replacement, '\\') : $replacement,
            ];

            return;
        }
        $this->review[] = 'No exact source token for a targeted name.';
    }
}

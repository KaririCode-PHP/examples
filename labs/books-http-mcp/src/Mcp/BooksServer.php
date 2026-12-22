<?php

declare(strict_types=1);

namespace BooksLab\Mcp;

use BooksLab\Application;
use BooksLab\BookAdded;
use BooksLab\BookCall;
use KaririCode\Contract\Security\Identity;
use KaririCode\Mcp\Core\ChangingTool;
use KaririCode\Mcp\Core\McpServer;
use KaririCode\Mcp\Core\ReadingTool;
use KaririCode\Mcp\Core\ToolRegistry;
use KaririCode\Mcp\Integration\Authorization\AuthorizerAuthority;
use KaririCode\Mcp\Integration\Authorization\Permission;
use KaririCode\Mcp\Integration\OpenApi\TypedObject;
use KaririCode\Mcp\ValueObject\Access;
use KaririCode\Mcp\ValueObject\Limits;
use KaririCode\Mcp\ValueObject\ServerInfo;
use KaririCode\Mcp\ValueObject\ToolInfo;
use KaririCode\RateLimiter\Core\Algorithm\TokenBucket;
use KaririCode\RateLimiter\Core\Policy\FixedQuota;
use KaririCode\RateLimiter\Core\RateLimiter;
use KaririCode\RateLimiter\Core\Store\InMemoryStore;
use KaririCode\RateLimiter\Core\SystemClock;
use KaririCode\RateLimiter\ValueObject\KeySecret;
use KaririCode\RateLimiter\ValueObject\Quota;
use Psr\Log\LoggerInterface;

/**
 * The MCP door: the two tools of the shop, for the one caller that the
 * deployment started this process for. The same policies as over HTTP decide
 * each call, and the list of tools too. The caller is found again at each
 * message, and the server ends when the shop has lost its connection.
 */
final readonly class BooksServer
{
    /** @param \Closure(): ?Identity $caller who the client is now */
    public static function of(Application $application, \Closure $caller, LoggerInterface $log): McpServer
    {
        return new McpServer(
            info: new ServerInfo(name: 'books', version: '1.0.0'),
            tools: new ToolRegistry(
                new ReadingTool(
                    new ToolInfo('read_shelf', 'Lists the books of the shop, with their numbers and prices in cents.'),
                    TypedObject::of(NoArguments::class),
                    TypedObject::of(Shelf::class),
                    new ReadShelfTool($application->books),
                ),
                new ChangingTool(
                    new ToolInfo('add_book', 'Adds one book to the shop.'),
                    TypedObject::of(NewBook::class),
                    TypedObject::of(BookAdded::class),
                    new AddBookTool($application->addBook),
                ),
            ),
            access: new Access($caller, new AuthorizerAuthority($application->authorizer, [
                'read_shelf' => new Permission(ShelfPolicy::READ, ShelfPolicy::RESOURCE),
                'add_book' => new Permission(BookCall::ACTION, 'book'),
            ]), self::rate()),
            log: $log,
            healthy: $application->isHealthy(...),
            limits: new Limits(callMilliseconds: 5_000, messageBytes: 65_536, resultBytes: 262_144),
        );
    }

    /** One process serves one caller, so its quota needs no store outside the process. */
    private static function rate(): RateLimiter
    {
        return new RateLimiter(
            name: 'books-mcp',
            algorithm: new TokenBucket(),
            quotas: new FixedQuota(Quota::perMinute(120, burst: 60)),
            store: new InMemoryStore(new SystemClock()),
            secret: new KeySecret(bin2hex(random_bytes(32))),
        );
    }
}

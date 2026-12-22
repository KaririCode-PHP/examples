<?php

declare(strict_types=1);

// Runs the questions of the README, on a database of its own: a temporary
// file of SQLite, or the empty database that BOOKS_DSN names.

use App\Auth\BookPolicy;
use BooksLab\AddBook;
use BooksLab\Application;
use BooksLab\BookAdded;
use BooksLab\Caller;
use BooksLab\Database;
use BooksLab\OperationRefused;
use KaririCode\Authenticator\Enum\AuthenticationScheme;
use KaririCode\Authenticator\Core\Identity\Identity;
use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Idempotency\Core\Store\PdoStore;
use KaririCode\Idempotency\ValueObject\IdempotencyKey;
use KaririCode\Serializer\Core\CanonicalJson;
use KaririCode\Serializer\Core\StrictJsonReader;
use Psr\Clock\ClockInterface;

require __DIR__ . '/vendor/autoload.php';

const KEY = '8e03978e-40d5-43e8-bc93-6894a57f9324';
const BOOK = '{"title": "Iracema", "price": 2500}';

function same(mixed $expected, mixed $observed, string $question): void
{
    if ($expected !== $observed) {
        throw new RuntimeException("{$question}\nexpected " . json_encode($expected, JSON_UNESCAPED_UNICODE) . "\nobserved " . json_encode($observed, JSON_UNESCAPED_UNICODE));
    }

    echo 'PASS ', $question, "\n";
}

$file = null;

if (getenv('BOOKS_DSN') === false) {
    $file = sys_get_temp_dir() . '/books-lab-' . bin2hex(random_bytes(6)) . '.sqlite';
    putenv('BOOKS_DSN=sqlite:' . $file);
}

$pdo = Database::connect();
Database::create($pdo);
$clients = require __DIR__ . '/config/clients.php';
$application = Application::create($pdo, $clients);
$factory = new HttpFactory();

/** @return array{int, mixed} the status, and the body or the detail of the problem */
$post = static function (string $body = BOOK, ?string $key = KEY, ?string $credential = 'crato-editor-demo-key', ?Application $on = null) use ($application, $factory): array {
    $request = $factory->createServerRequest('POST', 'http://127.0.0.1/books')->withBody($factory->createStream($body));
    $request = $credential === null ? $request : $request->withHeader('X-API-Key', $credential);
    $response = ($on ?? $application)->http->handle($key === null ? $request : $request->withHeader('Idempotency-Key', '"' . $key . '"'));
    $answer = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);

    return [$response->getStatusCode(), $answer['errors'][0]['code'] ?? $answer['detail'] ?? $answer];
};

/** @return list<string> the titles that the tenant of a key sees */
$titles = static function (string $credential) use ($application, $factory): array {
    $request = $factory->createServerRequest('GET', 'http://127.0.0.1/books')->withHeader('X-API-Key', $credential);

    return array_column(json_decode((string) $application->http->handle($request)->getBody(), true, flags: JSON_THROW_ON_ERROR), 'title');
};

$count = static fn(string $table): int => count($pdo->query("SELECT * FROM {$table}")->fetchAll());
$stored = static fn(): array => [$count('books'), $count(PdoStore::TABLE)];

/** Runs one request in another process and says how that process ended and what it answered. */
$elsewhere = static function (string $dies, string $key, string $body = BOOK): array {
    $process = proc_open([PHP_BINARY, __DIR__ . '/tests/request.php', $dies, 'crato-editor-demo-key', $key, $body], [1 => ['pipe', 'w'], 2 => STDERR], $pipes);

    return [$process, $pipes[1]];
};
$ended = static function (array $started): array {
    $answer = stream_get_contents($started[1]);

    while (($status = proc_get_status($started[0]))['running']) {
        usleep(1_000);
    }

    return [$status['signaled'] ? $status['termsig'] : 0, $answer];
};

try {
    $iracema = [201, ['id' => 1, 'title' => 'Iracema', 'price' => 2500]];

    echo "\nOnce for each key\n";
    same($iracema, $post(), 'an editor adds a book');
    same($iracema, $post(' {"price":2500,"title":"Iracema"} '), 'the same call again returns the same book, however its JSON is written');
    same([1, 1], $stored(), 'one book and one key are stored');
    same([409, 'This key belongs to another request. Send this one with a new key.'], $post('{"title": "Iracema", "price": 9900}'), 'the same key with another price is refused');
    same(400, $post(key: null)[0], 'a call without a key is refused');
    same([1, 1], $stored(), 'and none of them stored anything');

    echo "\nAuthority and tenant\n";
    same(401, $post(credential: null)[0], 'a caller without a credential is refused');
    same(403, $post(credential: 'crato-reader-demo-key')[0], 'a reader may not add, says the BookPolicy of 04-auth');
    same([422, 'unknown'], $post('{"title": "Iracema", "price": 2500, "tenant_id": "b81e5d4c-2a6f-4f0d-8c77-51d9e3a4c902"}', 'another-key-00001'), 'a tenant written in the arguments is refused, and not ignored');
    same([1, 1], $stored(), 'and nothing was stored');
    same(201, $post('{"title": "Vidas secas", "price": 3000}', credential: 'exu-editor-demo-key')[0], 'another tenant uses the same key for its own book');
    same([['Iracema'], ['Vidas Secas']], [$titles('crato-reader-demo-key'), $titles('exu-editor-demo-key')], 'and each tenant sees only its own');

    $revoked = Application::create($pdo, ['crato-editor' => [...$clients['crato-editor'], 'roles' => []]]);
    same(403, $post(on: $revoked)[0], 'a repeated call by an editor who lost the right gets no stored result');

    echo "\nArguments, closed and without coercion\n";
    same([422, 'type'], $post('{"title": "Iracema", "price": "2500"}', 'another-key-00002'), 'a price written as text is refused');
    same([422, 'unknown'], $post('{"title": "Iracema", "price": 2500, "prize": 1}', 'another-key-00002'), 'a misspelled name is refused');
    same(400, $post('{"title": "Iracema", "price": 1, "price": 2500}', 'another-key-00002')[0], 'a repeated name is refused');
    same(400, $post('{"title": "Iracema", "price": 25', 'another-key-00002')[0], 'a body that was cut is refused');
    same([2, 2], $stored(), 'and none of them stored anything');

    echo "\nThe same use case, without HTTP\n";
    $caller = Caller::of(new Identity(subject: 'crato-editor', scheme: AuthenticationScheme::ApiKey, roles: ['editor'], claims: [Caller::TENANT_CLAIM => $clients['crato-editor']['tenant']]));
    $arguments = StrictJsonReader::read(BOOK);
    same($iracema[1], (array) ($application->addBook)($caller, new IdempotencyKey(KEY), $arguments), 'another door with the same key returns the book that HTTP added');
    same([2, 2], $stored(), 'and adds none');

    echo "\nTime\n";
    $tenYearsLater = new class implements ClockInterface {
        public function now(): DateTimeImmutable
        {
            return new DateTimeImmutable('+10 years');
        }
    };
    $later = Application::create($pdo, $clients, new PdoStore($pdo, clock: $tenYearsLater));
    same([409, 'The request of this key already ran, and its result is no longer kept. It does not run again.'], $post(on: $later), 'ten years later the result is gone, and the same call still does not run again');
    same([2, 2], $stored(), 'and no book was added');

    echo "\nA process that dies\n";
    same([[SIGKILL, ''], [2, 2]], [$ended($elsewhere('before-commit', 'killed-key-00001')), $stored()], 'killed before the commit: no answer, no book and no key');
    same([0, '201 {"id":'], [($first = $ended($elsewhere('never', 'killed-key-00001')))[0], substr($first[1], 0, 10)], 'the same call then runs for the first time');
    same([[SIGKILL, ''], [4, 4]], [$ended($elsewhere('after-commit', 'killed-key-00002')), $stored()], 'killed after the commit: no answer, but the book, the key and the result are there');
    same([0, 201, [4, 4]], [($again = $ended($elsewhere('never', 'killed-key-00002')))[0], (int) $again[1], $stored()], 'the same call returns that result, and adds no other book');

    echo "\nMany at once\n";
    $race = array_map(static fn(): array => $elsewhere('never', 'raced-key-000001'), range(1, 8));
    $answers = array_values(array_unique(array_map(static fn(array $started): string => $ended($started)[1], $race)));
    same([1, 201, [5, 5]], [count($answers), (int) $answers[0], $stored()], 'eight processes send one call: one book, and eight equal answers');

    echo "\nAn outcome that nobody knows\n";
    $pdo->beginTransaction();
    $cut = $application->idempotency->begin(new IdempotencyKey('unknown-key-0001'), hash('sha256', CanonicalJson::of(['price' => 2500, 'title' => 'Iracema'])), scope: $caller->scope(AddBook::ACTION));
    $pdo->commit();
    same([409, OperationRefused::outcomeUnknown()->getMessage()], $post(key: 'unknown-key-0001'), 'a key that was committed without a result runs nothing');
    same(true, $application->idempotency->complete($cut, new BookAdded(id: 1, title: 'Iracema', price: 2500)->toJson()), 'the application finds out what happened and settles it');
    same($iracema, $post(key: 'unknown-key-0001'), 'and the same call gets the result');

    [$books, $keys] = $stored();
    echo "\nPASS books={$books} keys={$keys} policy=", new ReflectionClass(BookPolicy::class)->getFileName() === realpath(__DIR__ . '/../../04-auth/src/Auth/BookPolicy.php') ? '04-auth' : 'copy', "\n";
} finally {
    if ($file !== null) {
        unlink($file);
    }
}

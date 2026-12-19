<?php

declare(strict_types=1);

namespace App\Resource\Book;

/**
 * The book records of /books, kept in one JSON file.
 *
 * A starting point for development: each write rewrites the whole file,
 * and two processes that write at once can lose a change. Replace it with
 * kariricode/orm (kcli add orm) before production; BookResource
 * calls only the five public methods.
 */
final readonly class BookStore
{
    public function __construct(
        private string $file,
    ) {
    }

    public static function create(): self
    {
        return new self(\dirname(__DIR__, 3) . '/var/data/books.json');
    }

    /** @return array<int, array<string, mixed>> every record by id, oldest first */
    public function all(): array
    {
        return $this->load()['records'];
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->load()['records'][$id] ?? null;
    }

    /** @param array<string, mixed> $fields */
    public function add(array $fields): int
    {
        $data = $this->load();
        $data['records'][$data['next']] = $fields;
        $this->save($data['next'] + 1, $data['records']);

        return $data['next'];
    }

    /** @param array<string, mixed> $fields */
    public function replace(int $id, array $fields): void
    {
        $data = $this->load();
        $data['records'][$id] = $fields;
        $this->save($data['next'], $data['records']);
    }

    public function remove(int $id): void
    {
        $data = $this->load();
        unset($data['records'][$id]);
        $this->save($data['next'], $data['records']);
    }

    /** @return array{next: int, records: array<int, array<string, mixed>>} */
    private function load(): array
    {
        /** @var mixed $decoded */
        $decoded = is_file($this->file) ? json_decode((string) file_get_contents($this->file), true, 512, JSON_THROW_ON_ERROR) : [];
        $data = \is_array($decoded) ? $decoded : [];
        /** @var mixed $next */
        $next = $data['next'] ?? 1;
        /** @var mixed $entries */
        $entries = $data['records'] ?? null;
        $records = [];
        if (\is_array($entries)) {
            foreach (\array_keys($entries) as $id) {
                /** @var mixed $record */
                $record = $entries[$id];
                if (\is_int($id) && \is_array($record)) {
                    $records[$id] = self::fields($record);
                }
            }
        }

        return ['next' => \is_int($next) ? $next : 1, 'records' => $records];
    }

    /** @param array<int, array<string, mixed>> $records */
    private function save(int $next, array $records): void
    {
        if (! is_dir(\dirname($this->file))) {
            mkdir(\dirname($this->file), 0o775, true);
        }

        file_put_contents($this->file, json_encode(['next' => $next, 'records' => $records], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /**
     * @param array<mixed> $record
     *
     * @return array<string, mixed>
     */
    private static function fields(array $record): array
    {
        $fields = [];
        foreach (\array_keys($record) as $key) {
            if (\is_string($key)) {
                $fields += [$key => $record[$key]];
            }
        }

        return $fields;
    }
}

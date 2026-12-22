<?php

declare(strict_types=1);

namespace EcosystemLab;

/** Asks the servers of the lab over HTTP: what Mailpit received, what Tempo, Loki and Prometheus stored. */
final readonly class Peer
{
    /** @return array<array-key, mixed>|null null when there is no JSON answer yet */
    public static function json(string $url): ?array
    {
        $body = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 5]]));
        $answer = $body === false ? null : json_decode($body, true);

        return is_array($answer) ? $answer : null;
    }

    /**
     * Repeats a question until it has an answer: ingestion is asynchronous.
     *
     * @template T
     * @param \Closure(): (T|null) $question
     * @return T
     */
    public static function eventually(\Closure $question, string $what, float $seconds = 30.0): mixed
    {
        for ($end = microtime(true) + $seconds; microtime(true) < $end; usleep(250_000)) {
            if (($answer = $question()) !== null) {
                return $answer;
            }
        }

        throw new \RuntimeException("{$what}: nothing after {$seconds} s.");
    }
}

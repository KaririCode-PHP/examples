<?php

declare(strict_types=1);

/** Sequential worker. Destination names and capabilities come from trusted configuration. */
final class RemoteDispatch
{
    use TenantTransaction;

    public const int BUDGET_MS = 800;
    private const int RESERVE_MS = 30;

    private array $openUntil = [];
    private array $failures = [];
    private int $httpMicros = 0;

    public function httpMicros(): int
    {
        return $this->httpMicros;
    }

    public function __construct(private PDO $db, private array $destinations) {}

    private static function now(): int
    {
        return intdiv(hrtime(true), 1_000_000);
    }

    public function send(AuthorizedOrders $scope, string $event, string $destination): string
    {
        [$url, $safe] = $this->destinations[$destination] ?? throw new InvalidArgumentException('Unknown destination');
        $tenant = $scope->tenant;
        $key = [$tenant, $event, $destination];
        $claimed = $this->transaction($tenant, function () use ($key) {
            $q = $this->db->prepare("INSERT INTO dispatch(tenant,event_id,destination,state)
                VALUES (?,?,?,'sending') ON CONFLICT DO NOTHING");
            $q->execute($key);
            return $q->rowCount() === 1;
        });
        if (!$claimed) {
            return 'duplicate';
        }

        $deadline = self::now() + self::BUDGET_MS - self::RESERVE_MS;
        $limit = $safe === true ? 3 : 1;
        $reason = 'circuit_open';
        $attempt = 0;
        while ($attempt < $limit) {
            if (($this->openUntil[$destination] ?? 0) > self::now()) {
                $reason = 'circuit_open';
                break;
            }
            if (self::now() >= $deadline) {
                $reason = 'deadline';
                break;
            }
            $this->record($key, 'sending', 'reserved', ++$attempt);
            $remaining = $deadline - self::now();
            if ($remaining <= 0) {
                $reason = 'deadline';
                break;
            }
            [$status, $wait] = $this->post($url, $event, min(300, $remaining));
            $reason = $status === 0 ? 'transport' : "http_$status";
            if (!in_array($status, [0, 429, 502, 503, 504], true)) {
                $this->failures[$destination] = 0;
                if ($status >= 200 && $status < 300) {
                    return $this->record($key, 'sent', $reason, $attempt);
                }
                break;
            }
            $this->failures[$destination] = ($this->failures[$destination] ?? 0) + 1;
            if ($this->failures[$destination] >= 3) {
                $this->openUntil[$destination] = self::now() + 1000;
                break;
            }
            if ($attempt === $limit) {
                break;
            }
            $delay = max(40 * (2 ** ($attempt - 1)), $wait);
            if (self::now() + $delay >= $deadline) {
                $reason .= '_deadline';
                break;
            }
            usleep($delay * 1000);
        }
        return $this->record($key, 'dead', $reason, $attempt);
    }

    private function record(array $key, string $state, string $reason, int $attempt): string
    {
        $this->transaction($key[0], function () use ($key, $state, $reason, $attempt) {
            $q = $this->db->prepare("UPDATE dispatch SET state=?,reason=?,attempts=?,updated_at=now()
                WHERE tenant=? AND event_id=? AND destination=? AND state='sending'");
            $q->execute([$state, $reason, $attempt, ...$key]);
            if ($q->rowCount() !== 1) {
                throw new RuntimeException('Dispatch claim lost');
            }
        });
        return $state;
    }

    private function post(string $url, string $event, int $timeout): array
    {
        $curl = curl_init($url);
        $wait = 0;
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(['event'=>$event], JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Idempotency-Key: ' . $event],
            CURLOPT_TIMEOUT_MS => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_WRITEFUNCTION => static fn($handle, $data) => strlen($data),
            CURLOPT_HEADERFUNCTION => static function ($handle, $line) use (&$wait) {
                if (stripos($line, 'Retry-After:') === 0) {
                    $value = trim(substr($line, 12));
                    // Any positive whole second exceeds the complete budget.
                    $wait = $value === '0' ? 0 : 1000;
                }
                return strlen($line);
            },
        ]);
        $ok = curl_exec($curl);
        $this->httpMicros += curl_getinfo($curl, CURLINFO_TOTAL_TIME_T);
        return [$ok ? curl_getinfo($curl, CURLINFO_RESPONSE_CODE) : 0, $wait];
    }
}

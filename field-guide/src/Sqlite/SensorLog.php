<?php

declare(strict_types=1);

namespace FieldGuide\Sqlite;

use FieldGuide\Arfa\Decision;
use FieldGuide\Telemetry\{Checkpoint, Journal, Sample};
use PDO;

final readonly class SensorLog implements Journal
{
    public function __construct(private Database $db) {}

    public function append(string $device, Sample $sample): Decision
    {
        return $this->db->transaction($this->advance(...), $device, $sample);
    }

    private function advance(string $device, Sample $sample): Decision
    {
        $row = $this->db->query(
            'SELECT sequence, temperature, hot FROM checkpoints WHERE device = ?', $device,
        )->fetch(PDO::FETCH_ASSOC);
        $last = $row === false ? new Checkpoint()
            : new Checkpoint($row['sequence'], $row['temperature'], (bool) $row['hot']);
        $decision = $last->decide($sample);
        if ($decision->value === $last->sequence) {
            return $decision;
        }
        $this->db->query(
            <<<'SQL'
            INSERT INTO checkpoints (device, sequence, temperature, hot) VALUES (?, ?, ?, ?)
            ON CONFLICT(device) DO UPDATE SET
                sequence = excluded.sequence, temperature = excluded.temperature, hot = excluded.hot
            SQL,
            $device, $sample->reading->sequence, $sample->reading->tenthsC, (int) $sample->hot,
        );
        if ($decision->status === 'alert') {
            $this->db->query('INSERT INTO alerts (device, sequence) VALUES (?, ?)', $device, $decision->value);
        }
        return $decision;
    }
}

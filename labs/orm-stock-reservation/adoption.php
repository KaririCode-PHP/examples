<?php

declare(strict_types=1);

const ID = 'orm-stock-reservation';
const PROFILES = ['junior', 'mid', 'senior'];
const COMMAND = ['docker', 'compose', 'run', '--rm', '-T', 'app'];
const RESULT = "PASS stock=1 reservations=2 outbox=2\n";

[$script, $mode, $revision] = array_pad($argv, 3, '');
if (preg_match('/\A[0-9a-f]{40}\z/', $revision) !== 1) {
    fwrite(STDERR, "Pass the full commit SHA from git rev-parse HEAD.\n");
    exit(2);
}

if ($mode === 'scenario' && count($argv) === 3) {
    $record = [
        'version' => 1,
        'id' => ID,
        'revision' => $revision,
        'entry' => 'labs/orm-stock-reservation/README.md',
        'profiles' => [
            'junior' => [
                'Start from the entry guide only. Initialize the lab, make the first reservation and inspect the remaining stock.',
                'Record elapsed time, the first blocker and whether downloads were cold or cached.',
            ],
            'mid' => [
                'Repeat your reservation, inspect stock and explain why the replay did not decrement it. Predict the effect of changing the quantity under the same request key.',
                'Find the quantity rule. Explain one test you would add after changing it. Run the original verifier on an unmodified checkout.',
            ],
            'senior' => [
                'Locate the write, transaction boundary and outbox. Prove what remains after the forced rollback using the example.',
                'Separate the integrity claims this fixture proves from concurrency, multi-tenancy and delivery guarantees it does not test.',
            ],
        ],
        'check' => ['command' => COMMAND, 'exit' => 0, 'stdout' => RESULT],
    ];
} elseif ($mode === 'evidence' && count($argv) === 6 && in_array($argv[3], PROFILES, true)
    && preg_match('/\A(?:0|[1-9][0-9]{0,2})\z/', $argv[4]) === 1 && (int) $argv[4] <= 255
) {
    $stdout = file_get_contents($argv[5]);
    if ($stdout === false) {
        fwrite(STDERR, "Cannot read captured verifier stdout.\n");
        exit(2);
    }

    $record = [
        'version' => 1,
        'scenario' => ID,
        'revision' => $revision,
        'profile' => $argv[3],
        'run' => ['command' => COMMAND, 'exit' => (int) $argv[4], 'stdout' => $stdout],
    ];
} else {
    fwrite(STDERR, "Usage: php adoption.php scenario SHA | evidence SHA PROFILE EXIT STDOUT_FILE\n");
    exit(2);
}

echo json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";

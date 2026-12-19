<?php

declare(strict_types=1);

/**
 * Example 06 — All 32 Rules: Complete Coverage Smoke Test
 *
 * Demonstrates EVERY built-in rule with CORRECT parameters as confirmed
 * from the actual rule implementations. Each row checks the output against
 * the expected value (✓/✗), and the run ends by checking that every alias
 * the engine's registry holds was demonstrated; any failure exits with 1.
 *
 * ═══ PARAMETER REFERENCE (verified from source) ════════════════════════
 *
 * Every rule returns values of a type it does not handle, and values it
 * cannot convert without loss, unchanged. A parameter of the wrong type or
 * value throws InvalidRuleException (TRF_3405) whatever the input, and a
 * missing required one TRF_3404. A parameter name the rule does not read is
 * ignored, not refused: misspell 'keep_start' and the default applies.
 *
 * Brazilian:
 *   cpf_to_digits:    no params; 000.000.000-00 or 11 digits, else unchanged
 *   cnpj_to_digits:   no params; 00.000.000/0000-00 or 14 characters; letters
 *                     kept (alphanumeric CNPJ, IN RFB nº 2.229/2024)
 *   cep_to_digits:    no params; 00000-000 or 8 digits, else unchanged
 *   phone_format:     no params; 10 or 11 digits with spaces, dots, hyphens or
 *                     parentheses, optionally after "+55"
 *
 * Data:
 *   csv_to_array:     separator(,), enclosure("), header(bool, default true) — RFC 4180
 *   json_decode:      assoc(bool, default true), flags(JSON_BIGINT_AS_STRING), depth(512)
 *   json_encode:      flags(int, default JSON_UNESCAPED_UNICODE|SLASHES|PRESERVE_ZERO_FRACTION),
 *                     depth(512)
 *   array_to_key_value: key('id'), value('name') — input: list of objects
 *   implode:          separator(',')
 *
 * Date (strict parsing; every date rule also takes timezone('UTC')):
 *   age:              from('Y-m-d'), now(DateTimeInterface) — input format must match
 *   date_to_iso8601:  from('d/m/Y')
 *   date_to_timestamp: format('Y-m-d')  ← param is 'format' NOT 'from'
 *   relative_date:    from('Y-m-d H:i:s'), now(DateTimeInterface)
 *
 * Encoding:
 *   base64_encode, base64_decode: no params (decode accepts canonical Base64 only)
 *   hash:             algo('sha256')     ← param is 'algo' NOT 'algorithm'
 *
 * Numeric:
 *   currency_format:  prefix(''), suffix(''), dec_point('.'), thousands(','), decimals(2)
 *                     ← NO 'locale' or 'currency' params
 *   percentage:       decimals(2), dec_point('.'), thousands(','), suffix('%')
 *   ordinal, number_to_words: no params; integral numbers only
 *
 * String:
 *   camel_case, snake_case, kebab_case, pascal_case, reverse: no params
 *   mask:             char('*'), keep_start(3), keep_end(3)
 *   repeat:           times(2), separator('')
 *
 * Structure:
 *   flatten, unflatten:  separator('.')
 *   pluck:               field — required; a dotted path into each record
 *   group_by:            field — required; a dotted path into each record
 *   rename_keys:         map — required; non-empty associative array old→new
 *
 * Run: php examples/06-all-rules.php
 */

require_once __DIR__ . '/../vendor/autoload.php';

use KaririCode\Transformer\Core\TransformerEngine;

$engine = new TransformerEngine();

/** @var array<string, true> $covered the aliases demonstrated so far */
$covered = [];

/** @var list<string> $failures */
$failures = [];

function run(string $rule, mixed $input, array $params = []): mixed
{
    global $engine;
    $rules = $params !== [] ? [[$rule, $params]] : [$rule];

    return $engine->transform(['v' => $input], ['v' => $rules])->get('v');
}

function row(string $rule, mixed $input, mixed $expected, string $note = '', array $params = []): void
{
    global $covered, $failures;
    $result = run($rule, $input, $params);
    $covered[$rule] = true;
    $ok = $result === $expected;

    if (!$ok) {
        $failures[] = sprintf('%s: expected %s, got %s', $rule, var_export($expected, true), var_export($result, true));
    }

    $in = is_scalar($input) ? (string) $input : (string) json_encode($input, JSON_UNESCAPED_UNICODE);
    $out = is_scalar($result) ? (string) $result : (string) json_encode($result, JSON_UNESCAPED_UNICODE);
    $in = str_replace("\n", '\n', $in);
    $suffix = $note !== '' ? "  # $note" : '';
    printf("  %s %-20s │ %-28s → %s%s\n", $ok ? '✓' : '✗', $rule, mb_substr($in, 0, 28), mb_substr($out, 0, 48), $suffix);
}

// A fixed clock ('now') makes age and relative_date print the same every day
$now = new DateTimeImmutable('2026-11-28 12:00:00', new DateTimeZone('UTC'));
$b64 = (string) run('base64_encode', 'KaririCode');
$total = count($engine->registry->aliases());

echo "\n══════════════════════════════════════════════════════════════════════════\n";
$version = Composer\InstalledVersions::getPrettyVersion('kariricode/transformer');
printf("  kariricode/transformer %s — All %d Rules\n", $version, $total);
echo "══════════════════════════════════════════════════════════════════════════\n";
printf("    %-20s │ %-28s → Output\n", 'Rule', 'Input');
echo "  ──────────────────────────────────────────────────────────────────────\n";

// ── Brazilian (4) ─────────────────────────────────────────────────────────────
echo "  ─── Brazilian (4) ───────────────────────────────────────────────────\n";
row('cpf_to_digits',   '123.456.789-09',     '12345678909');
row('cnpj_to_digits',  '11.222.333/0001-81', '11222333000181');
row('cnpj_to_digits',  '12.ABC.345/01DE-35', '12ABC34501DE35', 'alphanumeric CNPJ');
row('cep_to_digits',   '60175-110',          '60175110', '"60.175-110" stays unchanged');
row('phone_format',    '88999998888',        '(88) 99999-8888');                    // 11 digits
row('phone_format',    '+55 85 3030-4040',   '(85) 3030-4040', '+55 accepted, 10 digits');

// ── Data (5) ──────────────────────────────────────────────────────────────────
echo "  ─── Data (5) ────────────────────────────────────────────────────────\n";
// csv_to_array: header=true (default) → the first row names the fields
row('csv_to_array',       "name,age\nAlice,30\nBob,25",
    [['name' => 'Alice', 'age' => '30'], ['name' => 'Bob', 'age' => '25']], 'header=true → assoc rows');
// array_to_key_value: list of objects → ['id' => 'name'] map
row('array_to_key_value', [['id' => 1, 'name' => 'Alice'], ['id' => 2, 'name' => 'Bob']],
    [1 => 'Alice', 2 => 'Bob'], 'key=id value=name', ['key' => 'id', 'value' => 'name']);
row('json_decode',        '{"name":"KaririCode","v":3}', ['name' => 'KaririCode', 'v' => 3]);
row('json_encode',        ['name' => 'KaririCode', 'v' => 3], '{"name":"KaririCode","v":3}');
row('implode',            ['red', 'green', 'blue'], 'red | green | blue', 'separator " | "', ['separator' => ' | ']);

// ── Date (4) ──────────────────────────────────────────────────────────────────
echo "  ─── Date (4) ────────────────────────────────────────────────────────\n";
// age: from='Y-m-d' (default); input must be Y-m-d
row('age',               '1990-06-20', 36, 'from=Y-m-d (default), now fixed', ['now' => $now]);
// date_to_iso8601: from='d/m/Y' (default); input must be d/m/Y, read in UTC
row('date_to_iso8601',   '15/01/2024', '2024-01-15T00:00:00+00:00', 'from=d/m/Y (default)');
row('date_to_iso8601',   '15/01/2024', '2024-01-15T00:00:00-03:00', 'timezone=America/Fortaleza',
    ['timezone' => 'America/Fortaleza']);
// date_to_timestamp: param is 'format' not 'from'; default 'Y-m-d'
row('date_to_timestamp', '2024-06-30', 1719705600, "param='format' (not 'from')");
// relative_date: from='Y-m-d H:i:s' (default)
row('relative_date',     '2026-11-28 09:00:00', '3 hours ago', 'from=Y-m-d H:i:s, now fixed', ['now' => $now]);

// ── Encoding (3) ──────────────────────────────────────────────────────────────
echo "  ─── Encoding (3) ────────────────────────────────────────────────────\n";
row('base64_encode', 'KaririCode', 'S2FyaXJpQ29kZQ==');
row('base64_decode', $b64, 'KaririCode');
row('hash',          'KaririCode', hash('sha256', 'KaririCode'), "param='algo' (NOT 'algorithm'), default sha256",
    ['algo' => 'sha256']);
// md5: 32 chars, sha1: 40 chars, sha256: 64 chars
printf("    md5  (%2d): %s\n", strlen((string) run('hash', 'KaririCode', ['algo' => 'md5'])),  run('hash', 'KaririCode', ['algo' => 'md5']));
printf("    sha1 (%2d): %s\n", strlen((string) run('hash', 'KaririCode', ['algo' => 'sha1'])), run('hash', 'KaririCode', ['algo' => 'sha1']));

// ── Numeric (4) ───────────────────────────────────────────────────────────────
echo "  ─── Numeric (4) ─────────────────────────────────────────────────────\n";
// currency_format: NO 'locale'/'currency' params; use prefix/suffix/dec_point/thousands
row('currency_format',  1990.50, 'R$ 1.990,50', 'BRL: prefix=R$, dec_point=, thousands=.',
    ['prefix' => 'R$ ', 'dec_point' => ',', 'thousands' => '.']);
row('currency_format',  1990.50, '$1,990.50', 'USD: prefix=$',
    ['prefix' => '$']);
row('currency_format',  1990.50, '1.990,50 €', 'EUR: suffix= €',
    ['dec_point' => ',', 'thousands' => '.', 'suffix' => ' €']);
row('percentage',       0.1575, '15.75%', 'decimals=2', ['decimals' => 2]);
row('ordinal',          21, '21st');
row('number_to_words',  42, 'forty-two');
row('number_to_words',  1234, 'one thousand two hundred and thirty-four', 'any int');

// ── String (7) ────────────────────────────────────────────────────────────────
echo "  ─── String (7) ──────────────────────────────────────────────────────\n";
row('camel_case',  'hello world from kariricode', 'helloWorldFromKariricode');
row('snake_case',  'Hello World From KaririCode', 'hello_world_from_kariri_code', 'splits at case changes');
row('kebab_case',  'Hello World From KaririCode', 'hello-world-from-kariri-code');
row('pascal_case', 'hello world from kariricode', 'HelloWorldFromKariricode');
row('mask',        'secret123', 'sec****23', 'keep_start=3, keep_end=2',
    ['char' => '*', 'keep_start' => 3, 'keep_end' => 2]);
row('reverse',     'KaririCode', 'edoCiriraK');
row('repeat',      'KC-', 'KC-KC-KC-KC-', 'times=4', ['times' => 4]);
row('repeat',      'KC', 'KC-KC-KC', 'times=3, separator=-', ['times' => 3, 'separator' => '-']);

// ── Structure (5) ─────────────────────────────────────────────────────────────
echo "  ─── Structure (5) ───────────────────────────────────────────────────\n";
row('flatten',     ['a' => ['b' => ['c' => 42]]], ['a.b.c' => 42],                      'separator=.', ['separator' => '.']);
row('unflatten',   ['a.b.c' => 42],                ['a' => ['b' => ['c' => 42]]],        'separator=.', ['separator' => '.']);
row('pluck',       [['name' => 'Alice'], ['name' => 'Bob']], ['Alice', 'Bob'],          'field=name',  ['field' => 'name']);
row('group_by',    [['t' => 'A', 'v' => 1], ['t' => 'B', 'v' => 2], ['t' => 'A', 'v' => 3]],
    ['A' => [['t' => 'A', 'v' => 1], ['t' => 'A', 'v' => 3]], 'B' => [['t' => 'B', 'v' => 2]]], 'field=t', ['field' => 't']);
row('rename_keys', ['old_key' => 'Alice'],         ['name' => 'Alice'],                  'map old→name', ['map' => ['old_key' => 'name']]);

// ── Coverage: every alias the registry holds was demonstrated ─────────────────
$missing = array_diff($engine->registry->aliases(), array_keys($covered));

echo "══════════════════════════════════════════════════════════════════════════\n";
if ($failures !== [] || $missing !== []) {
    foreach ($failures as $failure) {
        echo "  ✗ $failure\n";
    }
    if ($missing !== []) {
        echo '  ✗ not demonstrated: ' . implode(', ', $missing) . "\n";
    }
    echo "══════════════════════════════════════════════════════════════════════════\n\n";
    exit(1);
}
printf("  ✅ All %d rules executed correctly — kariricode/transformer %s\n", $total, $version);
echo "══════════════════════════════════════════════════════════════════════════\n\n";

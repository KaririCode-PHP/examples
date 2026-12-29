<?php

declare(strict_types=1);

/**
 * Example 06 — Complete Rule Coverage (All 33 Built-in Rules)
 *
 * Demonstrates in depth the 14 rules NOT covered by examples 01–05:
 *   String: normalize_line_endings, pad, replace, regex_replace, strip_non_printable
 *   Html:   html_encode, html_decode, url_encode
 *   Type:   to_bool, to_string, to_array
 *   Date:   timestamp_to_date
 *   Filter: alpha_only, alphanumeric_only
 *
 * then smoke-tests the 19 rules examples 01–05 cover in depth, so this script alone
 * runs all 33, and checks that list against the aliases the engine's registry holds.
 *
 * Combined with SanitizerEngine (no DTOs) to show all rules in action.
 *
 * !! PARAMETER REFERENCE (confirmed from rule implementations, kariricode/sanitizer 3.3):
 *
 *  normalize_line_endings : no params — \r\n and \r → \n
 *  pad                    : 'length' (int, REQUIRED), 'pad' (non-empty string, default ' '),
 *                           'side' ('right' default | 'left' | 'both') — counts UTF-8
 *                           characters; a longer string is left unchanged
 *  replace                : 'search' (non-empty string, required), 'replace' (string,
 *                           default '') — exact, case-sensitive string match
 *  regex_replace          : 'pattern' (PCRE with delimiters, required, must compile),
 *                           'replacement' (string, default '', $1 and \1 allowed)
 *  strip_non_printable    : no params — removes control chars (\x00–\x1F except tab, LF
 *                           and CR; \x7F; C1), zero-width space, BOM and the bidi marks,
 *                           overrides and isolates (Trojan Source); keeps the zero-width
 *                           joiner of emoji sequences
 *  html_encode            : 'flags' (int, default ENT_QUOTES|ENT_SUBSTITUTE|ENT_HTML5),
 *                           'encoding' (default 'UTF-8'), 'double_encode' (bool, default
 *                           true) — converts <>&"' to HTML entities
 *  html_decode            : 'flags', 'encoding' as html_encode — inverse: HTML entities →
 *                           characters; it can create markup, so never print it unencoded
 *  url_encode             : 'raw' (bool, default false) — urlencode() (space → '+'), or
 *                           rawurlencode() (space → '%20', RFC 3986) with raw: true
 *  to_bool                : no params — "1","true","yes","on" → true; "0","false","no","off",""
 *                           → false (case and surrounding spaces ignored); numbers → true
 *                           unless zero; any other string is left unchanged
 *  to_string              : no params — ints, floats, bools and Stringable → string; null,
 *                           arrays and other objects are left unchanged
 *  to_array               : no params — arrays unchanged, null → [], anything else → [value]
 *  timestamp_to_date      : 'format' (string, default 'Y-m-d H:i:s'), 'timezone' (identifier,
 *                           default 'UTC') — Unix seconds (int, float or numeric string)
 *  alpha_only             : no params — keeps letters of any script (\pL): "ç", "ã" stay
 *  alphanumeric_only      : no params — keeps letters and numbers of any script (\pL \pN)
 *
 *  Parameters are strict: a missing required one (pad without 'length'), one of the
 *  wrong type or one that the rule does not read throws InvalidRuleException with a
 *  SAN code, whatever the input.
 *
 * Run: php examples/06-all-rules-coverage.php
 */

require_once __DIR__ . '/../vendor/autoload.php';

use App\Support\Check;
use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;
use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;
use KaririCode\Sanitizer\Attribute\Sanitize;
use KaririCode\Sanitizer\Core\AttributeSanitizer;
use KaririCode\Sanitizer\Core\SanitizerEngine;
use KaririCode\Sanitizer\Exception\InvalidRuleException;
use KaririCode\Sanitizer\Exception\SanitizerCode;

$engine    = new SanitizerEngine();
$sanitizer = new AttributeSanitizer($engine, new ReflectionPropertyInspector(), new ReflectionChangeApplier());

// ── Helper ────────────────────────────────────────────────────────────────────

function s(string $in): string
{
    return mb_substr($in, 0, 60);
}

/** Prints a rule whose checks passed and records it for the coverage check at the end. */
function ok(string $rule, string $detail = ''): void
{
    covered($rule);
    echo rtrim(sprintf('  ✅ %-21s %s', $rule, $detail)) . PHP_EOL;
}

/**
 * Records a rule alias, when given, and returns every alias recorded so far.
 *
 * @return list<string>
 */
function covered(?string $rule = null): array
{
    static $rules = [];

    if ($rule !== null) {
        $rules[] = $rule;
    }

    return $rules;
}

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  STRING GROUP                                                            │
// └──────────────────────────────────────────────────────────────────────────┘

echo "═══ String Rules ═══" . PHP_EOL . PHP_EOL;

// ── normalize_line_endings ────────────────────────────────────────────────────
// Converts \r\n (Windows) and \r (old Mac) to \n (Unix)

$raw  = "Walmir\r\nSilva\rKaririCode\n";
$res  = $engine->sanitize(['text' => $raw], ['text' => ['normalize_line_endings']]);
$norm = $res->get('text');

echo "normalize_line_endings:" . PHP_EOL;
echo "  in  : " . json_encode($raw)  . PHP_EOL;
echo "  out : " . json_encode($norm) . PHP_EOL;
Check::that($norm === "Walmir\nSilva\nKaririCode\n", "\\r\\n and \\r should become \\n");
ok('normalize_line_endings');
echo PHP_EOL;

// ── pad ───────────────────────────────────────────────────────────────────────
// Pads to a fixed number of characters; 'length' is required

$cases = ['invoice' => '4521', 'banner' => 'PHP'];
$res   = $engine->sanitize($cases, [
    'invoice' => [['pad', ['length' => 8, 'pad' => '0', 'side' => 'left']]],
    'banner'  => [['pad', ['length' => 9, 'pad' => '*', 'side' => 'both']]],
]);
$out = $res->sanitized;

echo "pad:" . PHP_EOL;
foreach ($cases as $k => $v) {
    echo "  {$k} : '{$v}' → '{$out[$k]}'" . PHP_EOL;
}
Check::that($out['invoice'] === '00004521',  "invoice number should be zero-padded on the left");
Check::that($out['banner']  === '***PHP***', "banner should be padded on both sides");

try {
    $engine->sanitize(['code' => '7'], ['code' => ['pad']]);   // no 'length'
    Check::that(false, "pad without 'length' should throw");
} catch (InvalidRuleException $exception) {
    echo "  no length : " . $exception->getMessage() . PHP_EOL;
    Check::that($exception->errorCode === SanitizerCode::MissingRuleParameter, "a missing parameter is SAN_3304");
}
ok('pad');
echo PHP_EOL;

// ── replace ───────────────────────────────────────────────────────────────────
// Exact string replacement (no regex)

$raw = 'Hello World! This is KaririCode World!';
$res = $engine->sanitize(
    ['text' => $raw],
    ['text' => [['replace', ['search' => 'World', 'replace' => 'PHP']]]],
);
$out = $res->get('text');

echo "replace:" . PHP_EOL;
echo "  in  : '{$raw}'" . PHP_EOL;
echo "  out : '{$out}'" . PHP_EOL;
Check::that(!str_contains($out, 'World'), "'World' should be replaced");
Check::that($out === 'Hello PHP! This is KaririCode PHP!', "every occurrence should be replaced");
ok('replace');
echo PHP_EOL;

// ── regex_replace ─────────────────────────────────────────────────────────────
// Pattern-based replacement

$raw = 'walmir.silva+tag@kariricode.org';
$res = $engine->sanitize(
    ['email' => $raw],
    ['email' => [['regex_replace', ['pattern' => '/\+[^@]+/', 'replacement' => '']]]],
);
$out = $res->get('email');

echo "regex_replace (strip email plus alias):" . PHP_EOL;
echo "  in  : '{$raw}'" . PHP_EOL;
echo "  out : '{$out}'" . PHP_EOL;
Check::that($out === 'walmir.silva@kariricode.org', "plus alias should be stripped");
ok('regex_replace');
echo PHP_EOL;

// ── strip_non_printable ───────────────────────────────────────────────────────
// Removes control characters and invisible Unicode (zero-width, bidi overrides)

$cases = [
    'name' => "Walmir\x00\x01\x1F Silva\x7F",   // control chars from a copy-paste
    'file' => "invoice\u{202E}fdp.exe",         // a right-to-left override shows it as "invoiceexe.pdf"
];
$res = $engine->sanitize($cases, array_fill_keys(array_keys($cases), ['strip_non_printable']));
$out = $res->sanitized;

echo "strip_non_printable:" . PHP_EOL;
foreach ($cases as $k => $v) {
    echo "  {$k} : " . json_encode($v) . " → '{$out[$k]}'" . PHP_EOL;
}
Check::that($out['name'] === 'Walmir Silva',   "control chars should be stripped");
Check::that($out['file'] === 'invoicefdp.exe', "the bidi override should be stripped");
ok('strip_non_printable');
echo PHP_EOL;

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  HTML GROUP                                                               │
// └──────────────────────────────────────────────────────────────────────────┘

echo "═══ Html Rules ═══" . PHP_EOL . PHP_EOL;

// ── html_encode ───────────────────────────────────────────────────────────────
// Converts < > & " ' to HTML entities

$raw = '<script>alert("XSS & injection \'attack\'")</script>';
$res = $engine->sanitize(['html' => $raw], ['html' => ['html_encode']]);
$out = $res->get('html');

echo "html_encode:" . PHP_EOL;
echo "  in  : {$raw}" . PHP_EOL;
echo "  out : {$out}" . PHP_EOL;
Check::that(str_contains($out, '&lt;'),  "< should be encoded");
Check::that(str_contains($out, '&amp;'), "& should be encoded");
Check::that(!str_contains($out, '<'),    "no raw < should remain");
ok('html_encode');
echo PHP_EOL;

// ── html_decode ───────────────────────────────────────────────────────────────
// Converts HTML entities back to characters (inverse of html_encode)

$raw = '&lt;h1&gt;KaririCode &amp; PHP&lt;/h1&gt;';
$res = $engine->sanitize(['html' => $raw], ['html' => ['html_decode']]);
$out = $res->get('html');

echo "html_decode:" . PHP_EOL;
echo "  in  : {$raw}" . PHP_EOL;
echo "  out : {$out}" . PHP_EOL;
Check::that($out === '<h1>KaririCode & PHP</h1>', "entities should be decoded");
ok('html_decode');
echo PHP_EOL;

// ── url_encode ────────────────────────────────────────────────────────────────
// Percent-encodes a string for use in a URL

$raw = 'name=Walmir Silva&lang=PHP 8.4+components';
$res = $engine->sanitize(['url' => $raw, 'segment' => 'Walmir Silva/PHP 8.4'], [
    'url'     => ['url_encode'],                      // urlencode(): space → '+'
    'segment' => [['url_encode', ['raw' => true]]],   // rawurlencode(): space → '%20'
]);
$out = $res->sanitized;

echo "url_encode:" . PHP_EOL;
echo "  in  : '{$raw}'" . PHP_EOL;
echo "  out : '{$out['url']}'" . PHP_EOL;
echo "  raw : 'Walmir Silva/PHP 8.4' → '{$out['segment']}'" . PHP_EOL;
Check::that(str_contains($out['url'], '%'),    "should be percent-encoded");
Check::that(!str_contains($out['url'], ' '),   "spaces should be encoded");
Check::that($out['segment'] === 'Walmir%20Silva%2FPHP%208.4', "raw: spaces become %20");
ok('url_encode');
echo PHP_EOL;

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  TYPE GROUP                                                               │
// └──────────────────────────────────────────────────────────────────────────┘

echo "═══ Type Rules ═══" . PHP_EOL . PHP_EOL;

// ── to_bool ───────────────────────────────────────────────────────────────────
// Converts "1"/"true"/"yes"/"on" to true and "0"/"false"/"no"/"off"/"" to false;
// any other string is left for the validator to reject

$cases = ['active' => '1', 'newsletter' => 'true', 'terms' => 'yes', 'spam' => '0', 'beta' => 'maybe'];
$res   = $engine->sanitize(
    $cases,
    array_fill_keys(array_keys($cases), ['to_bool']),
);
$out = $res->sanitized;

echo "to_bool:" . PHP_EOL;
foreach ($cases as $k => $v) {
    echo "  '{$v}' → " . var_export($out[$k], true) . PHP_EOL;
}
Check::that($out['active']     === true,    "'1' should be true");
Check::that($out['newsletter'] === true,    "'true' should be true");
Check::that($out['terms']      === true,    "'yes' should be true");
Check::that($out['spam']       === false,   "'0' should be false");
Check::that($out['beta']       === 'maybe', "'maybe' should be left unchanged");
ok('to_bool');
echo PHP_EOL;

// ── to_string ─────────────────────────────────────────────────────────────────
// Casts scalars to string; null is left unchanged

$cases = ['num' => 42, 'flt' => 3.14, 'bool' => true, 'nil' => null];
$res   = $engine->sanitize(
    $cases,
    array_fill_keys(array_keys($cases), ['to_string']),
);
$out = $res->sanitized;

echo "to_string:" . PHP_EOL;
foreach ($out as $k => $v) {
    echo "  {$k} : " . var_export($v, true) . " (" . gettype($v) . ")" . PHP_EOL;
}
Check::that($out['num']  === '42',   "int should become string");
Check::that($out['flt']  === '3.14', "float should become string");
Check::that($out['bool'] === '1',    "bool should become string");
Check::that($out['nil']  === null,   "null should stay null");
ok('to_string');
echo PHP_EOL;

// ── to_array ──────────────────────────────────────────────────────────────────
// Wraps a non-array value into an array; leaves arrays untouched; null → []

$cases = ['single' => 'PHP', 'multi' => ['PHP', 'Go'], 'none' => null];
$res   = $engine->sanitize(
    $cases,
    array_fill_keys(array_keys($cases), ['to_array']),
);
$out = $res->sanitized;

echo "to_array:" . PHP_EOL;
echo "  single → " . json_encode($out['single']) . PHP_EOL;
echo "  multi  → " . json_encode($out['multi'])  . PHP_EOL;
echo "  none   → " . json_encode($out['none'])   . PHP_EOL;
Check::that($out['single'] === ['PHP'],       "'PHP' should be wrapped in an array");
Check::that($out['multi']  === ['PHP', 'Go'], "array stays unchanged");
Check::that($out['none']   === [],            "null should become an empty array");
ok('to_array');
echo PHP_EOL;

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  DATE GROUP                                                               │
// └──────────────────────────────────────────────────────────────────────────┘

echo "═══ Date Rules ═══" . PHP_EOL . PHP_EOL;

// ── timestamp_to_date ────────────────────────────────────────────────────────
// Converts a Unix timestamp to a formatted date string

$cases = [
    'created_at' => '1741132800',  // 2025-03-05 UTC
    'updated_at' => time(),
];
$res = $engine->sanitize(
    $cases,
    array_fill_keys(array_keys($cases), [['timestamp_to_date', ['format' => 'Y-m-d']]]),
);
$out = $res->sanitized;

// The same instant in Crato, Ceará (UTC-3): 'timezone' takes any identifier
$local = $engine->sanitize(
    $cases,
    ['created_at' => [['timestamp_to_date', ['format' => 'Y-m-d H:i', 'timezone' => 'America/Fortaleza']]]],
)->get('created_at');

echo "timestamp_to_date:" . PHP_EOL;
echo "  created_at : {$out['created_at']}" . PHP_EOL;
echo "  updated_at : {$out['updated_at']}" . PHP_EOL;
echo "  created_at in America/Fortaleza : {$local}" . PHP_EOL;
Check::that($out['created_at'] === '2025-03-05',                           "should be Y-m-d, in UTC by default");
Check::that($out['updated_at'] === gmdate('Y-m-d', $cases['updated_at']), "an int timestamp converts too");
Check::that($local             === '2025-03-04 21:00',                     "timezone should shift the local time");
ok('timestamp_to_date');
echo PHP_EOL;

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  FILTER GROUP                                                             │
// └──────────────────────────────────────────────────────────────────────────┘

echo "═══ Filter Rules ═══" . PHP_EOL . PHP_EOL;

// ── alpha_only ────────────────────────────────────────────────────────────────
// Removes everything except letters, of any script (accents stay)

$cases = [
    'first_name' => 'Walmir123!@#',
    'last_name'  => 'Silva 2024 & KaririCode',
    'city'       => 'Juazeiro do Norte, Ceará!',
];
$expected = ['first_name' => 'Walmir', 'last_name' => 'SilvaKaririCode', 'city' => 'JuazeirodoNorteCeará'];
$res = $engine->sanitize(
    $cases,
    array_fill_keys(array_keys($cases), ['alpha_only']),
);
$out = $res->sanitized;

echo "alpha_only:" . PHP_EOL;
foreach ($cases as $k => $v) {
    echo "  '{$v}' → '{$out[$k]}'" . PHP_EOL;
    Check::that($out[$k] === $expected[$k], "result should keep the letters only");
}
ok('alpha_only');
echo PHP_EOL;

// ── alphanumeric_only ─────────────────────────────────────────────────────────
// Removes everything except letters and numbers, of any script

$cases = [
    'username' => 'walmir.silva_2024!',
    'code'     => 'ABC-123 #special',
    'unit'     => 'Ação 5-B',
];
$expected = ['username' => 'walmirsilva2024', 'code' => 'ABC123special', 'unit' => 'Ação5B'];
$res = $engine->sanitize(
    $cases,
    array_fill_keys(array_keys($cases), ['alphanumeric_only']),
);
$out = $res->sanitized;

echo "alphanumeric_only:" . PHP_EOL;
foreach ($cases as $k => $v) {
    echo "  '{$v}' → '{$out[$k]}'" . PHP_EOL;
    Check::that($out[$k] === $expected[$k], "result should keep letters and numbers only");
}
ok('alphanumeric_only');
echo PHP_EOL;

$inDepth = count(covered());

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  BONUS: Attribute-based DTO combining multiple new rules                  │
// └──────────────────────────────────────────────────────────────────────────┘

echo "═══ Bonus: Real DTO — Developer Profile ===" . PHP_EOL . PHP_EOL;

/**
 * A readonly DTO works: AttributeSanitizer never writes into the object it
 * receives — the PropertyChangeApplier builds a sanitized copy.
 */
final readonly class DeveloperProfileDto
{
    public function __construct(
        /** Strip non-printable bytes that may come from copy-paste */
        #[Sanitize('trim', 'strip_non_printable', 'capitalize')]
        public string $name,

        /** Normalize all line endings before storing */
        #[Sanitize('normalize_line_endings', 'normalize_whitespace', ['truncate', ['max' => 300]])]
        public string $bio,

        /** Strip email subaddress (plus alias) */
        #[Sanitize('trim', 'lower_case', ['regex_replace', ['pattern' => '/\+[^@]+/', 'replacement' => '']], 'email_filter')]
        public string $email,

        /** Replace legacy tokens in a template string */
        #[Sanitize(['replace', ['search' => '{YEAR}', 'replace' => '2025']])]
        public string $copyright,

        /** Accept "true"/"false"/"1"/"0" and normalise to boolean */
        #[Sanitize('to_bool')]
        public mixed $isPublic,

        /** Encode bio for safe HTML attribute embedding */
        #[Sanitize('html_encode')]
        public string $bioAttr,
    ) {}
}

$dto = new DeveloperProfileDto(
    name:      "  walmir\x00 silva\x1F  ",
    bio:       "PHP developer.\r\nLead at KaririCode.\r\n\r\nLoves clean   code.",
    email:     '  WALMIR+newsletter@KARIRICODE.ORG  ',
    copyright: '© Walmir Silva {YEAR}. All rights reserved.',
    isPublic:  'true',
    bioAttr:   'PHP developer <expert> & open-source "advocate"',
);

/** @var DeveloperProfileDto $clean */
$clean = $sanitizer->sanitize($dto)->object;   // the sanitized copy; $dto is untouched

echo "name      : '{$clean->name}'"      . PHP_EOL;
echo "bio       : '{$clean->bio}'"       . PHP_EOL;
echo "email     : '{$clean->email}'"     . PHP_EOL;
echo "copyright : '{$clean->copyright}'" . PHP_EOL;
echo "isPublic  : " . ($clean->isPublic ? 'true' : 'false') . PHP_EOL;
echo "bioAttr   : '{$clean->bioAttr}'"   . PHP_EOL;
echo PHP_EOL;

Check::that($clean->name      === 'Walmir Silva',                  "name clean + capitalized");
Check::that($clean->bio       === 'PHP developer. Lead at KaririCode. Loves clean code.', "bio: no CR, whitespace collapsed");
Check::that(!str_contains($clean->email, '+newsletter'),           "email: plus alias stripped");
Check::that($clean->email     === 'walmir@kariricode.org',         "email clean");
Check::that(str_contains($clean->copyright, '2025'),               "copyright: year replaced");
Check::that($clean->isPublic  === true,                            "isPublic: 'true' → true");
Check::that(str_contains($clean->bioAttr, '&lt;'),                 "bioAttr: < encoded");
Check::that(!str_contains($clean->bioAttr, '<'),                   "bioAttr: no raw <");
Check::that($dto->isPublic    === 'true',                          "the readonly original is untouched");

echo "✅ All DeveloperProfileDto assertions passed!" . PHP_EOL . PHP_EOL;

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  SMOKE TEST: the 19 rules examples 01–05 cover in depth                   │
// └──────────────────────────────────────────────────────────────────────────┘

echo "═══ Smoke Test: Rules Covered in Depth by Examples 01–05 ═══" . PHP_EOL . PHP_EOL;

// alias => [input, expected output, parameters]
$smoke = [
    'trim'                 => ['  KaririCode  ',                             'KaririCode',            []],
    'lower_case'           => ['KARIRICODE',                                 'kariricode',            []],
    'upper_case'           => ['kariricode',                                 'KARIRICODE',            []],
    'capitalize'           => ['walmir silva',                               'Walmir Silva',          []],
    'slug'                 => ['São Paulo & Crato!',                         'sao-paulo-crato',       []],
    'truncate'             => ['KaririCode Framework',                       'KaririC...',            ['max' => 10]],
    'normalize_whitespace' => ["PHP \t  8.4\n",                              'PHP 8.4',               []],
    'strip_tags'           => ['<b>PHP</b><script>x()</script>',             'PHP',                   []],
    'html_purify'          => ['&lt;script&gt;x()&lt;/script&gt;<p>PHP</p>', 'PHP',                   []],
    'to_int'               => ['42',                                         42,                      []],
    'to_float'             => ['29.9',                                       29.9,                    []],
    'clamp'                => [150,                                          99,                      ['min' => 1, 'max' => 99]],
    'round'                => [3.14159,                                      3.14,                    []],
    'normalize_date'       => ['28/11/2026',                                 '2026-11-28',            []],
    'digits_only'          => ['(88) 99999-0000',                            '88999990000',           []],
    'email_filter'         => [' Walmir@KaririCode.ORG ',                    'walmir@kariricode.org', []],
    'format_cpf'           => ['52998224725',                                '529.982.247-25',        []],
    'format_cnpj'          => ['12abc34501de35',                             '12.ABC.345/01DE-35',    []],
    'format_cep'           => ['63050210',                                   '63050-210',             []],
];

$json = static fn (mixed $value): string => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

foreach ($smoke as $rule => [$in, $expected, $parameters]) {
    $out = $engine->sanitize(['value' => $in], ['value' => [[$rule, $parameters]]])->get('value');
    Check::that($out === $expected, "{$rule}: {$json($in)} should become {$json($expected)}, got {$json($out)}");
    ok($rule, "{$json($in)} → {$json($out)}");
}
echo PHP_EOL;

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  COVERAGE: every alias in the engine's registry was exercised above      │
// └──────────────────────────────────────────────────────────────────────────┘

$registered = $engine->registry->aliases();
$exercised  = covered();
$missing    = array_diff($registered, $exercised);

Check::that($missing === [], 'rules never exercised: ' . implode(', ', $missing));
Check::that(array_diff($exercised, $registered) === [], 'every exercised alias is a registered rule');
Check::that(count(array_unique($exercised)) === count($registered), 'each registered rule exercised');

echo "═══════════════════════════════════════════════════════" . PHP_EOL;
printf(
    "✅ All %d new rules validated, %d smoke-tested — %d/%d rules covered!" . PHP_EOL,
    $inDepth,
    count($exercised) - $inDepth,
    count(array_unique($exercised)),
    count($registered),
);
echo "═══════════════════════════════════════════════════════" . PHP_EOL;

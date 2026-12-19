<?php

declare(strict_types=1);

/**
 * Example 01 — User Profile Normalization (AttributeTransformer)
 *
 * Real-world scenario: API receives raw user data from a form submission.
 * We declare transformation rules via #[Transform] attributes on a readonly
 * DTO, then call AttributeTransformer::transform(). The library reads the
 * attributes through a kariricode/contract PropertyInspector, runs each
 * field's rules in order, and writes the results into a COPY of the DTO
 * through a PropertyChangeApplier. The DTO passed in is never modified.
 *
 * Demonstrates:
 *   - Attribute-based pipeline (#[Transform] on a readonly DTO)
 *   - TransformedObject: ->object (the transformed copy) and ->result
 *   - String rules: camel_case, pascal_case, snake_case, kebab_case, mask
 *   - Brazilian rules: cpf_to_digits, phone_format
 *   - Date rules: age (default from: Y-m-d), date_to_iso8601 (from: d/m/Y)
 *   - TransformationResult: get(), wasTransformed(), transformedFields(),
 *     transformationCount(), and the $transformations record
 *     (FieldTransformation: field, ruleName, before, after)
 *
 * Run: php examples/01-user-profile.php
 */

require_once __DIR__ . '/../vendor/autoload.php';

use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;
use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;
use KaririCode\Transformer\Attribute\Transform;
use KaririCode\Transformer\Core\AttributeTransformer;
use KaririCode\Transformer\Core\TransformerEngine;

// ── Readonly DTO with #[Transform] attribute declarations ─────────────────────

final readonly class UserProfileDto
{
    public function __construct(
        /** "walmir silva" → "walmirSilva" */
        #[Transform('camel_case')]
        public string $username,

        /** "walmir silva" → "WalmirSilva" */
        #[Transform('pascal_case')]
        public string $displayName,

        /** "My Amazing Blog Post" → "my_amazing_blog_post" */
        #[Transform('snake_case')]
        public string $slug,

        /** "My Amazing Blog Post" → "my-amazing-blog-post" */
        #[Transform('kebab_case')]
        public string $urlSlug,

        /**
         * "123.456.789-09" → "12345678909"
         * (converts the shapes 000.000.000-00 and 00000000000; other text,
         * such as a CPF inside a sentence, comes back unchanged)
         */
        #[Transform('cpf_to_digits')]
        public string $cpf,

        /**
         * Phone format takes 10 or 11 digits, with spaces, dots, hyphens or
         * parentheses, optionally after "+55".
         * 10 → "(DD) XXXX-XXXX"   11 → "(DD) 9XXXX-XXXX"
         */
        #[Transform('phone_format')]
        public string $phone,

        /**
         * Age rule reads "Y-m-d" by default (param: from = 'Y-m-d') and
         * returns an int (whole years to now), so the property declares both
         * types. A date after now comes back unchanged.
         */
        #[Transform('age')]
        public string|int $age,

        /**
         * date_to_iso8601: the 'from' param (default 'd/m/Y') must match the
         * input's format; the text is read in 'timezone' (default 'UTC').
         * Here we pass "15/01/2024" → from = 'd/m/Y' (the default)
         */
        #[Transform('date_to_iso8601')]
        public string $createdAt,

        /**
         * mask: keeps 'keep_start' chars, replaces each middle char with
         * 'char', then keeps 'keep_end' chars (defaults 3, 3 and '*').
         * "secret123" with keep_start=3, keep_end=2 → "sec****23"
         */
        #[Transform(['mask', ['char' => '*', 'keep_start' => 3, 'keep_end' => 2]])]
        public string $passwordHint,
    ) {}
}

// ── Simulating dirty form input ───────────────────────────────────────────────

$dto = new UserProfileDto(
    username: 'walmir silva',
    displayName: 'walmir silva',
    slug: 'My Amazing Blog Post',
    urlSlug: 'My Amazing Blog Post',
    cpf: '123.456.789-09',
    phone: '88999998888',       // 11 digits ("+55 88 99999-8888" works too)
    age: '1990-03-15',          // Y-m-d — matches AgeRule default 'from'
    createdAt: '15/01/2024',    // d/m/Y — matches DateToIso8601Rule default 'from'
    passwordHint: 'secret123',
);

// ── Transform ────────────────────────────────────────────────────────────────

// The engine runs the rules, the inspector reads #[Transform], the applier
// writes the new values into a copy. kariricode/property-inspector implements
// both kariricode/contract ports.
$transformer = new AttributeTransformer(
    new TransformerEngine(),
    new ReflectionPropertyInspector(),
    new ReflectionChangeApplier(),
);
$transformed = $transformer->transform($dto);

/** @var UserProfileDto $profile */
$profile = $transformed->object;   // the transformed copy
$result = $transformed->result;    // the TransformationResult

// ── Inspect the transformed copy ─────────────────────────────────────────────

echo "\n═══ User Profile — Transformed DTO (a copy) ═════════════════════\n";
printf("  username     : %s\n", $profile->username);       // walmirSilva
printf("  displayName  : %s\n", $profile->displayName);    // WalmirSilva
printf("  slug         : %s\n", $profile->slug);            // my_amazing_blog_post
printf("  urlSlug      : %s\n", $profile->urlSlug);         // my-amazing-blog-post
printf("  cpf          : %s\n", $profile->cpf);             // 12345678909
printf("  phone        : %s\n", $profile->phone);           // (88) 99999-8888
printf("  age          : %d years\n", (int) $profile->age); // calculated age
printf("  createdAt    : %s\n", $profile->createdAt);       // 2024-01-15T00:00:00+00:00
printf("  passwordHint : %s\n", $profile->passwordHint);   // sec****23
printf("  original DTO : %s  (never modified)\n", $dto->username); // walmir silva

// ── Inspect the TransformationResult ─────────────────────────────────────────

echo "\n═══ TransformationResult inspection ════════════════════════════\n";
printf("  wasTransformed()        : %s\n", $result->wasTransformed() ? 'true' : 'false');
printf("  transformedFields()     : %s\n", implode(', ', $result->transformedFields()));
printf("  transformationCount()   : %d\n", $result->transformationCount());
printf("  result->get('username') : %s\n", $result->get('username'));
printf("  object === original DTO : %s  (a copy, because fields changed)\n", $profile === $dto ? 'true' : 'false');

echo "\n═══ Transformation log (ordered pipeline) ═══════════════════════\n";
foreach ($result->transformations as $t) {
    printf(
        "  [%-12s] %-23s %-22s  →  %s\n",
        $t->field,
        $t->ruleName,
        json_encode($t->before, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        json_encode($t->after, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    );
}
echo "═════════════════════════════════════════════════════════════════\n\n";

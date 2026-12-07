<?php

declare(strict_types=1);

/**
 * Example 02 — Blog Post / CMS Content Sanitization
 *
 * Real-world scenario: sanitizing user-generated HTML content (blog post title,
 * slug, excerpt and body) before storing to a CMS.
 *
 * !! PARAMETER REFERENCE (confirmed from implementations, kariricode/sanitizer 2.0):
 *
 *  trim          : 'characters' (string, default " \t\n\r\0\x0B") — strips both ends
 *  lower_case    : no params — converts to lowercase
 *  capitalize    : no params — capitalizes each word
 *  slug          : 'separator' (string, default '-') — lower-cases, transliterates Latin
 *                  accents (ã → a, ç → c), joins the runs of [a-z0-9] with the separator
 *  strip_tags    : 'allowed' (string '<p><b>' or list ['p', 'b'], default none)
 *                  — removes <script>/<style> WITH their content, then every tag except the
 *                    allowed ones, which keep their attributes (onclick included)
 *  html_purify   : no params ('allowed' is refused) — decodes entities FIRST, removes
 *                  <script>/<style> with their content, removes EVERY tag, trims
 *  normalize_whitespace: no params — collapses all whitespace sequences to single space
 *  truncate      : 'max' (int, default 255), 'suffix' (string, default '...')
 *                  — input over max is cut to exactly max characters, suffix included
 *
 *  strip_tags vs html_purify (both return TEXT, not safe HTML):
 *    strip_tags  → removes the tags as written; entity-encoded markup (&lt;script&gt;)
 *                  stays as entities (use for excerpts, search indexes)
 *    html_purify → decodes before it strips, so encoded markup cannot come back as a
 *                  tag (use for bodies stored as text)
 *    Encode either output where you print it (html_encode / htmlspecialchars). Rich text
 *    that must keep its markup needs an HTML sanitizer library (sanitizer ADR-005).
 *
 * Run: php examples/02-blog-post.php
 */

require_once __DIR__ . '/../vendor/autoload.php';

use App\Support\Check;
use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;
use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;
use KaririCode\Sanitizer\Attribute\Sanitize;
use KaririCode\Sanitizer\Core\AttributeSanitizer;
use KaririCode\Sanitizer\Core\SanitizerEngine;

// ── DTO ──────────────────────────────────────────────────────────────────────

final class BlogPostDto
{
    /**
     * trim → removes surrounding whitespace
     * truncate → max: 100 — title must fit in 100 chars
     */
    #[Sanitize('trim', ['truncate', ['max' => 100]])]
    public string $title = '';

    /**
     * trim → strips spaces
     * lower_case → forces lowercase before slugifying
     * slug → "PHP 8.4 New Features & Improvements!" → "php-8-4-new-features-improvements"
     *        (every run of other characters, "." and " & " included, becomes one dash)
     */
    #[Sanitize('trim', 'lower_case', 'slug')]
    public string $slug = '';

    /**
     * strip_tags → removes ALL HTML tags; output is plain text only
     * normalize_whitespace → collapses <br> remnants into single space
     * truncate → max: 200 — limit excerpt length
     */
    #[Sanitize('strip_tags', 'normalize_whitespace', ['truncate', ['max' => 200]])]
    public string $excerpt = '';

    /**
     * html_purify → turns the HTML into TEXT: decodes entities first, then removes
     *               <script>/<style> with their content and every other tag, so the
     *               encoded &lt;script&gt; payload cannot come back as markup.
     *               Tags are removed, not replaced by spaces: "</h1><p>" joins words.
     */
    #[Sanitize('html_purify')]
    public string $body = '';

    public function __construct(
        string $title,
        string $slug,
        string $excerpt,
        string $body,
    ) {
        $this->title   = $title;
        $this->slug    = $slug;
        $this->excerpt = $excerpt;
        $this->body    = $body;
    }
}

// ── Dirty input ───────────────────────────────────────────────────────────────

$dto = new BlogPostDto(
    title:   '  PHP 8.4 — New Features & Improvements!  ',
    slug:    '  PHP 8.4 New Features & Improvements!  ',
    excerpt: '<p>PHP <strong>8.4</strong> brings <em>property hooks</em>, asymmetric visibility, and much more!</p>',
    body:    '<h1>PHP 8.4</h1><p>Brings <strong>property hooks</strong>.</p><script>alert("XSS")</script>'
           . '&lt;script&gt;alert("encoded XSS")&lt;/script&gt;',
);

// ── Sanitize ─────────────────────────────────────────────────────────────────

$engine    = new SanitizerEngine();
$sanitizer = new AttributeSanitizer($engine, new ReflectionPropertyInspector(), new ReflectionChangeApplier());

/** @var BlogPostDto $clean */
$clean = $sanitizer->sanitize($dto)->object;   // the sanitized copy; $dto is untouched

// The same body through strip_tags, for contrast: the encoded payload survives as
// entities, which a later html_decode would turn back into a <script> tag.
$bodyViaStripTags = $engine->sanitize(['body' => $dto->body], ['body' => ['strip_tags']])->get('body');

// ── Print result ─────────────────────────────────────────────────────────────

echo "\n═══ Blog Post / CMS Content Sanitization ═══════════════════════\n";
printf("  title   : '%s'\n", $clean->title);    // trimmed, within 100 chars
printf("  slug    : '%s'\n", $clean->slug);     // 'php-8-4-new-features-improvements'
printf("  excerpt : '%s'\n", $clean->excerpt);  // plain text, no HTML tags
printf("  body    : '%s'\n", $clean->body);     // text — both scripts gone with their content
echo "─────────────────────────────────────────────────────────────────\n";
printf("  body via strip_tags : '%s'\n", $bodyViaStripTags);  // encoded payload kept as entities
echo "═════════════════════════════════════════════════════════════════\n";

Check::that($clean->title === 'PHP 8.4 — New Features & Improvements!', "title should be trimmed");
Check::that($clean->slug  === 'php-8-4-new-features-improvements',      "slug should be URL-safe");
Check::that(!str_contains($clean->slug, ' '),        "slug should have no spaces");
Check::that(!str_contains($clean->slug, '&'),        "slug should have no special chars");
Check::that(!str_contains($clean->excerpt, '<'),     "excerpt should have no HTML tags");
Check::that(!str_contains($clean->body, '<script>'), "body should have no <script> tags");
Check::that($clean->body  === 'PHP 8.4Brings property hooks.',          "body should be text, scripts removed with their content");
Check::that(str_contains($bodyViaStripTags, '&lt;script&gt;'),          "strip_tags should leave the encoded payload as entities");

echo "\n✅ All assertions passed!\n\n";

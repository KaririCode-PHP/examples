<?php

declare(strict_types=1);

namespace FieldGuide\Workspace;

use KaririCode\Sanitizer\Attribute\Sanitize;
use KaririCode\Transformer\Attribute\Transform;
use KaririCode\Validator\Attribute\Validate;

final readonly class Rename
{
    public function __construct(
        #[Validate(['range', ['min'=>1, 'max'=>1_000_000]])]
        public int $project,
        #[Validate(['range', ['min'=>1, 'max'=>2_147_483_647]])]
        public int $version,
        #[Sanitize('trim', 'normalize_whitespace')]
        #[Validate('required', ['pattern', ['pattern'=>'/\A[A-Za-z][A-Za-z0-9 ]{0,39}\z/']])]
        #[Transform('kebab_case')]
        public string $slug,
    ) {}
}

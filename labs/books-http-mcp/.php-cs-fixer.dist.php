<?php

declare(strict_types=1);

// PER Coding Style (Spec §25).
return (new PhpCsFixer\Config())
    ->setRiskyAllowed(false)
    ->setRules([
        '@PER-CS3x0' => true,
    ])
    ->setFinder(
        PhpCsFixer\Finder::create()
            ->in([__DIR__ . '/bin', __DIR__ . '/config', __DIR__ . '/public', __DIR__ . '/src', __DIR__ . '/tests']),
    );

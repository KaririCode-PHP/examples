<?php

declare(strict_types=1);

// No default: the application does not start until both keys are set.
return [
    'books' => [
        'editor_key' => '${BOOKS_EDITOR_KEY}',
        'admin_key' => '${BOOKS_ADMIN_KEY}',
    ],
];

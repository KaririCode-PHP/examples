<?php

declare(strict_types=1);

namespace Example;

use KaririCode\OpenApi\Document;
use KaririCode\OpenApi\Core\Model\Info as ApiInfo; // Keep aliases and comments.
use ThirdParty\KaririCode\OpenApi\Model\Info as Contact;

// Historical path: KaririCode\OpenApi\Model\Info
$label = 'KaririCode\OpenApi\Model\Info'; // Example shown to users, not a class lookup.
$document = new Document(new ApiInfo(title: 'Books API', version: '1.0.0'));

return new \KaririCode\OpenApi\Core\Writer\JsonWriter()->write($document);

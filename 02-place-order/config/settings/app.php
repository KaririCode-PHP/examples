<?php

declare(strict_types=1);

// The settings of the application. ${NAME:default} is the variable NAME, or
// the default when nothing sets it; ${NAME} alone must be set. int:, float:,
// bool: and csv: give the type. app.staging.php, beside this file, changes them
// in staging only, and so on for each environment.
return [
    'app' => [
        'name' => '${APP_NAME:02-place-order}',
    ],
];

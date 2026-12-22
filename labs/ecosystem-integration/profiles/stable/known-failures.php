<?php

declare(strict_types=1);

// What fails with the versions on Packagist, by the name of the check: a part of the
// failure, and the pull request that corrects it. bin/lab.php reports an entry that starts
// to pass or that fails with another message, so remove it after the release. An entry reads:
//
//     'the console reads "false" as false and refuses a setting of another type'
//         => ['console.debug as text', 'console 6.1.1 casts with (bool): console #15'],
//
// None is left since the releases of 2026-12-22.

return [];

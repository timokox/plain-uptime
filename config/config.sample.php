<?php

declare(strict_types=1);

// The installer normally writes config/config.php. This file explains the settings that can be
// changed there by hand; every entry is optional and the values below are the defaults.
// As long as config/config.php exists, the installer is locked.
//
// The installer also adds the name of the database file and two secrets ('database', 'app_key'
// and 'cron_token'). Leave them as they are.

return [
    // Show error details in the browser. Only for development, never on a public site.
    'debug' => false,

    // Language of the interface: 'de' or 'en'.
    'locale' => 'de',

    // true:  /monitors               (needs URL rewriting, e.g. Apache with mod_rewrite)
    // false: /index.php?r=/monitors  (works everywhere)
    'pretty_urls' => false,
];

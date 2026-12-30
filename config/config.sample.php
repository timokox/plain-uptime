<?php

declare(strict_types=1);

// Copy this file to config/config.php and adjust the values.
// Every entry is optional; the values below are the defaults.

return [
    // Show error details in the browser. Only for development, never on a public site.
    'debug' => false,

    // Language of the interface: 'de' or 'en'.
    'locale' => 'de',

    // true:  /monitors               (needs URL rewriting, e.g. Apache with mod_rewrite)
    // false: /index.php?r=/monitors  (works everywhere)
    'pretty_urls' => false,
];

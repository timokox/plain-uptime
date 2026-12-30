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

    // Addresses of reverse proxies in front of this website, such as ['192.0.2.10', '10.0.0.0/8'].
    // Failed logins are counted per visitor address. Behind a proxy that is not listed here, all
    // visitors share one. List only proxies that you or your host run: they can claim any address.
    'trusted_proxies' => [],

    // true: monitors may also check addresses that are not public, such as 127.0.0.1 or 192.168.0.10.
    // Leave this off on shared hosting: monitors could then reach internal services of the host.
    'allow_private_targets' => false,

    // How long one run of bin/cron.php may take. Less than the interval of the cron job.
    // Runs started by web address are limited to 25 seconds or less by themselves.
    'cron_seconds' => 50,

    // How many checks run at the same time.
    'parallel_checks' => 10,
];

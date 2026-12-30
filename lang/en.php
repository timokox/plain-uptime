<?php

declare(strict_types=1);

return [
    'meta' => [
        'lang' => 'en',
    ],
    'layout' => [
        'skip_to_content' => 'Skip to content',
    ],
    'home' => [
        'title' => 'It works',
        'intro' => 'The skeleton of :name is installed. It does not monitor anything yet; that follows in a later version.',
        'state_label' => 'State',
        'state_up' => 'Reachable',
        'version_label' => 'Version',
    ],
    'error' => [
        'code_label' => 'Error',
        'back_home' => 'Go to the start page',
        '404' => [
            'title' => 'Page not found',
            'text' => 'There is no page at this address. It may contain a typing error.',
        ],
        '405' => [
            'title' => 'Request not allowed',
            'text' => 'This address cannot be requested in this way.',
        ],
    ],
];

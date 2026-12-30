<?php

declare(strict_types=1);

return [
    'meta' => [
        'lang' => 'en',
    ],
    'layout' => [
        'skip_to_content' => 'Skip to content',
        'account' => 'Account',
        'log_out' => 'Log out',
    ],
    'form' => [
        'current_password' => 'Current password',
        'password' => 'New password',
        'password_hint' => 'At least 12 characters',
        'password_repeat' => 'Repeat new password',
        'error' => [
            'required' => 'Please fill in this field.',
            'password_short' => 'The password needs at least 12 characters.',
            'password_long' => 'The password is too long. The limit is 72 bytes; accented and special characters count more than once.',
            'password_characters' => 'The password contains characters that cannot be processed.',
            'password_repeat' => 'The two passwords do not match.',
            'language' => 'Please choose a language.',
            'timezone' => 'Please choose a time zone.',
        ],
    ],
    'login' => [
        'title' => 'Log in',
        'username' => 'User name',
        'password' => 'Password',
        'submit' => 'Log in',
        'failed' => 'The user name or password is wrong.',
        'locked' => 'Too many failed attempts. You can try again in :minutes min.',
        'captcha' => 'Or wait for the check below and enter your password again. Your browser solves the task by itself, which takes a few seconds.',
    ],
    'format' => [
        'date_time' => 'j M Y, H:i',
    ],
    'profile' => [
        'title' => 'Profile',
        'email' => 'E-mail',
        'local_time' => 'Local time',
        'settings_title' => 'Language and time zone',
        'language' => 'Language of the interface',
        'timezone' => 'Time zone',
        'save' => 'Save',
        'password_title' => 'Change password',
        'password_text' => 'This logs out all other browsers.',
        'change_password' => 'Change password',
        'saved' => [
            'settings' => 'Language and time zone have been saved.',
            'password' => 'The password has been changed. All other browsers have been logged out.',
        ],
        'error' => [
            'current_password' => 'This is not your current password.',
            'locked' => 'Too many failed attempts. Please try again in 15 minutes.',
        ],
    ],
    'update' => [
        'title' => 'Update the database',
        'text' => 'The uploaded files are newer than the database. All other pages are locked until it has been updated.',
        'pending_title' => 'Pending steps',
        'backup' => 'First back up the database file in storage/ and the file config/config.php, for example by FTP.',
        'submit' => 'Update now',
        'failed' => 'The update has failed. The faulty step has been undone completely. The reason is in the log file in storage/logs/.',
        'done_title' => 'The database is up to date',
        'done_text' => 'There is nothing to do.',
        'busy' => [
            'title' => 'Update already running',
            'text' => 'Another request is updating the database right now. Wait a moment, then open the start page.',
        ],
    ],
    'home' => [
        'title' => 'It works',
        'intro' => 'The skeleton of :name is installed. It does not monitor anything yet; that follows in a later version.',
        'state_label' => 'State',
        'state_up' => 'Reachable',
        'version_label' => 'Version',
    ],
    'install' => [
        'title' => 'Setup',
        'intro' => ':name creates a database and your administrator account.',
        'language_switch' => 'Language of this page',
        'blocked' => 'Setup is not possible yet. Please fix the errors marked below first.',
        'failed' => 'Setup failed and nothing was created. The reason is in the log file in storage/logs/.',
        'invalid' => 'Please check the marked fields. The password has to be entered again.',
        'checks_title' => 'Your hosting',
        'check_again' => 'Check again',
        'form_title' => 'Administrator account',
        'submit' => 'Install',
        'status' => [
            'ok' => 'OK',
            'warning' => 'Warning',
            'error' => 'Error',
        ],
        'field' => [
            'username' => 'User name',
            'username_hint' => '3 to 64 characters: unaccented letters, digits and . _ @ -',
            'email' => 'E-mail address',
            'password' => 'Password',
            'password_hint' => 'At least 12 characters',
            'password_repeat' => 'Repeat password',
            'language' => 'Language of the interface',
        ],
        'language' => [
            'de' => 'Deutsch',
            'en' => 'English',
        ],
        'error' => [
            'username' => 'This user name is too short, too long or contains characters other than those listed.',
            'email' => 'This is not a valid e-mail address.',
        ],
        'check' => [
            'php' => [
                'label' => 'PHP version',
                'ok' => 'PHP :version',
                'error' => 'This is PHP :version, but 8.4 or newer is required. Choose a newer version in the control panel of your host.',
            ],
            'extensions' => [
                'label' => 'PHP extensions',
                'ok' => 'All required extensions are enabled.',
                'error' => 'Missing: :names. Enable the extensions in the PHP settings of your host or ask its support.',
            ],
            'config_writable' => [
                'label' => 'Directory config/',
                'ok' => 'Writable',
                'error' => 'PHP cannot write here. Change the permissions of config/ with your FTP program or in the file manager of your host, usually to 755 or 775.',
            ],
            'storage_writable' => [
                'label' => 'Directory storage/',
                'ok' => 'Writable',
                'error' => 'PHP cannot write here. Change the permissions of storage/ with your FTP program or in the file manager of your host, usually to 755 or 775.',
            ],
            'storage_protected' => [
                'label' => 'Protection of the data',
                'ok' => 'storage/ cannot be reached from the internet.',
                'warning' => 'It could not be checked whether storage/ can be reached from the internet. Check it by hand before you continue; the installation guide explains how.',
                'error' => 'Files in storage/ can be downloaded from the internet, and so could the database. Point the web root of the domain to the directory public/. If that is not possible, upload all files named .htaccess and ask your host whether they are supported.',
            ],
            'outgoing' => [
                'label' => 'Outgoing connections',
                'ok' => ':address was requested as a test and answered.',
                'warning' => ':address was requested as a test and did not answer. Monitoring needs outgoing connections. Ask your host whether they are blocked for PHP.',
            ],
            'pretty_urls' => [
                'label' => 'Short addresses',
                'ok' => 'Addresses without index.php work and will be used.',
                'fallback' => 'Addresses contain index.php because the server does not support short ones. This is not a disadvantage.',
            ],
        ],
        'done' => [
            'title' => 'Installation complete',
            'text' => ':name is set up and the installer is now locked.',
            'cron_title' => 'Cron job for later',
            'cron_not_yet' => 'Please do not set this up yet: the monitoring scripts follow in a later version.',
            'cron_intro' => 'Monitoring will then need one of these two ways, run every minute.',
            'cron_command' => 'As a command',
            'cron_command_hint' => 'The path to PHP differs between hosts, for example /usr/bin/php8.4. Your host names it in its help on cron jobs.',
            'cron_url' => 'As a web address, if your host does not allow commands',
            'cron_url_hint' => 'The address contains a secret token, so do not share it. You can also find it as cron_token in config/config.php.',
            'continue' => 'Go to the start page',
        ],
        'locked' => [
            'title' => 'Already installed',
            'text' => 'The installer is locked because config/config.php exists. The installation guide explains how to install again.',
        ],
        'busy' => [
            'title' => 'Installation already running',
            'text' => 'Another request is setting up the application right now. Wait a moment, then open the start page.',
        ],
    ],
    'error' => [
        'code_label' => 'Error',
        'back_home' => 'Go to the start page',
        '403' => [
            'title' => 'Request rejected',
            'text' => 'The form has expired or your browser blocks cookies. Go back, reload the page and send the form again.',
        ],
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

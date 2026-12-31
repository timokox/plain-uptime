# Plain Uptime

Self-hosted uptime monitoring for ordinary shared web hosting. It is written in plain PHP with SQLite and needs no Docker, no Composer and no build step.

## Status

Early development. A browser installer sets up the database and the administrator account, every page except the public status pages needs a login, optionally with a second factor, and the interface is available in German and English. Monitors for websites, texts on a page, TLS certificates, TCP ports and DNS records are checked by a cron job, scripts can report by calling an address (heartbeat), and confirmed failures are recorded as outages with their duration and cause. Outages, recoveries and certificates that expire soon are reported by e-mail, Telegram, Discord, Slack, ntfy or webhook. Public status pages show the state and 90 days of uptime without revealing addresses or causes, with optional messages, password, colour and logo. During maintenance windows, single or repeated, outages send no message and do not count towards the uptime. Monitors can be exported and imported as JSON. Do not rely on it as your only monitoring yet.

## Requirements

- PHP 8.4 or newer
- PHP extensions `pdo_sqlite`, `curl`, `openssl`, `mbstring`

## Installation

See [docs/installation.md](docs/installation.md) ([Deutsch](docs/installation.de.md)). For nginx, see [docs/nginx.md](docs/nginx.md).

## Local development

```bash
PHP_CLI_SERVER_WORKERS=4 php -S localhost:8080 -t public   # development server
php bin/cron.php                    # check all monitors that are due
php tests/run.php                   # tests
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8199 tests/fixtures/target.php   # target for the network tests
find . -name '*.php' -not -path './lib/*' -print0 | xargs -0 -n1 php -l   # syntax check
```

The development server needs several workers because the installer calls its own address.

## Directory overview

| Directory | Contents |
|---|---|
| `public/` | Web root: front controller and assets |
| `app/` | Application code (namespace `App\`) |
| `templates/` | PHP templates |
| `lang/` | German and English texts |
| `config/` | Configuration |
| `storage/` | Runtime data such as logs; must be writable |
| `migrations/` | Database migrations |
| `bin/` | Command line scripts |
| `lib/` | Third-party PHP code, with licences |
| `tests/` | Test runner and tests |
| `docs/` | Documentation |

## Security

Please report vulnerabilities privately, see [SECURITY.md](SECURITY.md).

## Licence

Copyright (C) 2026 Timo Kox

Plain Uptime is free software, licensed under the GNU General Public License, version 3 or (at your option) any later version (GPL-3.0-or-later). It comes without any warranty. See [LICENSE](LICENSE).

The login uses [ALTCHA](https://github.com/altcha-org/altcha) (MIT licence), included in `lib/` and `public/assets/vendor/`.

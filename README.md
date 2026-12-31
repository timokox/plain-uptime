# Plain Uptime

Self-hosted uptime monitoring for ordinary shared web hosting. It is written in plain PHP with SQLite and needs no Docker, no Composer and no build step.

## Features

A browser installer sets up the database and the administrator account, every page except the public status pages needs a login, optionally with a second factor, and the interface is available in German and English. Monitors for websites, texts on a page, TLS certificates, TCP ports and DNS records are checked by a cron job, scripts can report by calling an address (heartbeat), and confirmed failures are recorded as outages with their duration and cause. Outages, recoveries and certificates that expire soon are reported by e-mail, Telegram, Discord, Slack, ntfy or webhook. Public status pages show the state and 90 days of uptime without revealing addresses or causes, with optional messages, password, colour and logo. During maintenance windows, single or repeated, outages send no message and do not count towards the uptime. Monitors can be exported and imported as JSON.

## Requirements

- PHP 8.4 or newer
- PHP extensions `pdo_sqlite`, `curl`, `openssl`, `mbstring`

## Installation

Download the ZIP file of the latest [release](https://github.com/timokox/plain-uptime/releases), upload it by FTP, open the address in the browser and set up a cron job.

| | English | Deutsch |
|---|---|---|
| Installation, use and updates | [installation.md](docs/installation.md) | [installation.de.md](docs/installation.de.md) |
| Cron job at common hosts | [cron.md](docs/cron.md) | [cron.de.md](docs/cron.de.md) |
| Troubleshooting | [troubleshooting.md](docs/troubleshooting.md) | [troubleshooting.de.md](docs/troubleshooting.de.md) |
| nginx | [nginx.md](docs/nginx.md) | |

Changes between versions are listed in [CHANGELOG.md](CHANGELOG.md). Version 0.x is young: do not rely on it as your only monitoring yet. It cannot notice when your own host is down.

## Local development

The tests and the build script are only in the repository, not in the ZIP file.

```bash
PHP_CLI_SERVER_WORKERS=4 php -S localhost:8080 -t public   # development server
php bin/cron.php                    # check all monitors that are due
php tests/run.php                   # tests
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8199 tests/fixtures/target.php   # target for the network tests
find . -name '*.php' -not -path './lib/*' -print0 | xargs -0 -n1 php -l   # syntax check
```

To release a version, raise it in `config/app.php`, describe it in `CHANGELOG.md` and run `php bin/build-release.php`. The ZIP file is then in `build/`. This needs the PHP extension `zip`.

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

It includes PHPMailer, ALTCHA and uPlot, see [docs/licences.md](docs/licences.md).

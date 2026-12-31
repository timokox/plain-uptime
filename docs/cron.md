# Setting up the cron job

([Deutsch](cron.de.md))

The cron job starts the checks. Without it, nothing is monitored. It should run **every minute**; every 5 minutes also works if no monitor needs to be checked more often.

There are two ways. Both are ready to copy in Plain Uptime under “Settings”, “Cron job”:

| Way | When |
|---|---|
| **Command**, such as `php /path/to/plain-uptime/bin/cron.php` | Your host lets you enter commands. This is the better way: it has more time and does not depend on the web server. |
| **Web address**, such as `https://uptime.example.org/cron.php?token=…` | Your host only calls addresses, or an external service does it. |

The page shows the line with `* * * * *` in front. This means “every minute” and is only for hosts where you edit the crontab as text. If there are separate fields for the time, enter only what follows, and choose “every minute” or `*` in every field.

## Hosts

As of December 2026, according to the help pages of the hosts. Menus and plans change, so check with your host if something looks different.

| Host | Way | Notes |
|---|---|---|
| ALL-INKL | Web address | In the KAS under “Tools”, “Cronjobs”. Only addresses can be called. Not every plan includes cron jobs. |
| Hetzner (web hosting) | Command | Under “Cronjobs”. Choose the PHP version set in konsoleH (`/usr/bin/php`) as the interpreter and give the full path to `bin/cron.php`. Every minute is possible, but the job must then be set to run exclusively. |
| IONOS | External service | Cron jobs in the IONOS account run once a day at most, which is not enough. With SSH access you can enter the command in the crontab instead, with `/usr/bin/php8.4`; plain `/usr/bin/php` is a very old version. IONOS recommends intervals of at least 5 minutes there. |
| netcup (web hosting) | Command | In the customer control panel, open the web hosting and choose “Planned Task”, which leads to Plesk. See Plesk below. |
| STRATO | External service | Cron jobs only exist in some older plans, run once a day at most and can be hours late. |
| Hosts with Plesk | Both | “Scheduled Tasks”. “Run a PHP script” with the path to `bin/cron.php` and PHP 8.4 or newer, or “Fetch a URL” with the web address. |
| Hosts with cPanel | Command | “Cron Jobs”. The command `php` is often an older version than that of the website, so use for example `/usr/bin/ea-php84` followed by the path. |

## Without a cron job at your host

An external service can call the web address. Any service that calls an address every minute will do, as will a cron job on another computer that is always on:

```
* * * * * curl -fsS -m 60 "https://uptime.example.org/cron.php?token=…" >/dev/null
```

One free service is [cron-job.org](https://cron-job.org/). Create a job there with the web address and the interval “every minute”. It waits 30 seconds for an answer; a run started by web address ends after about 25 seconds. After more than 25 failures in a row it switches the job off, so look there if your monitoring has stopped.

The service learns the secret token. Whoever has it can start checks, but can neither read nor change anything. To replace it, enter another long, random value as `cron_token` in `config/config.php`, and then the new address at the service.

## Is it running?

“Settings”, “Cron job” shows the last run and the detected interval. If nothing appears after a few minutes, see [Troubleshooting](troubleshooting.md#the-cron-job-does-not-run).

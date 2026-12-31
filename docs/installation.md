# Installation

([Deutsch](installation.de.md))

You need about ten minutes, an FTP program and access to the control panel of your host. In short:

1. [Unpack the ZIP file and upload the folder](#1-upload)
2. [Point the domain at its folder `public/`](#2-set-the-web-root), if your host allows it
3. [Open the address and fill in the installer](#3-run-the-installer), right after the upload
4. [Open two addresses to test the protection](#4-check-the-protection)
5. [Set up the cron job](#5-set-up-the-cron-job)

If something does not work, see [Troubleshooting](troubleshooting.md).

## Requirements

- Web hosting with PHP 8.4 or newer
- PHP extensions `pdo_sqlite`, `curl`, `openssl`, `mbstring`
- Apache 2.4 (for nginx, see [nginx.md](nginx.md))

## 1. Upload

Download `plain-uptime-<version>.zip` from the [releases](https://github.com/timokox/plain-uptime/releases) and unpack it on your computer. Upload the folder `plain-uptime` by FTP, with everything in it. Choose a folder that no other website uses.

Make sure that hidden files named `.htaccess` are transferred as well; some FTP programs do not show them. PHP must be able to write to `config/` and `storage/`.

## 2. Set the web root

**Recommended:** point your domain or subdomain at the `public/` directory. Everything else is then outside the reach of the web.

**Alternative:** if you cannot change the web root, put the whole project folder inside it. The `.htaccess` files then redirect requests to `public/` and block the other directories. This relies on Apache 2.4 with `.htaccess` files enabled.

## 3. Run the installer

Open the address of your installation in the browser **immediately after the upload** and complete the installer. Until you have done so, **whoever opens the site first can create the administrator account**. Use an `https` address if you have one.

The installer asks for a username, an e-mail address, a password (at least 12 characters, at most 72 bytes) and the language (German or English).

### Checks

The page first checks your hosting. An error blocks the installation; a warning does not.

| Check | If it fails |
|---|---|
| PHP 8.4 or newer (error) | Select a newer PHP version in your hosting panel. |
| Extensions `pdo_sqlite`, `curl`, `openssl`, `mbstring` (error) | Enable the missing extension in your hosting panel or ask your hoster. |
| `config/` and `storage/` writable (error) | Change the permissions of the directory with your FTP program or hosting panel so that PHP can write to it. |
| Outgoing HTTPS (warning) | Ask your hoster whether PHP may open outgoing connections. Monitoring will need them. |
| `storage/` not reachable from outside (error) | The database could be downloaded by anyone. Point the web root at `public/`, or make sure that the `.htaccess` files were uploaded and are applied. |
| `storage/` could not be checked (warning) | Test it by hand before you submit the form, see below. |
| Checks at the same time (warning) | Your host blocks `curl_multi`. Monitors are checked one after the other, and with many monitors the time of one run may not be enough. Ask your host whether it can allow the function. |

To test outgoing HTTPS, the installer sends one request to `https://example.com`. It also calls its own address to test the protection of `storage/` and whether addresses work without `index.php`; the latter is set automatically.

**Testing `storage/` by hand:** upload a text file named `test.txt` to `storage/` and open `/storage/test.txt`, relative to the address of your installation. If that address ends in `/public`, also try it without `/public`. You must get 403 (access denied) or 404 (not found), never the content of the file. Delete the file afterwards.

### Result page

After a successful installation the page shows two ways to run the checks by cron: a command line and a web address containing a secret token. Set up one of them, see [step 5](#5-set-up-the-cron-job).

Once installed, the installer is locked and answers with 403.

## 4. Check the protection

Open these two addresses in your browser, relative to the address of your installation:

- `/config/config.php`
- `/app/bootstrap.php`

| Web root | Expected answer |
|---|---|
| Whole project folder | 403 (access denied) |
| `public/` | 403 or 404 (not found) |

Any other answer, including an empty page with status 200, means the files are not protected. Do not use the installation until this is fixed, for example by pointing the web root at `public/`.

## 5. Set up the cron job

Copy the command or the web address from the result page into the cron jobs of your host and let it run every minute. You will find both again later under “Settings”, “Cron job”. [Setting up the cron job](cron.md) describes it for common hosts, and what to do if your host has no cron jobs.

Then create your first monitor and, under “Settings”, “Notifications”, a channel for the messages. After a minute or two the overview shows the first result and no warning about the cron job.

## Login

Every page except public status pages needs a login. A session ends after 12 hours without a request, and after 7 days at the latest.

Failed logins are limited within 15 minutes: 5 for the same user name from the same address, and 20 from one address. A browser that has logged in before has its own counter. Once a lock applies, you can wait, or let the browser solve an ALTCHA check and enter your password again. The check needs JavaScript and HTTPS. It is part of the application; nothing is loaded from elsewhere.

Under your user name at the top you can change your user name, e-mail address and password, and set the language and the time zone. A new user name or address needs your current password. Changing the password logs out all other browsers.

### Two-factor login

Under “My account” you can set up two-factor login. Every login then needs a code from an authenticator app in addition to the password. Scan the QR code with the app or type in the key by hand, and confirm with a code and your password. The clocks of the phone and of the server have to be right.

After that, ten **recovery codes** are shown once. Each is good for one login in case the phone is missing. Keep them apart from the phone. On the same page you can create new ones, which makes the old ones invalid, or switch two-factor login off.

The link from “Forgotten your password?” by e-mail only changes the password, the code is still needed. If both the phone and the recovery codes are missing, use the way [without e-mail](#forgotten-password): it sets a new password and switches two-factor login off. The key of the app is encrypted with the `app_key` from `config/config.php`.

## Cron job

Without a cron job nothing is checked automatically. Both ways are ready to copy under “Settings”, “Cron job”; for the setup at common hosts, see [Setting up the cron job](cron.md). Run one of them **every minute**:

- **Command** (recommended): `php /path/to/plain-uptime/bin/cron.php`. The path to PHP differs between hosts. The command has to run as the same user as the website, because only that user can read the database. This is normally the case with shared hosting; on your own server, use the cron job of the web server user, not that of root.
- **Web address** with a token, if your host does not allow commands or an external service makes the call. A run then takes 25 seconds at most. Keep the address secret.

The same page shows the latest runs and the detected interval. If the cron job stops, or runs less often than a monitor is meant to be checked, a warning appears there and in the overview. Whatever does not fit into a run comes first in the next one. Nothing is checked while a database update is pending.

The application cannot notice its own failure: if your host is down, the cron job does not run either.

## Monitors

The overview shows current outages first, and below them all monitors with the last 24 hours in half hours. It refreshes itself every 30 seconds. “Create monitor” asks for what to check, and everything else has defaults. Monitors of the same group stand together. “Check now” runs a single check and shows the result, the response time and, if it failed, the cause. The method is under “Advanced settings”: for an ordinary website, keep GET. HEAD fetches only the headers, and POST sends an empty request.

The kind of check is chosen when a monitor is created and cannot be changed later:

- **Website**: any HTTP or HTTPS address. The status code decides.
- **Text on a page**: like a website, and a text has to be in the source of the page, or must not be. Only the first megabyte is searched.
- **TLS certificate**: whether the certificate of a server is trusted, belongs to the name and has not expired. Anything else is an outage. You get one warning for each certificate a chosen number of days before it expires. It works with every service that encrypts from the start, such as HTTPS, SMTPS and IMAPS, but not with STARTTLS.
- **Port**: whether a TCP port accepts connections. Nothing is sent. Many hosts block outgoing connections to ports other than 80 and 443; the check then always fails.
- **DNS**: whether a domain has the expected A, AAAA, CNAME, MX, NS or TXT records. Further records do no harm. DNS checks run one after another at the end of a run, because PHP cannot ask for several at once. They need the PHP function `dns_get_record`.
- **Heartbeat**: whether a script of yours, such as a backup, reports regularly. The page of the monitor shows an address that the script calls after each run, with GET, HEAD or POST and without a login. If no call comes within the interval and the tolerance, the next run of the cron job reports an outage at once, without confirmation. Monitoring starts with the first call, also after a pause. At most one call per interval is stored as a check. The answer is `OK`, or status 503 while the database is busy or needs an update; the script should then try again. Whoever knows the address can report in place of your script. It is stored unencrypted and may appear in the access log of your web server.

Credentials and header values are stored encrypted with the `app_key` from `config/config.php` and are not shown again. Without this key they are lost. Do not put secret tokens into the address: it is stored and shown unencrypted.

### Outages

A single failure is not an outage yet. If time allows, the check is repeated after a few seconds, and if that succeeds, the failure is forgotten. Otherwise the next check follows after one minute at most. Only when as many checks in a row have failed as set under “Confirmations” does the monitor count as down. With 1 confirmation this happens at once, without a repetition.

“Outages” lists all of them with start, end, duration and cause; the page of each monitor shows its own. The start is the time of the first failure, not of the confirmation. An outage also ends when you pause the monitor or change its address. “Check now” does not affect the state, unless the monitor is still waiting for its first check and the target is up.

### Uptime and stored data

The page of a monitor shows the response times, the outages and the uptime of the last 24 hours, 7, 30 or 90 days. Uptime is the share of successful checks, rounded down to two decimals. Periods begin with a full hour. Paused time does not count.

Single checks are kept for 14 days, which you can change under “Settings”, “Data retention”. Before they are deleted, the cron job sums them up per hour and per day (UTC). Hourly figures are kept for 90 days, daily figures and outages for good. With 50 monitors checked every minute, the database stays at about 60 MB.

### Export and import

Under “Settings”, “Export and import” you can download all monitors as a JSON file and read it into another installation. Results, outages, channels, maintenance windows and status pages are not included; for a complete copy, see [Backup](#backup).

The file contains **no credentials**: neither logins nor headers, and no heartbeat addresses either. The addresses that are checked can be read in it.

The import shows a preview first and only creates something once you confirm:

- The rules are the same as in the form. Invalid entries are shown with the reason and skipped.
- Existing monitors stay unchanged. A monitor counts as existing if the type, the name and the target are the same, for DNS also the type of record, and for a text on a page also the text and the condition.
- Monitors whose credentials or headers are missing are created paused. Enter them and resume the monitor.
- Heartbeats get a new address, which you have to enter in your script.
- New monitors use the channels that the form would preselect.

A file can be at most 1 MB in size and contain 500 monitors.

### Checking internal addresses

Addresses that are not public, such as `127.0.0.1` or `192.168.0.10`, are blocked, also as the target of a redirect. If you run the application on your own server and want to check internal services, add this to `config/config.php`:

```php
'allow_private_targets' => true,
```

Leave the protection on with shared hosting. Monitors could otherwise reach internal services of the host.

## Notifications

Under “Settings”, “Notifications” you set up channels. A channel sends one message when an outage is confirmed and one when the target is up again. New channels apply to all existing monitors and are preselected for new ones; both can be changed in the form. “Send test message” shows at once whether a channel works.

In the form of a monitor you can also switch on a **reminder during a lasting outage**, from every 15 minutes to every 24 hours, counted from the start of the outage. As long as an earlier message about the outage is still waiting to be sent, no further one is added.

Messages are sent at the end of a cron run, so a slow mail server does not hold up any checks. If sending fails, it is tried again after 1, 5, 15 and 60 minutes. After five failed attempts the message is listed on the page “Cron job”, where you can send it again. If a run is cut off at the very moment of sending, a message can arrive twice.

### E-mail

Enter the sender address and the SMTP server under “Mail settings”; they apply to all e-mail channels. Without a server, PHP's `mail()` function is used, whose messages end up as spam more often. The address of this installation is needed for the links in messages.

### Telegram, Discord, Slack and ntfy

Tokens, webhook addresses and ntfy topics are stored encrypted and not shown again.

| Service | What you need |
|---|---|
| Telegram | Create a bot with `@BotFather` and copy its token. Send the bot a message or add it to a group. The chat ID is then listed as `chat.id` in the answer from `https://api.telegram.org/bot<token>/getUpdates`. |
| Discord | Edit Channel → Integrations → Webhooks. Copy the webhook address. |
| Slack | A Slack app with “Incoming Webhooks” switched on. Copy the address for the channel you want. |
| ntfy | The address of the server, for example `https://ntfy.sh`, and a topic. On public servers, whoever knows the topic can read along, so choose a long, random name. An access token is only needed if the server asks for a login. |

### Your own texts

“Change texts” on the page of a channel changes the subject and text for outages, reminders, recoveries and certificates that expire soon. Empty fields use the standard text. Placeholders such as `:monitor` or `:duration` are replaced; the page lists them all.

### Webhook

Every message is a POST request with JSON. Any status from 200 to 299 counts as received; redirects are not followed.

```json
{
  "id": 42,
  "event": "monitor.down",
  "occurred_at": 1782900060,
  "subject": "Down: Shop",
  "text": "Shop is down. …",
  "url": "https://status.example.org/monitors/7",
  "monitor": {"id": 7, "name": "Shop", "target": "https://shop.example.org/"},
  "incident": {"id": 12, "started_at": 1782900000, "ended_at": null, "cause": "status", "detail": "HTTP 503"},
  "expires_at": null
}
```

`event` is `monitor.down`, `monitor.reminder`, `monitor.up`, `monitor.expiring` or `channel.test`. For a test, `id`, `monitor` and `incident` are `null`; for `monitor.expiring`, only `incident` is. `expires_at` is the end of the certificate and `null` for monitors that do not check one. Times are Unix seconds in UTC. A message that arrives twice has the same `id`.

With a signing key, the header `X-Signature-256` contains `sha256=` and the HMAC-SHA256 of the request body as a hexadecimal number. Calculate it over the unchanged body and compare the two in constant time, in PHP with `hash_equals()`.

## Maintenance windows

Under “Settings”, “Maintenance” you plan work: once (30 days at most), or repeated daily, weekly or monthly (24 hours at most). A window applies to single monitors and to groups. For a group, the monitors that belong to it at the time of the maintenance count. If you rename a group, choose the new name in the window as well.

During maintenance the checks go on, but outages send no message and do not count towards the uptime. An outage that lasts beyond the end is reported afterwards. A monitor that was down before stays down; if it recovers during the maintenance, you are told at once. A heartbeat that is missing during maintenance is excused. The next one has to come within the interval and the tolerance after the end, so for daily jobs an alarm can come about a day later.

Windows never work backwards: creating, changing and deleting them applies from the moment you save. The time of day belongs to the time zone of the window and stays the same when the clocks change.

## Status pages

Under “Settings”, “Status pages” you create public pages at `/status/<name>`. They show the overall state, 90 days of uptime for each monitor (days in UTC) and the outages of the last 30 days. Visitors need no login and no JavaScript, and there are no cookies unless the page has a password.

You choose the monitors, their order and a **public name** for each. Only this name is shown: addresses, causes of failures and the internal names of monitors never appear. Choose public names that do not give away anything either. New pages ask search engines not to list them; you can allow it in the form.

A day is yellow if at least one check failed, and red if less than 95 % of the checks succeeded. Paused monitors do not count towards the overall state. If the cron job has stopped, the page says that the state is unknown.

Pages are stored for 30 seconds in `storage/cache/`, so many visitors cause little load, and a new outage may appear up to a minute late because browsers keep the page for 30 seconds as well. The form also shows the code of a **badge**, a small picture with the overall state for your website.

**Maintenance:** During a maintenance window the page shows the services concerned as “Under maintenance”. If the announcement is switched on in the window, the period is shown as well, up to 7 days ahead. The name of the window never appears. To explain something, write a message.

**Messages:** On the page of a status page you can write messages, for example about a problem that the checks do not see, and add updates to them. As long as a message is open, the page does not say that everything is available. The stage “Resolved” closes it, and it stays visible for 30 more days. Published texts cannot be edited, only deleted together with the whole message.

**Password:** With a password the page asks for it once and then sets a cookie that lasts for 7 days; a new password makes it invalid. After 10 wrong attempts from one address within 15 minutes, further ones are refused. Title, colour and logo are visible without the password. Such pages have no badge and are never listed by search engines.

**Colour and logo:** The colour is used for the head of the page. The logo can be a PNG, JPEG or WebP file with up to 512 KB and 2000 × 2000 pixels; SVG is not possible, because it can contain scripts. Details stored in the file, such as where a photo was taken, are not removed.

## System

“Settings”, “System” shows the versions of the application, PHP and its libraries, the size of the database and the last lines of the log in `storage/logs/`. “Check the hosting” repeats the most important checks of the installer, for example after a move or a change of the web root. This calls your website and `https://example.com`.

The log can contain paths and addresses of your installation. Read through it before you pass it on. Logs are deleted after three months.

## Behind a proxy

If a reverse proxy or a CDN sits in front of your website, all visitors may appear to have the same address and then share one limit. In that case, add the addresses of the proxy to `config/config.php`, for example:

```php
'trusted_proxies' => ['192.0.2.10', '10.0.0.0/8'],
```

List only proxies that you or your host run. Anyone connecting from a listed address can claim any visitor address and so get around the limits.

## Forgotten password

On the login page, choose “Forgotten your password?”.

**By e-mail:** If the mail settings are filled in, enter the e-mail address of your account. The cron job then sends a link. It is valid for 60 minutes and only once, and it stops working as soon as the password changes. The page does not reveal whether there is an account with that address. There can be 3 requests in 15 minutes per e-mail address, and 5 from one network.

**Without e-mail:** This always works and sets a new password for the administrator. Two-factor login is switched off in the process. This way appears by itself if the mail settings are missing or a database update is pending.

1. Open the address `/recover`, or `index.php?r=/recover` if the addresses of your installation contain `index.php`.
2. Create a file with the name shown there, or download it, and upload it to `storage/`.
3. Within an hour, return to the same browser, click “Continue” and set the new password.

## Updating

1. Back up the database and `config/config.php`, see [Backup](#backup).
2. Read in [CHANGELOG.md](../CHANGELOG.md) whether the new version needs anything special.
3. Unpack the new ZIP file and upload its files over the old ones. **Do not delete the old folder first**, and choose “overwrite” or “merge” in your FTP program, not “replace folder”: `config/config.php` and the files in `storage/` have to stay. They are not in the ZIP file.
4. Log in. If the database has to be updated, the page “Update the database” appears by itself; click “Update now”. All other pages are locked until then, and nothing is checked.
5. “Settings”, “System” shows the new version.

During the upload and up to a few minutes after it, the website may show errors, because many hosts keep PHP files in memory for a while. If it still does later, a file is missing: upload everything once more. Files that a new version no longer needs may stay, they do no harm.

If you have command line access, you can run `php bin/migrate.php` instead of step 4.

**Going back:** An older version cannot work with a newer database. Restore the files, the database and `config/config.php` from your backup together.

## Configuration

The installer writes `config/config.php`. To change a setting, edit this file. It only contains values that differ from the defaults, plus secret keys; `config/config.sample.php` explains the settings you can add. Do not change or remove the database file name and the secret keys.

## Backup

Switch off the cron job first and do not use the application while you copy, otherwise the copy of the database may be unusable. Switch the cron job on again afterwards; for an update, only once the update is finished.

Back up all of these:

- the database file in `storage/` (`plain-uptime-….sqlite`). If files with the same name ending in `-wal` or `-shm` exist, copy them as well.
- the directory `storage/logos/`, if you use logos on status pages.
- `config/config.php`. It contains secret keys, so keep the copy in a safe place.

`storage/` also holds the session files (`storage/sessions`) and stored status pages (`storage/cache`). They do not need to be backed up.

## Reinstall

**All data is lost.** Delete `config/config.php` and the database file in `storage/` (including the `-wal` and `-shm` files, if present). Then open the site and run the installer again, immediately, as in step 3.

## Without mod_rewrite

If your server does not offer `mod_rewrite`, open `public/index.php` directly (or `index.php` if the web root is `public/`). Pages are then addressed in the form `index.php?r=/path`.

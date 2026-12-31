# Troubleshooting

([Deutsch](troubleshooting.de.md))

The reason for an error is usually in the log: `storage/logs/app-<year>-<month>.log`, by FTP or under “Settings”, “System”. If there is nothing, look at the error log in the control panel of your host. “Check the hosting” on the same page repeats the most important checks of the installer.

## The website does not open

| What you see | Cause and remedy |
|---|---|
| “PHP 8.4 or newer is required” | Select a newer PHP version for this domain in the control panel of your host. |
| Error 500 from the web server right after the upload | Often a `.htaccess` file with instructions that your host does not allow. The error log names the line. Point the web root at `public/`. If the error stays, ask your host whether `mod_rewrite` may be used in `.htaccess`. |
| “Error 500” with the note that the details are in the log | The log names the cause. After an update, usually not all files have been uploaded: upload them again. |
| Error 403 on the start page | The web root probably points to a folder without an `index.php`, for example the one above `plain-uptime`. Point it at `public/`, or open the address including the folder `plain-uptime`. If the error stays, look at the error log of your host. |
| A list of files, or the source of a PHP file | PHP is not active for this domain, or the web root is wrong. Take the website offline until this is fixed. |
| “Not found” at `/login` or on every page except the start page | Address rewriting does not work any more, for example after a move. Set `'pretty_urls' => false` in `config/config.php`. |
| The page looks unformatted | The folder `public/assets/` is incomplete. Upload it again. |

## The installer refuses

| Message | Remedy |
|---|---|
| `config/` or `storage/` not writable | Set the permissions of both folders to 755 with your FTP program. If that is not enough, try 775. |
| `storage/` can be reached from the internet | The `.htaccess` files were not uploaded or are not applied. Point the web root at `public/`. |
| “Already installed”, but you have no account | Somebody was faster than you. Delete `config/config.php` and the database in `storage/`, and run the installer again at once. |

## The cron job does not run

Open the web address from “Settings”, “Cron job” in your browser. The answer tells you what is wrong:

| Answer | Meaning |
|---|---|
| `OK 3/3` | The application works; three of three due monitors were checked. The problem is the setup at your host. |
| `Busy` | Another run is still going on. This is harmless unless it stays like this. |
| `Forbidden` | The token is wrong or was cut off when copying. |
| `The database needs an update…` | Log in and update the database. |

If you use the command, let your host send you its output by e-mail or look at it in the control panel:

| Output | Remedy |
|---|---|
| `Could not open input file` | The path is wrong. Copy it from “Settings”, “Cron job”. Some hosts show another path to the website than to cron jobs. |
| `PHP 8.4 or newer is required, this is PHP …` | The command line uses another version than the website. Use the full path to PHP 8.4, see [Setting up the cron job](cron.md#hosts). |
| `The cron job has to run as the same user as the website…` | Set up the cron job for the user who owns the files in `storage/`, not for root. |
| Nothing at all | That is correct: a successful run prints nothing. |

## Monitors report wrong outages

- **All monitors fail at once:** Your host probably blocks outgoing connections. “Settings”, “System”, “Check the hosting” shows it.
- **A website fails with status 403, 429 or 503, but opens in the browser:** It has protection against automated access. Allow the address of your server there, or check a page without this protection.
- **“Port” always fails:** Many hosts only allow outgoing connections to ports 80 and 443.
- **Internal address blocked:** See [Checking internal addresses](installation.md#checking-internal-addresses).
- **Time limit exceeded:** Raise the time limit in the advanced settings of the monitor, up to 20 seconds.
- **Credentials cannot be decrypted:** `app_key` in `config/config.php` has changed. Restore the old value from your backup, or enter the credentials again.

## No notifications

1. Choose the channel under “Settings”, “Notifications” and click “Send test message”. The error appears at once.
2. Open the monitor: “Who is notified” must name the channel.
3. Undelivered messages and their errors are listed under “Settings”, “Cron job”. If the cron job does not run, nothing is sent.
4. If e-mails end up in spam, enter an SMTP server under “Mail settings”, with a sender address that belongs to it.

Links in messages lead to the wrong address after a move? Change the address of this installation under “Mail settings”.

## Login

- **Forgotten password, or phone and recovery codes missing:** See [Forgotten password](installation.md#forgotten-password).
- **The code of the second factor is always wrong:** The clock of the phone or of the server is wrong. Set the phone to automatic time.
- **A form is refused because it has expired:** Go back, reload the page and send it again. Cookies have to be allowed.

## The database is busy

The message “database is locked” now and then in the log is harmless. If it appears constantly, `storage/` probably lies on a network drive, on which SQLite does not work reliably. Ask your host for local storage.

## Reporting a problem

Please name the version of Plain Uptime and of PHP (“Settings”, “System”), your host and the steps that lead to the problem. Read through log entries before you pass them on, and remove addresses, tokens and names. Report security problems privately, see [SECURITY.md](../SECURITY.md).

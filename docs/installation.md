# Installation

Plain Uptime is in early development. These steps upload the application and set up its database and administrator account. There is no login and no monitoring yet.

## Requirements

- Web hosting with PHP 8.4 or newer
- PHP extensions `pdo_sqlite`, `curl`, `openssl`, `mbstring`
- Apache 2.4 (for nginx, see [nginx.md](nginx.md))

## 1. Upload

Upload the project by FTP. Make sure that hidden files named `.htaccess` are transferred as well; some FTP programs do not show them. PHP must be able to write to `config/` and `storage/`.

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

To test outgoing HTTPS, the installer sends one request to `https://example.com`. It also calls its own address to test the protection of `storage/` and whether addresses work without `index.php`; the latter is set automatically.

**Testing `storage/` by hand:** upload a text file named `test.txt` to `storage/` and open `/storage/test.txt`, relative to the address of your installation. If that address ends in `/public`, also try it without `/public`. You must get 403 (access denied) or 404 (not found), never the content of the file. Delete the file afterwards.

### Result page

After a successful installation the page shows two ways to run the checks by cron: a command line and a web address containing a secret token. **Do not set up either of them yet.** The scripts they call come in a later version.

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

## Configuration

The installer writes `config/config.php`. To change a setting, edit this file. It only contains values that differ from the defaults, plus secret keys; `config/config.sample.php` explains the settings you can add. Do not change or remove the database file name and the secret keys.

## Backup

Back up both of these:

- the database file in `storage/` (`plain-uptime-….sqlite`). If files with the same name ending in `-wal` or `-shm` exist, copy them as well.
- `config/config.php`. It contains secret keys, so keep the copy in a safe place.

## Reinstall

**All data is lost.** Delete `config/config.php` and the database file in `storage/` (including the `-wal` and `-shm` files, if present). Then open the site and run the installer again, immediately, as in step 3.

## Without mod_rewrite

If your server does not offer `mod_rewrite`, open `public/index.php` directly (or `index.php` if the web root is `public/`). Pages are then addressed in the form `index.php?r=/path`.

# Installation

Plain Uptime is in early development. These steps install the application skeleton only; it does not monitor anything yet. A browser installer and the setup of a cron job will be added later.

## Requirements

- Web hosting with PHP 8.4 or newer
- PHP extensions `pdo_sqlite`, `curl`, `openssl`, `mbstring`
- Apache 2.4 (for nginx, see [nginx.md](nginx.md))

## 1. Upload

Upload the project by FTP. Make sure that hidden files named `.htaccess` are transferred as well; some FTP programs do not show them. PHP must be able to write to `storage/`.

## 2. Set the web root

**Recommended:** point your domain or subdomain at the `public/` directory. Everything else is then outside the reach of the web.

**Alternative:** if you cannot change the web root, put the whole project folder inside it. The `.htaccess` files then redirect requests to `public/` and block the other directories. This relies on Apache 2.4 with `.htaccess` files enabled.

## 3. Configure (optional)

Without a configuration file the defaults apply. To change them, copy `config/config.sample.php` to `config/config.php` and edit the copy.

## 4. Check the protection

Open these two addresses in your browser, relative to the address of your installation:

- `/config/config.php`
- `/app/bootstrap.php`

| Web root | Expected answer |
|---|---|
| Whole project folder | 403 (access denied) |
| `public/` | 403 or 404 (not found) |

Any other answer, including an empty page with status 200, means the files are not protected. Do not use the installation until this is fixed, for example by pointing the web root at `public/`.

## Without mod_rewrite

If your server does not offer `mod_rewrite`, open `public/index.php` directly (or `index.php` if the web root is `public/`). Pages are then addressed in the form `index.php?r=/path`. This is the default form of links; leave `pretty_urls` switched off.

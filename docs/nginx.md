# nginx

**Warning:** nginx ignores `.htaccess` files. The web root must be the `public/` directory. Never use the project folder itself as the web root: configuration, data and logs could then be downloaded by anyone. The installer refuses to install if it finds that `storage/` is reachable from outside.

Example server block with PHP-FPM. Adjust the server name, the paths and the FPM socket to your system, and add your TLS settings.

```nginx
server {
    listen 80;
    server_name uptime.example.org;

    root /var/www/plain-uptime/public;
    index index.php;

    # Existing files are served directly, everything else goes to the front controller.
    location / {
        try_files $uri /index.php$is_args$args;
    }

    location ~ \.php$ {
        try_files $uri =404;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
    }

    # Hidden files such as .htaccess
    location ~ /\.(?!well-known/) {
        return 404;
    }
}
```

See [installation.md](installation.md) for configuration and for checking that protected files cannot be reached.

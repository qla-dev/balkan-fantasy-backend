# Balkan Fantasy

Laravel 12 serves the Expo Router web build and football feed on the same domain. The release in `public/` comes from the separate [native project](https://github.com/qla-dev/balkan-fantasy). The web server needs PHP 8.2+, Composer and the extensions in `composer.lock`. The release is prebuilt, so the web server can run without Node or access to the native source.

| URL | Purpose |
| --- | --- |
| `/`, `/setup`, `/matches`, `/match/123` | Expo Router screens and direct links |
| `/endpoints` | Backend identity |
| `/endpoints/api/football` | Last local fixture and player directory, cached for 60 seconds |
| `/endpoints/ws` | WebSocket upgrade to the football relay |
| `/up` | Laravel health check |
| `/redeploy.php` or `/public/redeploy.php` | Deployment page and authenticated HTTPS POST |

## First installation

1. Clone `https://github.com/qla-dev/balkan-fantasy-backend.git` on branch `main`. Set the Apache document root to the checkout's `public/` folder. For cPanel with a fixed document root, the repository also includes a top-level `.htaccess` that forwards requests into `public/`. Enable rewrites and allow .htaccess overrides. Keep directory listing disabled.
2. Copy `.env.example` to `.env` on the server, set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` to the canonical HTTPS origin and enter the server's MySQL credentials for `bonacome_bf`. Set `SPORTS_API_KEY` only on the server. Keep `storage/` and `bootstrap/cache/` writable by PHP.
3. Run `composer install --no-dev --optimize-autoloader`. On a new installation only, generate the missing application key with `php artisan key:generate`. Preserve it across updates.
4. Run `bash scripts/deploy.sh` or use cPanel Git Version Control → Manage → Pull or Deploy → Update from Remote → Deploy HEAD Commit. The script installs production dependencies, caches configuration, applies pending migrations and caches routes and views. It uses Bash and Composer on PATH or a local `composer.phar`. If neither Composer installation is available it verifies and runs the official Composer installer. Set `PHP_CLI` to override PHP detection. The script never seeds or resets the database.
5. Run `php artisan football:fixtures`, then supervise one `php artisan football:live` process bound to `127.0.0.1:8090`. Preserve `storage/app/private/football/` across deployments. See [FOOTBALL.md](FOOTBALL.md) for imports and the lineup cache.
6. Use TLS and allow WebSocket upgrades on `/endpoints/ws`. The supplied Apache rule uses `mod_proxy` and `mod_proxy_wstunnel` on the default port. If per-directory proxying is disabled, ask the host to proxy that path to `ws://127.0.0.1:8090/` in the virtual host. Keep the listener private. The relay accepts the origin in `APP_URL` by default in production. If both www and bare domains serve the app, list both HTTPS origins in `FOOTBALL_ORIGINS`, separated by commas.

The browser uses the current host and upgrades to WSS on HTTPS. After 2.5 seconds without the initial fixtures frame it tries one HTTP snapshot. That endpoint uses local files only. A server without a running relay can show previously imported fixtures and lineups, but live scores and match details need the relay. Set `EXPO_PUBLIC_FOOTBALL_WS_URL` to the full WSS URL for iOS and Android production builds.

## Updates

After pulling changes, run `bash scripts/deploy.sh` or use cPanel Git deployment via `.cpanel.yml`. Review pending migrations before deployment. Restart the supervised relay after changes to the football code, environment or fixture directory.

The first CLI or cPanel deployment creates `storage/app/private/deploy.token` if missing. To use a password, provision this file privately with a PHP bcrypt hash of the password (up to 72 bytes). Replacing the file invalidates the previous token. Keep this file out of Git and public downloads. Later deployments preserve it.

Open `https://balkanfantasy.com/redeploy.php`, enter the original password or generated token and press **Pokreni objavu**. A GET request only displays instructions or the form. Automation can send an HTTPS POST with the credential in the `X-Deploy-Token` header. The handler requires PHP proc_open and a checkout with Git access. It runs `git pull --ff-only` and the deploy script. Logs are written to `storage/logs/deploy.log`. If the site was installed from a ZIP, set up a Git checkout before using web updates.

Check `/up` and `/endpoints` after installation. The static Expo screens can load even while Laravel is down. For a 500 response check the cPanel PHP error log and `storage/logs/laravel.log`, the PHP version, `vendor/autoload.php`, the production environment file and the write permissions above. Keep `APP_DEBUG=false` on the public server.

## Local development and releases

Run `composer install` and configure a local `.env`. Use a separate development database. The PHP test suite uses in-memory SQLite. Run `php artisan test` and `php artisan serve` to test the checked-in release. For live development follow [FOOTBALL.md](FOOTBALL.md).

To update the app served at the domain root, use Node and the sibling `../native` working tree or set `BALKAN_NATIVE_DIR` to another checkout.

```sh
(cd ../native && npm ci && npm run typecheck)
npm run build
php artisan test
git add public
```

Commit the updated export with the backend. The build copies the Expo HTML, favicon, assets and JS bundle and preserves the Laravel front controller. It ignores local Expo dotenv overrides. Verify `/`, `/matches`, `/endpoints`, `/up` and the WebSocket handshake after publishing.

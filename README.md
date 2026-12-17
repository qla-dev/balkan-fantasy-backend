# Balkan Fantasy

Laravel 12 serves the Expo Router web build and football feed on the same domain. The release in `public/` comes from the separate [native project](https://github.com/qla-dev/balkan-fantasy). The web server needs PHP 8.2+ and the extensions in `composer.lock`. The repository includes Composer and the prebuilt Expo release.

| URL | Purpose |
| --- | --- |
| `/`, `/setup`, `/matches`, `/match/123` | Expo Router screens and direct links |
| `/endpoints` | Backend identity |
| `/endpoints/api/football` | Last local fixture and player directory, cached for 60 seconds |
| `/endpoints/ws` | WebSocket upgrade to the football relay |
| `/up` | Laravel health check |
| `/redeploy.php` or `/public/redeploy.php` | Opening this URL starts a deployment |

## First installation

1. Clone `https://github.com/qla-dev/balkan-fantasy-backend.git` on branch `main`. Set the Apache document root to the checkout's `public/` folder. For cPanel with a fixed document root, the repository also includes a top-level `.htaccess` that forwards requests into `public/`. Enable rewrites and allow .htaccess overrides. Keep directory listing disabled.
2. Copy `.env.example` to `.env` on the server, set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` to the canonical HTTPS origin and enter the server's MySQL credentials for `bonacome_bf`. Set `SPORTS_API_KEY` only on the server. Keep `storage/` and `bootstrap/cache/` writable by PHP.
3. On a new installation with no application key, run `php composer.phar install --no-dev --optimize-autoloader` followed by `php artisan key:generate`. Preserve the key across updates.
4. Open `/redeploy.php` in the browser. For cPanel Git Version Control use Manage → Pull or Deploy → Update from Remote → Deploy HEAD Commit. After updating the checkout, cPanel invokes the same PHP script with `--no-pull`.
5. Run `php artisan football:fixtures`, then supervise one `php artisan football:live` process bound to `127.0.0.1:8090`. Preserve `storage/app/private/football/` across deployments. See [FOOTBALL.md](FOOTBALL.md) for imports and the lineup cache.
6. Configure the public HTTPS server for [WebSocket upgrades](#websocket-proxy). The relay accepts the origin in `APP_URL` by default in production. If both www and bare domains serve the app, list both HTTPS origins in `FOOTBALL_ORIGINS`, separated by commas.

The browser uses the current host and upgrades to WSS on HTTPS. After 2.5 seconds without the initial fixtures frame it tries one HTTP snapshot. That endpoint uses local files only. A server without a running relay can show previously imported fixtures and lineups, but live scores and match details need the relay. Set `EXPO_PUBLIC_FOOTBALL_WS_URL` to the full WSS URL for iOS and Android production builds.

## WebSocket proxy

For Nginx in front of the application, the hosting administrator should include [football-ws.conf](deploy/nginx/football-ws.conf) in the `balkanfantasy.com` HTTPS server block. It routes only `/endpoints/ws` to the loopback relay and forwards the WebSocket upgrade headers. Keep port 8090 private. The proxy and the running `php artisan football:live` process must share the same loopback interface. The domain needs a valid certificate covering `balkanfantasy.com`.

Validate with `nginx -t` before reloading Nginx. A Git deployment updates the example file in the checkout. Only the hosting administrator can install it in the active Nginx configuration. See [Nginx WebSocket proxying](https://nginx.org/en/docs/http/websocket.html) and [cPanel domain includes](https://docs.cpanel.net/knowledge-base/nginx/customize-reverse-proxy-nginx-configurations/).

When Apache handles the upgrade, `public/.htaccess` uses `mod_proxy` with `mod_proxy_wstunnel` or [mod_proxy_http on Apache 2.4.47+](https://httpd.apache.org/docs/2.4/mod/mod_proxy.html#ws). An upstream proxy must pass the upgrade headers for this rule to run.

Open the app and check the browser Network panel. The request to `wss://balkanfantasy.com/endpoints/ws` should return 101 and receive `fixtures` and `players` frames. A normal HTTP GET without a WebSocket handshake returns 426 by design. If a real handshake reaches Laravel with `upgrade_header_missing`, check the forwarding of `Upgrade` and `Connection` on the front proxy. For `upgrade_not_proxied`, check Apache modules and rewrite rules.

## Updates

After pushing to `main`, open `/redeploy.php`. Like Foot90, this endpoint runs on a GET request without authentication. Anyone who can reach the URL can start a deployment, including pending migrations. A lock prevents simultaneous deployments. The browser displays progress and the server keeps the command output in `storage/logs/deploy.log`.

The script uses `git pull --ff-only`, checks the committed `composer.phar`, installs production dependencies, applies migrations and rebuilds caches. If the archive becomes unreadable during installation, it retries with system Composer or a download in a private temporary directory. The host must allow `exec`, `proc_open` and `putenv`. For a ZIP installation use `php public/redeploy.php --no-pull` from the command line. Restart the supervised relay after changes to the football code, environment or fixture directory.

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

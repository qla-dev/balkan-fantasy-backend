# Balkan Fantasy

Laravel 12 serves the Expo Router web build and HTTP API on Leftor. Northflank runs the live football WebSocket. The release in `public/` comes from the separate [native project](https://github.com/qla-dev/balkan-fantasy). The web server needs PHP 8.2+ and the extensions in `composer.lock`. The repository includes Composer and the prebuilt Expo release.

## Public preview

Laravel renders the public guide at `/` in Bosnian, English or German. Both start buttons open `/login`. The web team tab uses `/?team=1` so reloading it returns to the game. The pitch and transfer list use the saved player prices and clubs in `resources/home-players.json`. Transfers on the guide last until the visitor leaves or reloads the page. The public standings use the fictional teams from the store screenshots in `native/data/demoStandings.web.ts`. Archived match events, statistics and lineups come from `native/data/derbies.web.json`. The browser opens the football WebSocket and enables its HTTP fallback only after the session lookup returns an account.

To update the snapshot manually, run `node scripts/snapshot-home.mjs` from the backend checkout with Node 24+ and the sibling native project installed. The script connects once to the relay and checks the five archived matches and the 15-player squad before writing the files. Adjust the squad IDs if positions, prices or club affiliations have changed. Run `node scripts/build-web.mjs` after updating the archive. No scheduled job or database migration is needed.

## Match advertising

The Expo source supplies the AdSense ownership tag, `ads.txt` and `app-ads.txt`. The guest demo and login screens never request ads. While signed in and connected on the web, the feed can show a single ad when at least four matches are visible and the round has scores for every match. A match needs a known score, loaded events and stats, at least three events and three highlights to show one ad. These are local placement choices. On localhost, append `?previewAds=1` to an eligible match URL to preview the placement without requesting live ads. The two match screens use Croatian for the Bosnian app setting and retain English and German for those settings.

* The website uses two manually placed AdSense display units, 300 × 250 and 320 × 50. Check site approval and Privacy & messaging in AdSense. Leave Auto ads off to keep ads within the configured placements.
* The Android and iOS entries in `native/ads.json` each have an AdMob app ID and two Banner unit IDs. Rebuild both native clients after changing app IDs. Development and EAS preview builds use Google's test banners. Production builds check consent through the Google User Messaging Platform before requesting ads.
* Configure AdMob Privacy & messaging for both apps. When the store listings are available, set the developer website to `https://balkanfantasy.com`, link each listing in AdMob and check that AdMob verifies `https://balkanfantasy.com/app-ads.txt`.
* The optional desktop utility `scripts/ads-setup.py` uses Python with Tk and `google-auth-oauthlib`. It opens the OAuth client file chooser, asks Google for management access and attempts to create only missing Balkan Fantasy resources for the configured publisher. Google restricts the creation methods to approved projects. The utility prints public IDs for the configuration. Keep the downloaded OAuth file outside both repositories.

| URL | Purpose |
| --- | --- |
| `/` | Public fantasy guide and transfer practice |
| `/?team=1`, `/login`, `/setup`, `/matches`, `/match/sp-17377961`, `/standings/world` | Expo Router screens and direct links |
| `/endpoints/auth/session` | Current manager, sign-in challenge and public Google web client ID |
| `/endpoints/auth/google`, `/endpoints/auth/apple`, `/endpoints/auth/logout` | Session actions via POST with a CSRF token |
| `/endpoints/auth/delete-profile` | POST with a CSRF token and `{"confirmed": true}` deletes the signed-in fantasy profile and ends the session |
| `/endpoints/auth/apple/callback` | HTTPS return page for the Apple web sign-in popup |
| `/endpoints/fantasy/sync`, `/endpoints/fantasy/overview` | Save the signed-in manager's team for scoring and read their placements |
| `/endpoints/fantasy/leagues`, `/endpoints/fantasy/leagues/join` | Create a private league or join one by code |
| `/endpoints/fantasy/standings/{scope}` | Standings for `world`, `country` or a private league ID |
| `/endpoints` | Backend identity |
| `/endpoints/api/football` | Last local fixture and player directory, cached for 60 seconds |
| `wss://ws--bk-websocket--9rxlh7qpmd6j.code.run/endpoints/ws` | Production football relay |
| `/up` | Laravel health check |
| `/redeploy.php` or `/public/redeploy.php` | Opening this URL starts a deployment |

## Self-hosted mobile updates

Laravel serves signed [Expo Updates v1](https://docs.expo.dev/technical-specs/expo-updates-1/) manifests from `GET /endpoints/ota/manifest` and content-addressed assets from `GET /endpoints/ota/assets/{filename}`. The server has no OTA upload route. A deployment without a matching release returns HTTP 204. Each app starts with the embedded or last usable bundle while it checks for a newer release for the next launch.

Build and install each mobile client once with the new configuration. The `preview` and `custom-staging` profiles use staging and test ads. The `production` profile uses a separate runtime and production ads. Development builds use Metro. Changes to native dependencies, permissions or the signing certificate require a new binary. Bump the app version or the revision in `native/ota.config.js` before any incompatible build.

1. Keep a secure backup of `~/.balkan-fantasy/ota-private.pem` on the signing machine. Set `BF_OTA_PRIVATE_KEY` to use another path. Only the public certificate belongs in the repositories. Losing the signing key requires distributing new binaries with a new certificate.
2. From the matching native checkout run `npm run ota:staging`. This exports both platforms, signs their manifests locally, and writes them under `backend/ota/releases` with shared files under `backend/ota/assets`. The default backend is the sibling directory. Override it with `BALKAN_BACKEND_DIR` if needed.
3. Review the generated changes, commit the release and all referenced assets together in the backend repository, push, and deploy as usual. Keep existing assets available for downloads in progress. Test by opening an internal build twice with a full quit in between.
4. To release the tested source, run `npm run ota:production` and deploy those generated files. To roll back a client that has already updated, repackage the last known good compatible source as a new release with a later timestamp. Removing a manifest only stops new downloads.

### Manager standings and private leagues

The league tables use the default database in production. The migration creates InnoDB tables for managers, lineups, leagues and memberships. The usual Laravel session and CSRF token apply to all writes.

The two-player club limit covers all 15 squad slots. Existing selections stay valid. When an incoming player would put their club over the limit, the server rejects the change. The last saved squad is the reference for each transfer.

The API refreshes player affiliations from `FOOTBALL_ROSTER_URL` after a squad sync, at most once every five minutes. The production default is the football relay above. The cache retains previous affiliations for players missing from recent fixtures. On a cold start, `resources/player-clubs.json` supplies the initial player IDs and clubs. Installations without a relay URL use local fixture lineups.

For local development with a remote default database, set `FANTASY_DB_CONNECTION=league_local` in the local `.env`, create an empty `database/leagues.sqlite` if absent, and run the following command in the backend directory. This override only applies with `APP_ENV=local`.

```sh
php artisan migrate --database=league_local --path=database/migrations/2026_12_18_000001_create_fantasy_leagues.php --path=database/migrations/2026_12_18_000002_add_crest_to_fantasy_managers.php --path=database/migrations/2026_12_18_000003_add_private_league_rules.php --path=database/migrations/2026_12_19_000001_create_fantasy_device_logins.php
```

The first eligible lineup is the most recent one submitted before the round's first kickoff. Points use completed fixtures and player statistics in the Laravel server's local football directory. Keep that directory current on the API host when the WebSocket relay runs on another machine. Without finished lineups for numbered rounds, managers appear without a rank. Totals use minutes, goals, assists, clean sheets, goals conceded, saves, captaincy and bench boost.

Private league creation accepts `name` and an optional `mode`. Existing leagues and requests without a mode use `classic`, which ranks managers by season totals. The `fantacalcio` option compares those same lineups one gameweek at a time. Joining by code inherits the league's mode. World, national and public profile totals always use fantasy points.

Fantacalcio schedules use a round robin. Members who join before kickoff enter that gameweek. A change in membership restarts the rotation at the next eligible deadline and preserves earlier pairings. An odd number of teams gives one team a rotating bye worth zero points. A missing lineup scores zero. Live scores are provisional. Once all playable fixtures finish and scoring data is available, a win earns 3 league points, a draw 1 each and a loss 0. Equal league points share a rank. Private standings return the schedule alongside `points` (league points), `fantasyPoints` (season total), wins, draws and losses.

## First installation

1. Clone `https://github.com/qla-dev/balkan-fantasy-backend.git` on branch `main`. Set the Apache document root to the checkout's `public/` folder. For cPanel with a fixed document root, the repository also includes a top-level `.htaccess` that forwards requests into `public/`. Enable rewrites and allow .htaccess overrides. Keep directory listing disabled.
2. Copy `.env.example` to `.env` on the server, set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` to the canonical HTTPS origin and enter the server's MySQL credentials for `bonacome_bf`. Set `SPORTS_API_KEY` only on the server. Keep `storage/` and `bootstrap/cache/` writable by PHP.
3. On a new installation with no application key, run `php composer.phar install --no-dev --optimize-autoloader` followed by `php artisan key:generate`. Preserve the key across updates.
4. Open `/redeploy.php` in the browser. For cPanel Git Version Control use Manage → Pull or Deploy → Update from Remote → Deploy HEAD Commit. After updating the checkout, cPanel invokes the same PHP script with `--no-pull`.
5. The Northflank service `bk-websocket` builds `deploy/football/Dockerfile` from the repository root. It uses one instance, a public HTTP port on 8090 and a runtime secret named `SPORTS_API_KEY`. The startup script imports fixtures before starting the relay. Allow several minutes for a cold start. Include the website origins and the relay's HTTPS origin in `FOOTBALL_ORIGINS` for browser and Android connections.

The web export gets its WSS address from `scripts/build-web.mjs`. Expo development and mobile builds default to the same Northflank endpoint. After 2.5 seconds without the initial fixtures frame the browser tries one HTTP snapshot. This reads files on the web host, so it only has data if you separately imported fixtures and lineups there. See [FOOTBALL.md](FOOTBALL.md).

## Social sign-in

Laravel validates Google and Apple ID tokens against the provider's signing keys. The app uses a Laravel session cookie. Keep the session and cache drivers available, allow outgoing HTTPS to the key endpoints and set `SESSION_SECURE_COOKIE=true` on HTTPS. This flow uses public client IDs only. Keep OAuth client secrets out of the app, Expo configuration and repository.

The iOS and Android apps send `X-Balkan-Client` on authentication requests. A verified sign-in or an existing authenticated session can register a device. The encrypted HttpOnly cookie `bf_device` is scoped to `/endpoints/auth`. Only `GET /endpoints/auth/session` can restore the session from it. The server stores a hash in `fantasy_device_logins` and renews the 365-day lifetime at most once a day. Sign-out revokes the current device. Profile deletion revokes all remembered devices for the account. Browser sessions keep their configured lifetime.

- The web app opens an Expo AuthSession popup for Google. In [Google Cloud](https://console.cloud.google.com/auth/clients?project=balkan-fantasy), open the web client used by Laravel (`GOOGLE_WEB_CLIENT_ID` or the default in `config/services.php`). Add each complete callback URL under **Authorized redirect URIs**. Use `http://localhost:8081/oauthredirect` for Expo, `http://localhost:8000/oauthredirect` for the local export and `https://balkanfantasy.com/oauthredirect` for production. Add any additional hostnames separately, including www if served. The scheme, hostname, port and path must match the [Google OAuth redirect URI](https://developers.google.com/identity/openid-connect/openid-connect) exactly.
- For Android register the package `fantasy.qla.dev` and the signing certificate SHA-1 for each build in the same Google project. For iOS the Expo config uses the corresponding OAuth iOS client and reversed URL scheme. Override both together with `EXPO_PUBLIC_GOOGLE_IOS_CLIENT_ID`. Enable Sign in with Apple for the bundle ID matching `APPLE_CLIENT_ID` (default `fantasy.qla.dev`).
- Apple web sign-in uses the Services ID `fantasy.web.qla.dev` (`APPLE_WEB_CLIENT_ID`), grouped with the primary iOS App ID `fantasy.qla.dev`. The registered HTTPS return URLs are `https://balkanfantasy.com/endpoints/auth/apple/callback` and `https://www.balkanfantasy.com/endpoints/auth/apple/callback`. See [Apple web configuration](https://developer.apple.com/help/account/capabilities/configure-sign-in-with-apple-for-the-web/).
- On the registered HTTPS site, the login screen preloads [Sign in with Apple JS](https://developer.apple.com/documentation/signinwithapple/configuring-your-webpage-for-sign-in-with-apple) from `appleid.cdn-apple.com`. It calls `AppleID.auth.signIn()` with popup mode enabled, a fresh state, the session nonce and the registered return URL for the current host. Apple JS returns the identity token and optional first-authorization name directly to the login screen. The app checks the state and sends the token once to Laravel, which checks its signature, issuer, audience, lifetime and nonce before rotating the session. The callback page remains available for local development and older clients.
- Local Apple sign-in uses the deployed HTTPS callback in fragment mode without requesting a name. The return page also accepts openers on localhost and 127.0.0.1 on ports 8000, 8081 and 8082. If the local database is unavailable, use `SESSION_DRIVER=file` and `CACHE_STORE=file` in the local `.env` for login development.
- Rebuild the native app after changing providers or schemes. Native development builds can use `EXPO_PUBLIC_API_URL` to reach a Laravel server from a physical device. In local web development run Laravel on port 8000 alongside Expo on port 8081.

Signed-out visitors can open public scores and player details. On first sign-in, any existing local team belongs to the first manager to sign in on that device. Each manager's profile and squad stay in separate local storage on the device. Signing out preserves them. Restarting setup clears the active manager's team and preferences and opens the first question.

Deleting a profile in Settings removes its saved squad on this device, the server profile, lineup history and memberships. Each shared league passes to its longest-standing remaining member, with the lowest manager ID breaking ties. A league with no other members is deleted. The app stores the profile ID returned by sync. Subsequent sync requests include that ID so a stale copy cannot recreate a deleted profile or replace its successor.

## Optional same-host WebSocket proxy

These instructions apply when hosting the website and relay together. Run `php artisan football:fixtures`, then supervise one `php artisan football:live` process on `127.0.0.1:8090`. Update the WSS address in `scripts/build-web.mjs` and rebuild the web release.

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

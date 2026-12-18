# Balkan Fantasy match feed

Laravel 12 runs the local WebSocket relay on PHP 8.2 or later. The Expo app opens one socket to the relay and never receives the provider key. The relay shares one SportsAPI Pro V2 football connection across clients.

## Local setup

The app connects directly to the Northflank relay in development and production. Run `npm run web` in `native` and open [Matches](http://localhost:8081/matches). Local web origins on ports 8000, 8081 and 8082 are allowed on the relay. No local SportsAPI key is needed for this connection.

## Optional local relay

Run these commands in `backend`. On a fresh checkout, run `composer install`, copy `.env.example` to `.env`, configure your database, run `php artisan key:generate`, and set `SPORTS_API_KEY` in the private `.env` file. Keep this secret out of Expo and browser code. The [deployment guide](README.md) covers production HTTPS, WebSocket routing and the cached HTTP fallback.

```sh
php artisan football:fixtures
php artisan football:live
```

Set `EXPO_PUBLIC_FOOTBALL_WS_URL=ws://127.0.0.1:8090` in `native/.env.local` and restart Expo for local web testing. Remove this override to switch back to Northflank.

## Fixture coverage

- `football:fixtures` builds a local directory with the current season, match IDs, clubs, kickoff times and baseline scores. The one-time import pages through the published fixtures for each competition over REST. The app and relay make no recurring REST requests. Season lookups are cached for seven days and fixture pages for six hours.
- The importer follows every available page in both directions and merges repeated event IDs. An empty upcoming page can mean the schedule has not been published. To refresh a single league, run e.g. `php artisan football:fixtures --league=222` and restart the relay. Competition IDs are in `config/football.php`.
- `football:live` loads that directory at startup and uses WebSocket only. Score changes are sparse. Laravel merges them by provider match ID and keeps the last received score in its file cache. An open match subscribes to events, statistics and lineups. A new incident snapshot replaces earlier events so corrections are reflected.
- The provider may omit stats or skip updates during an outage. The client reconnects and resubscribes. Missed score changes may need a fresh directory.
## Shared fantasy calendar

The Team and Matches screens use the same fixture directory. The 2026/27 fantasy competition includes BiH, Croatia, Serbia, Slovenia and Montenegro. Players from all five leagues are eligible for squad selection and transfers.

Starting with the 23 January 2027 restart, Kolo 1 is the first Saturday–Friday week with fixtures in BiH, Croatia, Serbia and Slovenia. Montenegro's schedule can arrive later. Its games join the calendar by kickoff date as soon as they are in the fixture directory. Earlier games are grouped under 1. polusezona on Matches only. Kickoffs use Europe/Sarajevo local dates. Empty weeks are skipped, and two fixtures for one club in the same week count in the same kolo. A missing league schedule is distinct from a confirmed blank. The calculation lives in `native/services/gameweeks.ts`.

## Local gameweek reminders

The Expo Android and iOS apps ask for notification permission after team setup when the calendar has upcoming reminders. The device schedules a lineup reminder 24 hours before each opening kickoff and a points reminder 135 minutes after the last playable kickoff. The latter is an estimate for a closed app. If the running app learns that all games have finished sooner, it replaces the pending reminder with an immediate one. Reopening the app refreshes the schedule. A logout or setup reset removes the app's gameweek reminders.

Both reminders open the selected gameweek on Team. The signed-in manager's existing fantasy overview includes their own scores in `roundPoints`. The phone handles all scheduling. No notification tokens or schedules are sent to Laravel. A native build that includes `expo-notifications` is required. The web app does not request notification permission.

## Player directory

For pricing, the relay tracks the latest 30 completed matches per competition. Older matches remain available to open without changing the active pool. The relay fills missing completed lineups over the same WebSocket, with six concurrent match subscriptions at most for the initial import. It caches the normalized results in `storage/app/private/football/lineups` and sends a `players` frame to the app. Confirmed live lineups update the directory. A cold start can take several minutes. Refreshing the fixture directory and restarting the relay brings in new completed matches.

The pool includes starters and substitutes with a known position in the available fixtures. It can miss registered players who were absent throughout that window. Player IDs match those used in match details. The latest selection determines the club. Starts and selections cover this window at that club. The app caches the roster for offline access and keeps previous records for saved squads.

New squads use the real roster. The Team screen displays shirt numbers and the selected round’s opponents. The app keeps older saved lineups separate from the 2026/27 calendar.

## Fantasy pricing

Laravel builds the price and recent match history when it publishes the player directory. Only finished matches contribute to performance. The lineup cache is versioned so older entries can be refreshed over WebSocket. Prices are rounded to 0.1m and use ranges of 4–6.5m for goalkeepers, 4–8m for defenders, 4.5–11.5m for midfielders and 4.5–12.5m for forwards.

- 46% comes from the provider's estimated EUR market value, scaled logarithmically. Missing estimates fall back to the league median for the calculation only. Without a median the component is neutral.
- 17% uses minutes and appearances relative to the club's covered games. An unreported minute count for a starter gets 80% time credit in the calculation only.
- 15% reflects goals and assists. Defenders and keepers receive clean-sheet credit for at least 60 minutes in a club shutout. Keepers also receive save credit.
- 10% uses mean rating with a neutral prior of two matches at 6.8. Missing ratings are excluded.
- 7% uses the club's points per game with two neutral results. 5% uses the median league market value as a proxy for competition strength.

The formula is in `app/Football/FantasyPricing.php`. The app keeps existing squads and cash balances when prices change. Sales and purchases use the current fantasy price. Auto-pick allocates 100m across the 15 slots, including the bench.

## Connections

The default address for web, iOS and Android is `wss://ws--bk-websocket--9rxlh7qpmd6j.code.run/endpoints/ws`. The optional local server listens on `127.0.0.1:8090`. To use it in the Android emulator, set `EXPO_PUBLIC_FOOTBALL_WS_URL=ws://10.0.2.2:8090` and include `http://10.0.2.2:8090` in `FOOTBALL_ORIGINS`. Keep the local server on loopback. The relay serves public data and does not authenticate users.

## Verification

Run `php artisan test` in `backend` and `npm run typecheck` plus `node --test tests/gameweeks.test.mjs` in `native`. The Laravel tests use local inputs and HTTP fakes, so they spend no provider requests.

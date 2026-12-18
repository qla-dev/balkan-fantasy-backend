<?php

namespace App\Football;

use Amp\Dns\BlockingFallbackDnsResolver;
use Amp\Http\Client\Connection\DefaultConnectionFactory;
use Amp\Http\Client\Connection\UnlimitedConnectionPool;
use Amp\Http\Client\HttpClientBuilder;
use Amp\Socket\DnsSocketConnector;
use Amp\TimeoutCancellation;
use Amp\Websocket\Client\Rfc6455Connector;
use Amp\Websocket\Client\WebsocketHandshake;
use Illuminate\Support\Facades\Cache;
use Throwable;

use function Illuminate\Support\defer;

final class SquadClubs
{
    private const LIMIT = 2;

    public static function validate(array $players, array $previous, array $clubs): void
    {
        // Existing players may stay together, even after a real-life club transfer.
        // Only incoming players can violate the limit. The bench counts as well.
        $counts = array_count_values(array_intersect_key($clubs, array_flip($players)));
        foreach (array_diff($players, $previous) as $id) {
            if (! isset($clubs[$id])) {
                // The relay supplies the full roster. Imported local fixtures can be partial.
                abort_if(config('football.roster_url'), 422, 'Incoming player missing from roster.');
                continue;
            }
            abort_if($counts[$clubs[$id]] > self::LIMIT, 422, 'Maximum 2 players per club.');
        }
    }

    public static function directory(): array
    {
        $url = config('football.roster_url');
        if (! $url) {
            return Cache::remember('fantasy:player-clubs:v1', 300, static function () {
                // Scores alone do not identify either club or supply a roster.
                $fixtures = array_filter(FixtureDirectory::load(), static fn ($fixture) =>
                    isset($fixture['home'], $fixture['away'], $fixture['league'], $fixture['country']));
                $directory = new PlayerDirectory(PlayerDirectory::recentFixtures($fixtures));

                return self::index($directory->clubs($fixtures));
            });
        }

        // The live relay runs on another host. Refresh after responding so that
        // a cold relay never blocks team changes or holds a database lock.
        $index = Cache::get('fantasy:last-player-clubs:v1')
            ?? json_decode(file_get_contents(resource_path('player-clubs.json')), true, flags: JSON_THROW_ON_ERROR);
        if (Cache::add('fantasy:refresh-player-clubs:v1', true, 300)) {
            defer(static function () use ($url, $index) {
                try {
                    $live = self::index(self::fetch($url));
                    if ($live) {
                        // Retain players absent from the most recent matchday squads.
                        Cache::put('fantasy:last-player-clubs:v1', $live + $index, now()->addDays(30));
                    }
                } catch (Throwable $error) {
                    logger()->warning('Football roster refresh failed', ['error' => $error::class]);
                }
            }, always: true);
        }

        return $index;
    }

    private static function index(array $roster): array
    {
        $index = [];
        foreach ($roster as $club) {
            foreach ($club['players'] as $player) {
                $index[$player['id']] = $club['country'].'/'.$club['name'];
            }
        }

        return $index;
    }

    private static function fetch(string $url): array
    {
        $timeout = new TimeoutCancellation(6);
        // Use the host resolver on networks where direct DNS queries are blocked.
        $connector = new DnsSocketConnector(new BlockingFallbackDnsResolver);
        $pool = new UnlimitedConnectionPool(new DefaultConnectionFactory($connector));
        $http = (new HttpClientBuilder)->usingPool($pool)->followRedirects(0)->retry(0)->build();
        $socket = (new Rfc6455Connector(httpClient: $http))->connect(new WebsocketHandshake($url), $timeout);
        try {
            while ($message = $socket->receive($timeout)) {
                $frame = json_decode($message->buffer($timeout, 6000000), true, flags: JSON_THROW_ON_ERROR);
                if (($frame['type'] ?? '') === 'players') {
                    return $frame['clubs'];
                }
            }

            return [];
        } finally {
            $socket->close();
        }
    }
}

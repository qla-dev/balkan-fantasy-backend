<?php

namespace App\Football;

use Amp\Http\Client\HttpClientBuilder;
use Amp\Http\Client\Interceptor\SetRequestTimeout;
use Amp\Http\Server\Request;
use Amp\Http\Server\Response;
use Amp\TimeoutCancellation;
use Amp\Websocket\Client\Rfc6455Connector;
use Amp\Websocket\Client\WebsocketHandshake;
use Amp\Websocket\Server\WebsocketClientGateway;
use Amp\Websocket\Server\WebsocketClientHandler;
use Amp\Websocket\WebsocketClient;
use Amp\Websocket\WebsocketClosedException;
use Illuminate\Support\Facades\Cache;
use Revolt\EventLoop;
use Throwable;

use function Amp\delay;

final class FootballRelay implements WebsocketClientHandler
{
    private array $fixtures = [];

    private array $archive = [];

    private array $watching = [];

    private array $subscriptions = [];

    private array $details = [];

    private PlayerDirectory $players;

    private array $pendingLineups;

    private array $loadingLineups = [];

    private ?string $rosterFrame = null;

    private bool $rosterChanged = false;

    private ?WebsocketClient $upstream = null;

    private bool $online = false;

    public function __construct(private WebsocketClientGateway $gateway)
    {
        $this->fixtures = FixtureDirectory::load();
        // Full-season results are browsable, but only the recent window feeds player prices.
        $recent = PlayerDirectory::recentFixtures($this->fixtures);
        $this->archive = array_diff_key($this->fixtures, $recent);
        $this->players = new PlayerDirectory($recent);
        $this->pendingLineups = $this->players->missing($recent);
        $this->publishPlayers();
    }

    private function publishPlayers(): void
    {
        $this->rosterChanged = false;
        $clubs = $this->players->clubs($this->fixtures);
        if (! $clubs) {
            return;
        }
        $this->rosterFrame = json_encode(['type' => 'players', 'clubs' => $clubs], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->gateway->broadcastText($this->rosterFrame);
    }

    // Fill gaps from completed matches in small batches on the existing connection.
    private function loadLineups(): void
    {
        if (! $this->online) {
            return;
        }
        foreach ($this->loadingLineups as $id => $deadline) {
            if ($deadline <= time()) {
                unset($this->loadingLineups[$id]);
            }
        }
        while ($this->pendingLineups && count($this->loadingLineups) < 6) {
            $this->loadingLineups[array_shift($this->pendingLineups)] = time() + 12;
        }
        if ($this->rosterChanged && ! $this->pendingLineups && ! $this->loadingLineups) {
            $this->publishPlayers();
        }
        $this->syncChannels();
    }

    public function count(): int
    {
        return count($this->fixtures);
    }

    public function handleClient(WebsocketClient $client, Request $request, Response $response): void
    {
        $clientId = $client->getId();
        $this->gateway->addClient($client);
        try {
            $client->sendText(json_encode([
                'type' => 'fixtures', 'online' => $this->online,
                'fixtures' => array_values($this->fixtures),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            if ($this->rosterFrame) {
                $client->sendText($this->rosterFrame);
            }

            while ($message = $client->receive()) {
                $data = json_decode($message->buffer(), true);
                if (($data['type'] ?? '') !== 'watch') {
                    continue;
                }
                // Clients can only select a fixture in our directory, never arbitrary upstream channels.
                $id = $data['id'] ?? null;
                if (! is_int($id) || ! isset($this->fixtures[$id])) {
                    unset($this->watching[$clientId]);
                } else {
                    $this->watching[$clientId] = $id;
                    if (isset($this->details[$id])) {
                        $this->sendDetails($id, [$clientId]);
                    }
                }
                $this->syncChannels();
            }
        } finally {
            unset($this->watching[$clientId]);
            $this->syncChannels();
        }
    }

    private function sendDetails(int $id, array $clients): void
    {
        $this->gateway->multicastText(json_encode([
            'type' => 'details', 'id' => $id, 'details' => $this->details[$id],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $clients);
    }

    private function presence(bool $online): void
    {
        $this->online = $online;
        $this->gateway->broadcastText(json_encode(['type' => 'status', 'online' => $online]));
    }

    private function send(string $action, string $channel): void
    {
        if (! $this->upstream || $this->upstream->isClosed()) {
            return;
        }
        try {
            $this->upstream->sendText(json_encode(compact('action', 'channel')));
        } catch (WebsocketClosedException) {
            // The reader reconnects and restores active subscriptions.
        }
    }

    private function syncChannels(): void
    {
        if (! $this->online) {
            return;
        }
        $wanted = [];
        foreach ($this->fixtures as $id => $row) {
            $age = time() - $row['kickoff'];
            if (in_array($row['status'], ['inprogress', 'notstarted'], true) && $age >= -300 && $age <= 10800) {
                $wanted["match:$id:incidents"] = true;
                $wanted["match:$id:lineups"] = true;
            }
        }
        foreach ($this->loadingLineups as $id => $_) {
            $wanted["match:$id:lineups"] = true;
        }
        foreach (array_unique($this->watching) as $id) {
            foreach (['incidents', 'stats', 'lineups'] as $part) {
                $wanted["match:$id:$part"] = true;
            }
        }

        $old = $this->subscriptions;
        $this->subscriptions = $wanted;
        foreach (array_diff_key($old, $wanted) as $channel => $_) {
            $this->send('unsubscribe', $channel);
        }
        foreach (array_diff_key($wanted, $old) as $channel => $_) {
            $this->send('subscribe', $channel);
        }
    }

    public function run(): void
    {
        // The provider can take over 30 seconds to return the HTTP 101 response.
        $http = (new HttpClientBuilder)->followRedirects(0)->retry(0)
            ->intercept(new SetRequestTimeout(transferTimeout: 55, inactivityTimeout: 55))->build();
        $connector = new Rfc6455Connector(httpClient: $http);
        EventLoop::repeat(2, function () {
            if ($this->pendingLineups || $this->loadingLineups || $this->rosterChanged) {
                $this->loadLineups();
            }
        });
        EventLoop::repeat(25, function () {
            $this->send('ping', 'live-scores');
            $this->syncChannels();
        });
        $backoff = 1;
        while (true) {
            try {
                $handshake = new WebsocketHandshake('wss://api.sportsapipro.com/v2/football/ws', [
                    'x-api-key' => config('football.key'), 'user-agent' => 'BalkanFantasy/1.0',
                ]);
                $this->upstream = $connector->connect($handshake, new TimeoutCancellation(60));
                $this->send('subscribe', 'live-scores');
                while ($message = $this->upstream->receive(new TimeoutCancellation(65))) {
                    $frame = json_decode($message->buffer(), true);
                    if (($frame['type'] ?? '') === 'subscribed' && str_starts_with($frame['channel'] ?? '', 'live-scores')) {
                        $backoff = 1;
                        $this->presence(true);
                        $this->loadLineups();
                    } elseif (in_array($frame['type'] ?? '', ['update', 'snapshot'], true) && is_array($frame['data'] ?? null)) {
                        $this->ingest($frame['channel'] ?? '', $frame['data']);
                    }
                }
            } catch (Throwable $error) {
                logger()->warning('Football upstream disconnected', ['error' => $error::class]);
            } finally {
                $this->pendingLineups = array_merge(array_keys($this->loadingLineups), $this->pendingLineups);
                $this->loadingLineups = [];
                $this->presence(false);
                $this->subscriptions = [];
                $this->upstream?->close();
                $this->upstream = null;
            }
            delay($backoff + random_int(0, 500) / 1000);
            $backoff = min($backoff * 2, 60);
        }
    }

    private function update(int $id, array $row): void
    {
        if ($this->fixtures[$id] === $row) {
            return;
        }
        if ($row['status'] === 'finished' && $this->fixtures[$id]['status'] !== 'finished') {
            $this->pendingLineups[] = $id;
        }
        $this->fixtures[$id] = $row;
        Cache::store('file')->put("football-score:$id", ['fixture' => $row, 'received' => time()], 86400 * 14);
        $this->gateway->broadcastText(json_encode(['type' => 'score', 'fixture' => $row], JSON_THROW_ON_ERROR));
    }

    private function ingest(string $channel, array $data): void
    {
        if (str_starts_with($channel, 'live-scores')) {
            $id = (int) ($data['eventId'] ?? $data['id'] ?? 0);
            if (isset($this->fixtures[$id])) {
                $this->update($id, MatchData::mergeScore($this->fixtures[$id], $data));
            }

            return;
        }

        if (! preg_match('/^match:(\d+):(stats|lineups|incidents)$/', $channel, $match)) {
            return;
        }
        $id = (int) $match[1];
        if (! isset($this->fixtures[$id]) || ! isset($this->subscriptions[$channel])) {
            return;
        }
        $part = $match[2];
        if (isset($data['incidents'])) {
            // The three match channels are full snapshots. Only the global scores channel sends deltas.
            foreach ($data['incidents'] as $incident) {
                if (($incident['incidentType'] ?? '') !== 'period') {
                    continue;
                }
                if (in_array($incident['text'] ?? '', ['FT', 'AET', 'AP'], true) && isset($incident['homeScore'], $incident['awayScore'])) {
                    $this->update($id, array_replace($this->fixtures[$id], [
                        'status' => 'finished', 'description' => $incident['text'],
                        'homeScore' => $incident['homeScore'], 'awayScore' => $incident['awayScore'],
                    ]));
                }
                break;
            }
        }
        $value = match ($part) {
            'incidents' => isset($data['incidents']) ? MatchData::incidents($data['incidents']) : null,
            'stats' => isset($data['statistics']) ? MatchData::statistics($data['statistics']) : null,
            'lineups' => isset($data['home']['players']) || isset($data['away']['players']) ? MatchData::lineups($data) : null,
        };
        if ($part === 'lineups') {
            unset($this->loadingLineups[$id]);
            if ($value && ! isset($this->archive[$id]) && $this->players->record($this->fixtures[$id], $value)) {
                $this->rosterChanged = true;
            }
        }
        if (array_key_exists($part, $this->details[$id] ?? [])
            && ($value === null || $value === $this->details[$id][$part])) {
            return;
        }
        $this->details[$id][$part] = $value;
        $clients = array_keys($this->watching, $id, true);
        if ($clients) {
            $this->sendDetails($id, $clients);
        }
    }
}

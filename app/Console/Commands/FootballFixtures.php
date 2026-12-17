<?php

namespace App\Console\Commands;

use App\Football\MatchData;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class FootballFixtures extends Command
{
    protected $signature = 'football:fixtures {--league=* : Only these tournament IDs}';

    protected $description = 'Prepare the local fixture directory for the football WebSocket server';

    private float $lastRequest = 0;

    public function handle(): int
    {
        if (! config('football.key')) {
            $this->error('SPORTS_API_KEY is missing.');

            return self::FAILURE;
        }

        $success = true;
        foreach (config('football.leagues') as $id => $country) {
            if ($this->option('league') && ! in_array($id, $this->option('league'))) {
                continue;
            }

            try {
                $seasons = $this->lookup("tournaments/$id/seasons", 'seasons', 7 * 86400);
                $season = $seasons[0]['id'] ?? throw new RuntimeException('No season available');
                $this->info("$country: ".$seasons[0]['name']." ($season)");
                foreach (['next', 'last'] as $page) {
                    $fixtures = $this->fixtures($id, $season, $country, $page);
                    $this->line("  $page: ".count($fixtures).' fixtures');
                    Storage::disk('local')->put("football/$id-$page.json", json_encode($fixtures, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
                }
            } catch (Throwable $e) {
                $success = false;
                $this->error("$country: ".($e instanceof RuntimeException ? $e->getMessage() : $e::class));
                if (in_array($e->getCode(), [401, 403, 429])) {
                    break;
                }
            }
        }

        return $success ? self::SUCCESS : self::FAILURE;
    }

    private function fixtures(int $id, int $season, string $country, string $direction): array
    {
        $fixtures = [];
        for ($page = 0; $page < 30; $page++) {
            $path = "tournament/$id/season/$season/events/$direction/$page";
            $data = $this->lookup($path, 'events', 6 * 3600);
            // First-page entries cached by older versions contain just the event list.
            $events = $data['events'] ?? $data;
            $before = count($fixtures);
            foreach ($events as $event) {
                if (($event['tournament']['uniqueTournament']['id'] ?? null) === $id) {
                    $fixtures[$event['id']] = MatchData::fixture($event, $country);
                }
            }
            if ($events && count($fixtures) === $before) {
                throw new RuntimeException("No new matching events on $path");
            }
            if (! $events || ! ($data['hasNextPage'] ?? count($events) >= 30)) {
                return array_values($fixtures);
            }
        }

        throw new RuntimeException("Too many pages for $direction fixtures");
    }

    private function lookup(string $path, string $field, int $ttl): array
    {
        return Cache::store('file')->remember('football:'.$path, $ttl, function () use ($path, $field) {
            // Pace only cache misses. The free plan allows ten requests a minute.
            $wait = $this->lastRequest + 6.4 - microtime(true);
            if ($wait > 0) {
                usleep((int) ($wait * 1000000));
            }
            $this->lastRequest = microtime(true);
            $response = Http::withHeaders(['x-api-key' => config('football.key')])
                ->withUserAgent('BalkanFantasy/1.0')->acceptJson()->withoutRedirecting()
                ->timeout(25)->get("https://api.sportsapipro.com/v2/football/api/$path");
            if ($response->notFound() && $field === 'events' && ! str_ends_with($path, '/last/0')) {
                return [];
            }
            if (! $response->successful()) {
                throw new RuntimeException("$path returned HTTP ".$response->status(), $response->status());
            }

            $rows = $response->json($field) ?? $response->json("data.$field");
            if (! is_array($rows)) {
                throw new RuntimeException("No $field field in $path");
            }

            return $field === 'events'
                ? ['events' => $rows, 'hasNextPage' => $response->json('hasNextPage') ?? $response->json('data.hasNextPage')]
                : $rows;
        });
    }
}

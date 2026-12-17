<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FootballFixturesTest extends TestCase
{
    public function test_import_exhausts_pages_and_keeps_the_latest_copy_of_each_id(): void
    {
        Storage::fake('local');
        config(['football.leagues' => [99002 => 'Croatia'], 'football.key' => 'test', 'cache.stores.file.driver' => 'array']);
        Http::preventStrayRequests();
        $cache = Cache::store('file');
        $cache->put('football:tournaments/99002/seasons', [['id' => 123, 'name' => 'Season']]);
        $path = 'football:tournament/99002/season/123/events';
        $event = fn ($id) => [
            'id' => $id, 'tournament' => ['uniqueTournament' => ['id' => 99002, 'name' => 'HNL']],
            'homeTeam' => ['name' => 'A'], 'awayTeam' => ['name' => 'B'],
            'status' => ['type' => 'notstarted'], 'startTimestamp' => 1801000000,
        ];
        $cache->put("$path/last/0", []);
        $cache->put("$path/next/0", array_map($event, range(1, 30)));
        $cache->put("$path/next/1", ['events' => [$event(30), $event(31)], 'hasNextPage' => true]);
        Http::fake(['*/events/next/2' => Http::response(['events' => [$event(32)], 'hasNextPage' => false])]);

        $this->artisan('football:fixtures')->assertSuccessful();
        $this->artisan('football:fixtures')->assertSuccessful();
        Http::assertSentCount(1);
        $this->assertSame(range(1, 32), array_column(Storage::disk('local')->json('football/99002-next.json'), 'id'));
    }

    public function test_directory_uses_cached_lookups_and_handles_no_upcoming_page(): void
    {
        Storage::fake('local');
        config(['football.leagues' => [99001 => 'BiH'], 'football.key' => 'fixture-test-only', 'cache.stores.file.driver' => 'array']);
        Http::preventStrayRequests();
        Http::fake(['*/events/next/0' => Http::response([], 404)]);
        Cache::store('file')->put('football:tournaments/99001/seasons', [['id' => 456, 'name' => 'Test']]);
        Cache::store('file')->put('football:tournament/99001/season/456/events/last/0', [[
            'id' => 123, 'tournament' => ['uniqueTournament' => ['id' => 99001, 'name' => 'Test']],
            'homeTeam' => ['name' => 'Home'], 'awayTeam' => ['name' => 'Away'], 'status' => ['type' => 'finished'],
            'startTimestamp' => 12345678, 'homeScore' => ['current' => 3], 'awayScore' => ['current' => 1],
        ]]);
        $this->artisan('football:fixtures')->assertSuccessful();
        $this->artisan('football:fixtures')->assertSuccessful();
        Http::assertSentCount(1);
        $this->assertSame(3, Storage::disk('local')->json('football/99001-last.json')[0]['homeScore']);
        $this->assertSame([], Storage::disk('local')->json('football/99001-next.json'));
    }
}

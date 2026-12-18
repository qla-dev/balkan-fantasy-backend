<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FantasyLeagueTest extends TestCase
{
    use RefreshDatabase;

    private function login(string $name): self
    {
        return $this->withSession(['manager' => ['id' => hash('sha256', $name), 'provider' => 'apple']]);
    }

    private function lineup(int $first): array
    {
        $players = array_map(fn ($i) => "sp-$i", range($first, $first + 14));

        return ['players' => $players, 'captain' => $players[0], 'vice' => $players[1], 'chip' => 'NONE'];
    }

    public function test_crest_survives_older_clients_and_is_shared_in_standings(): void
    {
        $crest = ['shape' => 'shield', 'pattern' => 'stripes', 'symbol' => 'wolf', 'palette' => 'ruby'];
        $sync = '/endpoints/fantasy/sync';
        $this->login('manager')->postJson($sync, ['team' => 'Blue', 'crest' => $crest])
            ->assertOk()->assertJsonPath('crest', $crest);
        $this->postJson($sync, ['team' => 'Blue'])->assertOk()->assertJsonPath('crest', $crest);
        foreach ([[], ['symbol' => 'star'], ['shape' => 'fake'] + $crest, ['svg' => '<svg/>'] + $crest] as $invalid) {
            $this->postJson($sync, ['team' => 'Blue', 'crest' => $invalid])->assertUnprocessable();
        }
        $crest['palette'] = 'sky';
        $this->postJson($sync, ['team' => 'Blue', 'crest' => $crest])->assertOk();
        $this->login('viewer')->postJson($sync, ['team' => 'Red'])->assertOk()->assertJsonPath('crest', null);
        $this->getJson('/endpoints/fantasy/standings/world')->assertOk()
            ->assertJsonPath('rows.0.crest', $crest)->assertJsonPath('rows.1.crest', null);
    }

    public function test_private_league_requires_membership_and_rejoining_is_idempotent(): void
    {
        $this->getJson('/endpoints/fantasy/overview')->assertUnauthorized();
        $this->postJson('/endpoints/fantasy/sync', ['team' => 'No account'])->assertUnauthorized();
        $this->login('owner')->postJson('/endpoints/fantasy/sync', [
            'team' => 'Red', 'country' => 'BiH', 'squad' => null, 'points' => 9999,
        ])->assertOk()->assertJsonPath('points', 0)->assertJsonPath('world.rank', null);
        $league = $this->postJson('/endpoints/fantasy/leagues', ['name' => 'Spring Cup'])->assertCreated()->json();
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{6}$/', $league['code']);
        $board = '/endpoints/fantasy/standings/'.$league['id'];
        $this->getJson($board)->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('league.code', $league['code']);
        $this->login('member')->postJson('/endpoints/fantasy/sync', ['team' => 'Green'])->assertOk()->assertJsonCount(0, 'leagues');
        $this->getJson($board)->assertNotFound();
        $this->postJson('/endpoints/fantasy/leagues/join', ['code' => '000000'])->assertNotFound();
        $this->postJson('/endpoints/fantasy/leagues/join', ['code' => 'short'])->assertUnprocessable();
        foreach ([true, false] as $joined) {
            $this->postJson('/endpoints/fantasy/leagues/join', ['code' => strtolower($league['code'])])
                ->assertOk()->assertJsonPath('joined', $joined);
        }
        $this->getJson($board)->assertOk()->assertJsonCount(2, 'rows')->assertJsonMissingPath('rows.0.account');
        $this->getJson('/endpoints/fantasy/overview')->assertJsonPath('leagues.0.owner', false);
        $this->login('owner')->getJson('/endpoints/fantasy/overview')->assertJsonPath('leagues.0.count', 2)
            ->assertJsonPath('leagues.0.owner', true)->assertJsonPath('national.count', 1);
        $this->getJson('/endpoints/fantasy/standings/world')->assertJsonCount(2, 'rows')->assertJsonMissing(['code' => $league['code']]);
        $this->getJson('/endpoints/fantasy/standings/country')->assertJsonCount(1, 'rows');
    }

    public function test_rejects_invalid_data_and_deduplicates_unchanged_squads(): void
    {
        $this->login('alpha')->postJson('/endpoints/fantasy/sync', ['team' => 'Red', 'country' => 'Unknown'])->assertUnprocessable();
        $this->postJson('/endpoints/fantasy/sync', ['team' => 'Red', 'squad' => [...$this->lineup(1), 'vice' => 'sp-14']])->assertUnprocessable();
        foreach (['Red', 'Scarlet'] as $name) {
            $this->postJson('/endpoints/fantasy/sync', ['team' => $name, 'squad' => $this->lineup(1)])->assertOk();
        }
        $this->postJson('/endpoints/fantasy/leagues', ['name' => '   '])->assertUnprocessable();
        $this->assertDatabaseCount('fantasy_managers', 1);
        $this->assertDatabaseCount('fantasy_entries', 1);
        $this->assertDatabaseHas('fantasy_managers', ['team' => 'Scarlet']);
    }

    public function test_ranks_use_confirmed_stats_country_ties_and_pre_deadline_lineups(): void
    {
        $disk = Storage::fake('local');
        $start = CarbonImmutable::parse('2027-02-06 12:00:00', 'Europe/Sarajevo');
        $this->travelTo($start->subDay());
        foreach (['A' => 1, 'B' => 21, 'C' => 1] as $name => $first) {
            $this->login($name)->postJson('/endpoints/fantasy/sync', [
                'team' => $name, 'country' => $name === 'B' ? 'Serbia' : 'BiH', 'squad' => $this->lineup($first),
            ])->assertOk();
        }
        foreach (config('football.leagues') as $id => $country) {
            $disk->put("football/$id-last.json", json_encode([[
                'id' => $id, 'country' => $country, 'kickoff' => $start->timestamp,
                'homeScore' => 1, 'awayScore' => 0, 'status' => 'finished',
            ]]));
        }
        $disk->put('football/lineups/222.json', json_encode(['home' => ['starters' => [
            ['playerId' => 'sp-1', 'position' => 'FWD', 'minutes' => 90, 'goals' => 1],
            ['playerId' => 'sp-21', 'position' => 'MID', 'minutes' => 80],
        ]]]));
        $this->travelTo($start->addHours(3));
        $this->login('B')->postJson('/endpoints/fantasy/sync', ['team' => 'B', 'squad' => $this->lineup(1)])
            ->assertJsonPath('points', 6)->assertJsonPath('world.rank', 3)->assertJsonPath('national.rank', 1);
        $this->login('A')->getJson('/endpoints/fantasy/overview')->assertJsonPath('points', 12)
            ->assertJsonPath('best', 12)->assertJsonPath('rounds', 1)->assertJsonPath('world.rank', 1);
        $this->getJson('/endpoints/fantasy/standings/country')->assertJsonPath('rows.1.rank', 1);
    }
}

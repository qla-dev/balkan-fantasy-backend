<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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

    public function test_club_limit_includes_substitutes_and_preserves_existing_teams(): void
    {
        $endpoint = '/endpoints/fantasy/sync';
        $squad = $this->lineup(1);
        $roster = array_combine($squad['players'], $squad['players']);
        $roster['sp-1'] = $roster['sp-2'] = $roster['sp-15'] = $roster['sp-16'] = 'Serbia/One';
        $roster['sp-17'] = 'BiH/Two';
        $roster['sp-18'] = 'Croatia/Three';
        config(['football.roster_url' => 'wss://relay.test/endpoints/ws']);
        Cache::put('fantasy:last-player-clubs:v1', $roster);
        Cache::put('fantasy:refresh-player-clubs:v1', true);
        $send = fn ($entry) => $this->postJson($endpoint, ['team' => 'Stars', 'squad' => $entry]);
        $this->login('test-club-limit');
        $send($squad)->assertUnprocessable();
        $this->assertDatabaseCount('fantasy_entries', 0);

        $id = $this->postJson($endpoint, ['team' => 'Stars'])->assertOk()->json('profileId');
        DB::table('fantasy_entries')->insert(['manager_id' => $id, 'submitted_at' => now()->timestamp,
            'squad' => json_encode($squad, JSON_THROW_ON_ERROR)]);
        $send($squad)->assertOk();
        $squad['captain'] = 'sp-3';
        $send($squad)->assertOk();
        // Keep the original trio while replacing an unrelated, now retired player.
        unset($roster['sp-14']);
        Cache::put('fantasy:last-player-clubs:v1', $roster);
        $squad['players'][13] = 'sp-18';
        $send($squad)->assertOk();
        $squad['players'][14] = 'sp-16';
        $send($squad)->assertUnprocessable();
        $squad['players'][14] = 'sp-17';
        $send($squad)->assertOk();
        $squad['players'][14] = 'sp-15';
        $send($squad)->assertUnprocessable();
        $squad['players'][14] = 'sp-999';
        $send($squad)->assertUnprocessable()->assertJsonPath('message', 'Incoming player missing from roster.');
        $this->assertDatabaseCount('fantasy_entries', 4);
    }

    public function test_deletion_requires_confirmation_and_only_removes_the_authenticated_profile(): void
    {
        $delete = '/endpoints/auth/delete-profile';
        $api = '/endpoints/fantasy';
        $this->postJson($delete, ['confirmed' => true])->assertUnauthorized();
        $other = $this->login('other')->postJson("$api/sync", ['team' => 'Other', 'squad' => $this->lineup(21)])
            ->assertOk()->json('profileId');
        $league = $this->postJson("$api/leagues", ['name' => 'Other league'])->assertCreated()->json();
        $self = $this->login('self')->postJson("$api/sync", [
            'team' => 'Self', 'country' => 'BiH', 'squad' => $this->lineup(1),
        ])->assertOk()->json('profileId');
        $this->postJson("$api/leagues/join", ['code' => $league['code']])->assertOk();
        $this->postJson("$api/leagues", ['name' => 'Only me'])->assertCreated();
        $this->postJson($delete, ['confirmed' => false])->assertUnprocessable();
        $this->assertDatabaseCount('fantasy_managers', 2);
        $csrf = $this->getJson('/endpoints/auth/session')->json('csrf');
        $result = $this->postJson($delete, ['confirmed' => true, 'id' => $other, 'account' => hash('sha256', 'other')])
            ->assertOk()->assertJsonPath('account', null);
        $this->assertNotSame($csrf, $result->json('csrf'));
        $this->getJson("$api/overview")->assertUnauthorized();
        $this->assertDatabaseMissing('fantasy_managers', ['id' => $self]);
        $this->assertDatabaseMissing('fantasy_entries', ['manager_id' => $self]);
        $this->assertDatabaseMissing('fantasy_members', ['manager_id' => $self]);
        $this->assertDatabaseMissing('fantasy_leagues', ['name' => 'Only me']);
        $this->assertDatabaseHas('fantasy_entries', ['manager_id' => $other]);
        $this->login('other')->getJson("$api/managers/$self")->assertNotFound();
        $this->getJson("$api/overview")->assertJsonPath('world.count', 1)->assertJsonPath('leagues.0.count', 1);
    }

    public function test_deleting_a_league_owner_preserves_the_league_for_its_members(): void
    {
        $api = '/endpoints/fantasy';
        $this->login('owner')->postJson("$api/sync", ['team' => 'Owner'])->assertOk();
        $league = $this->postJson("$api/leagues", ['name' => 'Friends', 'mode' => 'fantacalcio'])->assertCreated()->json();
        $this->login('second')->postJson("$api/sync", ['team' => 'Second'])->assertOk();
        $this->login('first')->postJson("$api/sync", ['team' => 'First'])->assertOk();
        $this->postJson("$api/leagues/join", ['code' => $league['code']])->assertOk();
        $this->travel(1)->minute();
        $this->login('second')->postJson("$api/leagues/join", ['code' => $league['code']])->assertOk();
        $this->login('owner')->postJson('/endpoints/auth/delete-profile', ['confirmed' => true])->assertOk();
        $this->login('first')->getJson("$api/overview")->assertJsonPath('leagues.0.owner', true);
        $this->login('second')->getJson("$api/standings/".$league['id'])->assertOk()
            ->assertJsonPath('league.code', $league['code'])->assertJsonPath('league.mode', 'fantacalcio')
            ->assertJsonCount(2, 'rows');
    }

    public function test_stale_sessions_and_local_snapshots_cannot_recreate_or_replace_a_deleted_profile(): void
    {
        $sync = '/endpoints/fantasy/sync';
        $id = $this->login('same')->postJson($sync, ['team' => 'Original'])->assertOk()->json('profileId');
        $stale = $this->getJson('/endpoints/auth/session')->json('account');
        $this->postJson('/endpoints/auth/delete-profile', ['confirmed' => true])->assertOk();
        $this->withSession(['manager' => $stale])->postJson($sync, ['team' => 'Old tab'])->assertStatus(410);
        $this->login('same')->postJson($sync, ['team' => 'Old snapshot', 'profileId' => $id])->assertStatus(410);
        $this->assertDatabaseCount('fantasy_managers', 0);
        $this->login('same')->postJson($sync, ['team' => 'New', 'country' => 'Croatia'])->assertOk();
        $this->withSession(['manager' => $stale])->postJson('/endpoints/auth/delete-profile', ['confirmed' => true])->assertConflict();
        $this->login('same')->postJson($sync, ['team' => 'Old snapshot', 'profileId' => $id])->assertStatus(410);
        $this->assertDatabaseHas('fantasy_managers', ['team' => 'New', 'country' => 'Croatia']);
    }

    public function test_competition_country_is_confirmed_once_per_account_even_after_setup_reset(): void
    {
        $path = '/endpoints/fantasy/country';
        $sync = '/endpoints/fantasy/sync';
        $this->getJson($path)->assertUnauthorized();
        $this->login('manager')->getJson($path)->assertOk()->assertJsonPath('country', null);
        $this->postJson($sync, ['team' => 'Old team'])->assertOk();
        $this->postJson($sync, ['team' => 'Confirmed', 'country' => 'BiH'])->assertOk()
            ->assertJsonPath('country', 'BiH')->assertJsonPath('countries.BiH', 1);
        $this->postJson($sync, ['team' => 'Confirmed', 'country' => 'BiH'])->assertOk();
        $this->postJson($sync, ['team' => 'Changed', 'country' => 'Slovenia'])->assertConflict();
        $this->getJson('/endpoints/fantasy/standings/world')->assertJsonPath('rows.0.team', 'Confirmed');
        $this->postJson($sync, ['team' => 'Reset', 'country' => null])->assertOk()->assertJsonPath('country', 'BiH');
        $this->postJson($sync, ['team' => 'Another team'])->assertOk()->assertJsonPath('country', 'BiH');
        $this->getJson($path)->assertJsonPath('country', 'BiH');
    }

    public function test_managers_can_open_other_countries_and_only_the_public_fields_of_a_profile(): void
    {
        $api = '/endpoints/fantasy';
        $this->getJson("$api/managers/1")->assertUnauthorized();
        $crest = ['shape' => 'round', 'pattern' => 'sash', 'symbol' => 'ball', 'palette' => 'blue'];
        $this->login('other')->postJson("$api/sync", ['team' => 'Visitors', 'country' => 'Serbia', 'crest' => $crest])->assertOk();
        $league = $this->postJson("$api/leagues", ['name' => 'Private league'])->assertCreated()->json();
        $this->login('viewer')->postJson("$api/sync", ['team' => 'Home', 'country' => 'BiH'])
            ->assertOk()->assertJsonPath('countries.Serbia', 1)->assertJsonPath('countries.BiH', 1);
        $id = $this->getJson("$api/standings/Serbia")->assertOk()->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.crest', $crest)->assertJsonPath('rows.0.me', false)->json('rows.0.id');
        $this->getJson("$api/standings/Croatia")->assertOk()->assertJsonCount(0, 'rows');
        $this->getJson("$api/standings/Unknown")->assertNotFound();
        $this->getJson("$api/managers/9999")->assertNotFound();
        $this->getJson("$api/managers/$id")->assertOk()->assertExactJson([
            'team' => 'Visitors', 'country' => 'Serbia', 'crest' => $crest,
            'best' => null, 'points' => 0, 'rounds' => 0,
            'world' => ['rank' => null, 'count' => 2], 'national' => ['rank' => null, 'count' => 1],
        ])->assertDontSee($league['code']);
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
        $this->postJson('/endpoints/fantasy/leagues', ['name' => 'Cup', 'mode' => 'unknown'])->assertUnprocessable();
        $league = $this->postJson('/endpoints/fantasy/leagues', ['name' => 'Spring Cup'])
            ->assertCreated()->assertJsonPath('mode', 'classic')->json();
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{6}$/', $league['code']);
        $board = '/endpoints/fantasy/standings/'.$league['id'];
        $this->getJson($board)->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('league.code', $league['code'])
            ->assertJsonPath('league.mode', 'classic')->assertJsonMissingPath('schedule');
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

    public function test_fantacalcio_scores_each_duel_from_the_shared_lineup_without_changing_classic_points(): void
    {
        $api = '/endpoints/fantasy';
        $disk = Storage::fake('local');
        $start = CarbonImmutable::parse('2027-02-06 12:00:00', 'Europe/Sarajevo');
        $this->travelTo($start->subDay());
        foreach (config('football.leagues') as $id => $country) {
            $games = [];
            for ($week = 0; $week < 5; $week++) {
                $game = $id * 100 + $week;
                $games[] = [
                    'id' => $game, 'country' => $country, 'kickoff' => $start->addWeeks($week)->timestamp,
                    'homeScore' => 1, 'awayScore' => 0, 'status' => $week === 3 && $id === 170 ? 'live' : 'finished',
                ];
                if ($week !== 2 && $id === 222) {
                    $disk->put("football/lineups/$game.json", json_encode(['home' => ['starters' => [
                        ['playerId' => 'sp-1', 'position' => 'FWD', 'minutes' => 90, 'goals' => 1],
                        ['playerId' => 'sp-21', 'position' => 'MID', 'minutes' => 80],
                    ]]]));
                }
            }
            $disk->put("football/$id-next.json", json_encode($games));
        }

        $this->login('A')->postJson("$api/sync", ['team' => 'A', 'country' => 'BiH', 'squad' => $this->lineup(1)])->assertOk();
        $classic = $this->postJson("$api/leagues", ['name' => 'Classic', 'mode' => 'classic'])->assertCreated()->json();
        $duel = $this->postJson("$api/leagues", ['name' => 'Duels', 'mode' => 'fantacalcio'])
            ->assertCreated()->assertJsonPath('mode', 'fantacalcio')->json();
        $board = "$api/standings/".$duel['id'];
        $this->getJson($board)->assertOk()->assertJsonCount(0, 'schedule')->assertJsonPath('rows.0.rank', null);
        $this->login('B')->postJson("$api/sync", ['team' => 'B', 'country' => 'BiH', 'squad' => $this->lineup(21)])->assertOk();
        $this->getJson($board)->assertNotFound();
        foreach ([$classic, $duel] as $league) {
            $this->postJson("$api/leagues/join", ['code' => $league['code'], 'mode' => 'classic'])->assertOk();
        }
        $this->getJson($board)->assertJsonPath('league.mode', 'fantacalcio')->assertJsonCount(5, 'schedule')
            ->assertJsonPath('schedule.0.status', 'scheduled')->assertJsonPath('schedule.0.matches.0.homeScore', null);

        // A change at kickoff takes effect in the following round.
        $this->travelTo($start);
        $this->postJson("$api/sync", ['team' => 'B', 'squad' => $this->lineup(1)])->assertOk();
        $this->travelTo($start->addWeeks(3)->addHours(3));
        $this->postJson("$api/leagues/join", ['code' => $duel['code']])->assertJsonPath('joined', false);
        $this->getJson($board)->assertOk()->assertJsonPath('rows.0.team', 'A')
            ->assertJsonPath('rows.0.points', 4)->assertJsonPath('rows.0.rounds', 2)
            ->assertJsonPath('rows.0.wins', 1)->assertJsonPath('rows.0.draws', 1)
            ->assertJsonPath('rows.1.points', 1)->assertJsonPath('rows.1.losses', 1)
            ->assertJsonPath('rows.1.fantasyPoints', 30)
            ->assertJsonPath('schedule.0.matches.0.homeScore', 12)->assertJsonPath('schedule.0.matches.0.awayScore', 6)
            ->assertJsonPath('schedule.1.matches.0.awayScore', 12)->assertJsonPath('schedule.2.status', 'pending')
            ->assertJsonPath('schedule.3.status', 'live')->assertJsonPath('schedule.3.matches.0.awayScore', 12)
            ->assertJsonPath('schedule.4.status', 'scheduled')->assertJsonMissingPath('rows.0.joined_at');
        $this->getJson("$api/overview")->assertJsonPath('points', 30)->assertJsonPath('leagues.0.rank', 2)
            ->assertJsonPath('roundPoints.1', 6)->assertJsonPath('roundPoints.2', 12)
            ->assertJsonMissingPath('roundPoints.3')->assertJsonPath('roundPoints.4', 12)
            ->assertJsonPath('leagues.0.mode', 'fantacalcio')->assertJsonPath('leagues.1.mode', 'classic');
        foreach (['world', 'BiH', $classic['id']] as $scope) {
            $this->getJson("$api/standings/$scope")->assertJsonPath('rows.0.points', 36)
                ->assertJsonPath('rows.1.points', 30)->assertJsonMissingPath('schedule')->assertJsonMissingPath('rows.0.wins');
        }

        $this->login('C')->postJson("$api/sync", ['team' => 'C'])->assertOk();
        $this->postJson("$api/leagues/join", ['code' => $duel['code']])->assertOk();
        $this->getJson($board)->assertJsonCount(3, 'rows')->assertJsonPath('rows.0.points', 4)
            ->assertJsonPath('rows.2.rank', null)->assertJsonPath('schedule.3.bye', null)
            ->assertJsonPath('schedule.4.bye', 1);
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
        $id = $this->getJson('/endpoints/fantasy/standings/Serbia')->assertJsonPath('rows.0.rank', 1)->json('rows.0.id');
        $this->getJson('/endpoints/fantasy/managers/'.$id)->assertOk()->assertJsonPath('world.rank', 3)
            ->assertJsonPath('national.rank', 1)->assertJsonPath('points', 6);
    }
}

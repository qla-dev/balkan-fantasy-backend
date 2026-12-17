<?php

namespace Tests\Feature;

use App\Football\MatchData;
use App\Football\PlayerDirectory;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PlayerDirectoryTest extends TestCase
{
    public function test_archive_does_not_expand_the_pricing_window(): void
    {
        $fixtures = [];
        foreach (range(1, 31) as $id) {
            $fixtures[$id] = ['country' => 'BiH', 'kickoff' => $id, 'status' => 'finished'];
        }
        $fixtures[32] = ['country' => 'Croatia', 'kickoff' => 1, 'status' => 'finished'];
        $fixtures[33] = ['country' => 'BiH', 'kickoff' => 32, 'status' => 'notstarted'];
        $recent = PlayerDirectory::recentFixtures($fixtures);
        $this->assertCount(32, $recent);
        $this->assertArrayNotHasKey(1, $recent);
        $this->assertArrayHasKey(32, $recent);
        $this->assertArrayHasKey(33, $recent);
    }

    public function test_recent_squads_merge_by_id_and_survive_restart(): void
    {
        Storage::fake('local');
        $fixtures = [];
        foreach ([1, 2, 3] as $id) {
            $fixtures[$id] = ['id' => $id, 'status' => 'finished', 'home' => $id === 1 ? 'Former' : 'New',
                'away' => 'Opponent', 'league' => 'League', 'country' => 'BiH', 'kickoff' => $id * 100];
        }
        $directory = new PlayerDirectory($fixtures);
        $this->assertSame([3, 2, 1], $directory->missing($fixtures));
        $player = ['id' => 17, 'name' => 'Player', 'position' => 'M'];
        foreach ([3, 1, 2] as $id) {
            $directory->record($fixtures[$id], MatchData::lineups(['home' => ['players' => [
                ['player' => $player, 'substitute' => $id === 2, 'shirtNumber' => $id,
                    'statistics' => ['minutesPlayed' => $id, 'goals' => 0]],
                ['player' => ['id' => 23, 'name' => 'Missing position']],
            ]]]));
        }
        $directory = new PlayerDirectory($fixtures);
        $this->assertSame([], $directory->missing($fixtures));
        $clubs = $directory->clubs($fixtures);
        $this->assertCount(1, $clubs);
        $this->assertSame('New', $clubs[0]['name']);
        $player = $clubs[0]['players'][0];
        $this->assertSame([3, 2], array_column($player['recent'], 'id'));
        $this->assertGreaterThanOrEqual(4.5, $player['price']);
        $this->assertLessThanOrEqual(11.5, $player['price']);
        $this->assertSame([
            'id' => 'sp-17', 'name' => 'Player', 'webName' => 'Player', 'position' => 'MID',
            'shirtNumber' => 3, 'matchId' => 3, 'kickoff' => 300, 'starts' => 1, 'selections' => 2,
            'minutes' => 3, 'goals' => 0,
            'marketValueEur' => null,
        ], array_diff_key($player, ['price' => true, 'recent' => true]));
    }

    public function test_only_confirmed_live_lineups_enter_the_pool_and_corrections_replace_them(): void
    {
        Storage::fake('local');
        $match = ['id' => 1, 'status' => 'inprogress', 'home' => 'Home', 'away' => 'Away',
            'league' => 'League', 'country' => 'BiH', 'kickoff' => 100];
        $fixtures = [1 => $match];
        $directory = new PlayerDirectory($fixtures);
        $lineups = MatchData::lineups(['away' => ['players' => [
            ['player' => ['id' => 12, 'name' => 'Player', 'position' => 'D']],
        ]]]);
        $this->assertFalse($directory->record($match, $lineups));
        $lineups['confirmed'] = true;
        $this->assertTrue($directory->record($match, $lineups));
        $this->assertFalse($directory->record($match, $lineups));
        $lineups['away']['starters'][0]['playerId'] = 'sp-2';
        $this->assertTrue($directory->record($match, $lineups));
        $this->assertSame(['sp-2'], array_column($directory->clubs($fixtures)[0]['players'], 'id'));
        Storage::disk('local')->assertMissing('football/lineups/1.json');
    }
}

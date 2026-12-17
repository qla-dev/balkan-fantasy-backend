<?php

namespace Tests\Unit;

use App\Football\MatchData;
use PHPUnit\Framework\TestCase;

class MatchDataTest extends TestCase
{
    public function test_sparse_updates_do_not_erase_clock_or_other_team_and_old_changes_are_ignored(): void
    {
        $start = ['id' => 13, 'homeScore' => 0, 'awayScore' => 1, 'status' => 'inprogress', 'clock' => 200];
        $update = MatchData::mergeScore($start, ['changes.changeTimestamp' => 450, 'homeScore.current' => 1]);
        $this->assertSame(1, $update['homeScore']);
        $this->assertSame(1, $update['awayScore']);
        $this->assertSame(200, $update['clock']);
        $this->assertSame($update, MatchData::mergeScore($update, ['changes.changeTimestamp' => 449, 'homeScore.current' => 0]));
        $corrected = MatchData::mergeScore($update, ['changes.changeTimestamp' => 451, 'homeScore.current' => 0, 'status.type' => 'finished']);
        $this->assertSame('finished', $corrected['status']);
        $this->assertSame(0, $corrected['homeScore']);
    }

    public function test_snapshots_include_assists_and_added_time_and_allow_retractions(): void
    {
        $goal = ['id' => 20, 'isHome' => false, 'incidentType' => 'goal', 'time' => 45, 'addedTime' => 2, 'player' => ['id' => 7, 'name' => 'A'], 'assist1' => ['id' => 9, 'name' => 'B']];
        $events = MatchData::incidents([$goal, ['incidentType' => 'period']]);
        $this->assertSame(['goal', 'assist'], array_column($events, 'type'));
        $this->assertSame(['sp-7', 'sp-9'], array_column($events, 'playerId'));
        $this->assertFalse($events[0]['home']);
        $this->assertSame(2, $events[0]['added']);
        $this->assertSame([], MatchData::incidents([]));
    }

    public function test_statistics_use_the_correct_half_and_preserve_missing_values(): void
    {
        $result = MatchData::statistics([['period' => '2ND', 'groups' => [['statisticsItems' => [
            ['key' => 'ballPossession', 'home' => '60%', 'away' => '40%'],
            ['key' => 'shotsOnGoal', 'home' => '0', 'away' => '5'],
            ['key' => 'passes', 'home' => '-', 'away' => '-'],
        ]]]]]);
        $this->assertSame(['second' => ['possession' => ['home' => 60.0, 'away' => 40.0], 'shotsOnTarget' => ['home' => 0.0, 'away' => 5.0]]], $result);
    }

    public function test_roster_does_not_invent_statistics_or_return_raw_player_records(): void
    {
        $data = MatchData::lineups(['home' => ['players' => [
            ['player' => ['id' => 9, 'name' => 'A', 'position' => 'G', 'dateOfBirthTimestamp' => 100], 'statistics' => ['saves' => 0, 'minutesPlayed' => 90]],
            ['player' => ['id' => 10, 'name' => 'B'], 'substitute' => true],
        ]]]);
        $this->assertSame('GKP', $data['home']['starters'][0]['position']);
        $this->assertSame(0, $data['home']['starters'][0]['saves']);
        $this->assertArrayNotHasKey('dateOfBirthTimestamp', $data['home']['starters'][0]);
        $this->assertArrayNotHasKey('minutes', $data['home']['substitutes'][0]);
        $this->assertEmpty($data['away']['starters']);
    }
}

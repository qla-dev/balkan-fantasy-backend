<?php

namespace Tests\Unit;

use App\Football\FantasyPricing;
use App\Football\MatchData;
use PHPUnit\Framework\TestCase;

class FantasyPricingTest extends TestCase
{
    public function test_only_positive_eur_estimates_are_kept_in_the_lineup(): void
    {
        $sample = static fn ($value, $currency) => ['player' => [
            'id' => 9, 'name' => 'A', 'position' => 'G',
            'proposedMarketValueRaw' => compact('value', 'currency'),
        ]];
        $rows = MatchData::lineups(['home' => ['players' => [
            $sample(740000, 'EUR'), $sample(420000, 'USD'), $sample(0, 'EUR'),
        ]]]);
        $this->assertSame([740000], array_column($rows['home']['starters'], 'marketValueEur'));
    }

    public function test_missing_price_uses_median_privately_and_missing_rating_is_neutral(): void
    {
        $rows = [['id' => 1, 'started' => true, 'minutes' => 75]];
        $base = ['position' => 'MID', 'recent' => $rows];
        $players = [
            $base + ['marketValueEur' => 100000],
            $base + ['marketValueEur' => 500000],
            $base + ['marketValueEur' => null],
            ['position' => 'MID', 'marketValueEur' => 300000, 'recent' => [$rows[0] + ['rating' => 6.8]]],
        ];
        $list = FantasyPricing::apply([['league' => 'Test', 'players' => $players]], [[1 => [1, 1]]])[0]['players'];
        $this->assertNull($list[2]['marketValueEur']);
        $this->assertSame($list[3]['price'], $list[2]['price']);
        $this->assertGreaterThan($list[0]['price'], $list[2]['price']);
        $this->assertLessThan($list[1]['price'], $list[2]['price']);
    }

    public function test_playing_time_contributions_ratings_and_club_results_influence_price(): void
    {
        $baseline = ['id' => 1, 'started' => true, 'minutes' => 65];
        $calculate = static function (array $changes = [], array $result = [1, 1]) use ($baseline) {
            $player = ['position' => 'FWD', 'marketValueEur' => 250000, 'recent' => [array_replace($baseline, $changes)]];

            return FantasyPricing::apply([['league' => 'Test', 'players' => [$player]]], [[1 => $result]])[0]['players'][0]['price'];
        };
        foreach ([['minutes' => 90], ['rating' => 9.5], ['goals' => 1], ['assists' => 2]] as $increase) {
            $this->assertGreaterThan($calculate(), $calculate($increase));
        }
        $this->assertGreaterThan($calculate([], [0, 1]), $calculate([], [1, 0]));
    }

    public function test_positions_have_distinct_price_limits_even_at_extreme_values(): void
    {
        foreach (['GKP' => [4, 6.5], 'DEF' => [4, 8], 'MID' => [4.5, 11.5], 'FWD' => [4.5, 12.5]] as $position => [$floor, $ceiling]) {
            $player = ['position' => $position, 'marketValueEur' => 999999999, 'recent' => [[
                'id' => 5, 'started' => true, 'minutes' => 120, 'rating' => 10, 'goals' => 8,
            ]]];
            $result = FantasyPricing::apply([['league' => 'Test', 'players' => [$player]]], [[5 => [8, 0]]]);
            $this->assertEquals($ceiling, $result[0]['players'][0]['price']);
            $player['marketValueEur'] = 100;
            $player['recent'] = [];
            $result = FantasyPricing::apply([['league' => 'Test', 'players' => [$player]]], [[5 => [0, 1]]]);
            $this->assertEquals($floor, $result[0]['players'][0]['price']);
        }
    }
}

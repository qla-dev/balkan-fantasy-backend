<?php

namespace App\Football;

final class FantasyPricing
{
    // Fantasy millions. Market estimates are in EUR and only enter the model after normalization.
    private const BANDS = [
        'GKP' => [4.0, 6.5], 'DEF' => [4.0, 8.0],
        'MID' => [4.5, 11.5], 'FWD' => [4.5, 12.5],
    ];

    public static function apply(array $clubs, array $results): array
    {
        $values = [];
        foreach ($clubs as $club) {
            foreach ($club['players'] as $player) {
                if ($player['marketValueEur'] > 0) {
                    $values[$club['league']][] = $player['marketValueEur'];
                }
            }
        }
        $medians = [];
        foreach ($values as $league => $amounts) {
            sort($amounts, SORT_NUMERIC);
            $mid = intdiv(count($amounts), 2);
            $medians[$league] = ($amounts[$mid] + $amounts[intdiv(count($amounts) - 1, 2)]) / 2;
        }

        $output = [];
        foreach ($clubs as $key => $club) {
            $matches = $results[$key] ?? [];
            $points = $played = 0;
            foreach ($matches as [$scored, $conceded]) {
                if ($scored === null || $conceded === null) {
                    continue;
                }
                $points += $scored > $conceded ? 3 : ($scored === $conceded ? 1 : 0);
                $played++;
            }
            // Two average matches temper the influence of a single result.
            $form = ($points + 3) / (3 * ($played + 2));
            $median = $medians[$club['league']] ?? null;
            $club['games'] = count($matches);
            $club['players'] = array_values(array_map(
                fn ($p) => [...$p, 'price' => self::price($p, $matches, $form, $median)],
                $club['players']
            ));
            $output[] = $club;
        }

        return $output;
    }

    private static function price(array $p, array $matches, float $club, ?float $median): float
    {
        $position = $p['position'];
        [$floor, $ceiling] = self::BANDS[$position];
        $games = count($matches);
        $estimate = $p['marketValueEur'] ?? $median;
        $market = $estimate ? self::unit(log($estimate / 50000) / log(80)) : 0.5;
        $league = $median ? self::unit(log($median / 80000) / log(8)) : 0.5;
        $time = $appearances = $goals = $assists = $clean = $saves = 0;
        $ratings = [];
        foreach ($p['recent'] as $row) {
            $minutes = $row['minutes'] ?? null;
            $time += $minutes === null ? ($row['started'] ? 0.8 : 0) : self::unit($minutes / 90);
            $appearances += ($row['started'] || $minutes > 0) ? 1 : 0;
            $goals += $row['goals'] ?? 0;
            $assists += $row['assists'] ?? 0;
            $saves += $row['saves'] ?? 0;
            if ($minutes >= 60 && ($matches[$row['id']][1] ?? null) === 0) {
                $clean++;
            }
            if (($row['rating'] ?? 0) > 0) {
                $ratings[] = $row['rating'];
            }
        }
        $usage = $games ? (0.75 * $time + 0.25 * $appearances) / $games : 0.5;
        // Missing ratings get neutral weight. Two neutral games smooth small samples.
        $rating = self::unit(0.5 + (array_sum($ratings) - 6.8 * count($ratings)) / (1.6 * (count($ratings) + 2)));
        $attack = $goals + 0.75 * $assists;
        $production = match ($position) {
            'GKP' => $clean + $saves / 10 + $attack,
            'DEF' => $clean + 1.4 * $attack,
            'MID' => 1.3 * $attack,
            'FWD' => $attack,
        };
        $impact = self::unit($production / max(3, 0.75 * $games));
        $score = 0.46 * $market + 0.17 * $usage + 0.10 * $rating + 0.15 * $impact + 0.07 * $club + 0.05 * $league;

        return round($floor + ($ceiling - $floor) * self::unit(($score - 0.16) / 0.66), 1);
    }

    private static function unit(float $value): float
    {
        return max(0, min(1, $value));
    }
}

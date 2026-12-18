<?php

namespace App\Football;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

final class FantasyResults
{
    // Same Saturday-to-Friday weeks and spring restart as services/gameweeks.ts.
    public function rounds(): array
    {
        return Cache::remember('fantasy:gameweeks:2026-27:v2', 120, function () {
            $weeks = [];
            foreach (FixtureDirectory::load() as $game) {
                if (in_array($game['status'], ['postponed', 'canceled', 'cancelled', 'abandoned'], true)) {
                    continue;
                }
                $week = CarbonImmutable::createFromTimestamp($game['kickoff'], 'Europe/Sarajevo')
                    ->startOfWeek(CarbonImmutable::SATURDAY)->toDateString();
                if ($week >= '2027-01-23') {
                    $weeks[$week][] = $game;
                }
            }
            ksort($weeks);
            $rounds = [];
            $started = false;
            foreach ($weeks as $games) {
                if (! $started && array_diff(['BiH', 'Croatia', 'Serbia', 'Slovenia'], array_column($games, 'country'))) {
                    continue;
                }
                $started = true;
                $deadline = min(array_column($games, 'kickoff'));
                $number = count($rounds) + 1;
                if ($deadline > now()->timestamp) {
                    $rounds[$number] = ['deadline' => $deadline, 'status' => 'scheduled', 'points' => []];

                    continue;
                }
                $points = [];
                $finished = true;
                foreach ($games as $game) {
                    if ($game['status'] !== 'finished') {
                        $finished = false;

                        continue;
                    }
                    $lineups = Storage::disk('local')->json("football/lineups/{$game['id']}.json");
                    if (! $lineups) {
                        continue;
                    }
                    foreach (['home' => 'away', 'away' => 'home'] as $side => $other) {
                        $conceded = $game[$other.'Score'] ?? null;
                        foreach (['starters', 'substitutes'] as $group) {
                            foreach ($lineups[$side][$group] ?? [] as $p) {
                                if (! isset($p['playerId'], $p['position'], $p['minutes']) || $p['minutes'] <= 0) {
                                    continue;
                                }
                                $id = $p['playerId'];
                                $points[$id] = ($points[$id] ?? 0) + $this->points($p, $conceded);
                            }
                        }
                    }
                }
                $status = $finished ? ($points ? 'finished' : 'pending') : 'live';
                $rounds[$number] = compact('deadline', 'points', 'status');
            }

            return $rounds;
        });
    }

    private function points(array $player, ?int $conceded): int
    {
        $position = $player['position'];
        $defensive = in_array($position, ['GKP', 'DEF'], true);
        $playedHour = $player['minutes'] >= 60;
        $points = $playedHour ? 2 : 1;
        $points += ($player['goals'] ?? 0) * ($defensive ? 6 : ($position === 'MID' ? 5 : 4));
        $points += 3 * ($player['assists'] ?? 0);
        if ($playedHour && $conceded === 0) {
            $points += $defensive ? 4 : ($position === 'MID' ? 1 : 0);
        }
        if ($defensive && $conceded !== null) {
            $points -= intdiv($conceded, 2);
        }
        if ($position === 'GKP') {
            $points += intdiv($player['saves'] ?? 0, 3);
        }

        return $points;
    }

    // Only a submission received before the first kickoff can score that round.
    public function totals(array $rounds, iterable $entries): array
    {
        $history = [];
        foreach ($entries as $entry) {
            $history[$entry->manager_id][] = $entry;
        }
        $totals = [];
        foreach ($history as $manager => $submissions) {
            $index = 0;
            $lineup = null;
            foreach ($rounds as $number => $round) {
                if (! $round['points']) {
                    continue;
                }
                while (isset($submissions[$index]) && $submissions[$index]->submitted_at < $round['deadline']) {
                    $lineup = json_decode($submissions[$index++]->squad, true, flags: JSON_THROW_ON_ERROR);
                }
                $points = $round['points'];
                if (! $lineup) {
                    continue;
                }
                $captain = isset($points[$lineup['captain']]) ? $lineup['captain'] : $lineup['vice'];
                $count = $lineup['chip'] === 'BENCH_BOOST' ? 15 : 11;
                $score = 0;
                foreach (array_slice($lineup['players'], 0, $count) as $id) {
                    $multiplier = $id !== $captain ? 1 : ($lineup['chip'] === 'TRIPLE_CAPTAIN' ? 3 : 2);
                    $score += ($points[$id] ?? 0) * $multiplier;
                }
                $totals[$manager][$number] = max(0, $score);
            }
        }

        return $totals;
    }
}

<?php

namespace App\Football;

use Illuminate\Support\Facades\Storage;

final class PlayerDirectory
{
    private array $lineups = [];

    public static function recentFixtures(array $fixtures): array
    {
        uasort($fixtures, fn ($a, $b) => $b['kickoff'] <=> $a['kickoff']);
        $counts = [];
        foreach ($fixtures as $id => $match) {
            if ($match['status'] !== 'finished') {
                continue;
            }
            $league = $match['country'];
            $counts[$league] = ($counts[$league] ?? 0) + 1;
            if ($counts[$league] > 30) {
                unset($fixtures[$id]);
            }
        }

        return $fixtures;
    }

    public function __construct(array $fixtures)
    {
        $disk = Storage::disk('local');
        foreach ($fixtures as $id => $fixture) {
            if ($fixture['status'] === 'finished' && $disk->exists("football/lineups/$id.json")) {
                $this->lineups[$id] = $disk->json("football/lineups/$id.json");
            }
        }
    }

    public function missing(array $fixtures): array
    {
        $pending = array_filter($fixtures, fn ($match) => $match['status'] === 'finished'
            && ($this->lineups[$match['id']]['version'] ?? 1) < 3);
        uasort($pending, fn ($a, $b) => $b['kickoff'] <=> $a['kickoff']);

        return array_keys($pending);
    }

    public function record(array $match, array $lineups): bool
    {
        $id = $match['id'];
        $finished = $match['status'] === 'finished';
        if ((! $finished && ! $lineups['confirmed']) || (! $lineups['home']['starters'] && ! $lineups['away']['starters'])) {
            return false;
        }
        if ($finished) {
            Storage::disk('local')->put("football/lineups/$id.json", json_encode($lineups, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        }
        if (($this->lineups[$id] ?? null) === $lineups) {
            return false;
        }
        $this->lineups[$id] = $lineups;

        return true;
    }

    public function clubs(array $fixtures): array
    {
        // A newer selection supersedes a former club even when frames arrive out of order.
        uasort($fixtures, fn ($a, $b) => $b['kickoff'] <=> $a['kickoff']);
        $clubs = $owners = $results = [];
        foreach ($fixtures as $match) {
            $lineup = $this->lineups[$match['id']] ?? null;
            if (! $lineup) {
                continue;
            }
            foreach (['home', 'away'] as $side) {
                $name = $match[$side];
                $club = $match['country'].'/'.$name;
                $finished = $match['status'] === 'finished';
                if ($finished && ($lineup[$side]['starters'] || $lineup[$side]['substitutes'])) {
                    $results[$club][$match['id']] = [
                        $match[$side.'Score'] ?? null,
                        $match[$side === 'home' ? 'awayScore' : 'homeScore'] ?? null,
                    ];
                }
                foreach (['starters', 'substitutes'] as $group) {
                    foreach ($lineup[$side][$group] as $entry) {
                        $id = $entry['playerId'];
                        if (! isset($entry['position']) || ! trim($entry['name']) || ($owners[$id] ?? $club) !== $club) {
                            continue;
                        }
                        $owners[$id] = $club;
                        $clubs[$club] ??= [
                            'name' => $name, 'country' => $match['country'], 'league' => $match['league'], 'players' => [],
                        ];
                        $clubs[$club]['players'][$id] ??= [
                            'id' => $id, 'name' => $entry['name'], 'webName' => $entry['webName'],
                            'position' => $entry['position'], 'shirtNumber' => $entry['shirtNumber'] ?? null,
                            'matchId' => $match['id'], 'kickoff' => $match['kickoff'], 'starts' => 0, 'selections' => 0,
                            ...array_intersect_key($entry, array_flip(['minutes', 'goals', 'assists', 'rating'])),
                        ];
                        $player = &$clubs[$club]['players'][$id];
                        $player['selections']++;
                        if ($group === 'starters') {
                            $player['starts']++;
                        }
                        $player['marketValueEur'] ??= $entry['marketValueEur'] ?? null;
                        $player['recent'] ??= [];
                        if ($finished) {
                            $player['recent'][] = [
                                'id' => $match['id'], 'started' => $group === 'starters',
                                ...array_intersect_key($entry, array_flip(['minutes', 'rating', 'goals', 'assists', 'saves'])),
                            ];
                        }
                        unset($player);
                    }
                }
            }
        }

        return FantasyPricing::apply($clubs, $results);
    }
}

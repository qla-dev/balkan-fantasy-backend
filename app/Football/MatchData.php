<?php

namespace App\Football;

final class MatchData
{
    public static function fixture(array $event, string $country): array
    {
        return [
            'id' => $event['id'],
            'country' => $country,
            'league' => $event['tournament']['uniqueTournament']['name'],
            'round' => $event['roundInfo']['round'] ?? null,
            'kickoff' => $event['startTimestamp'],
            'status' => $event['status']['type'],
            'description' => $event['status']['description'] ?? '',
            'home' => $event['homeTeam']['name'],
            'away' => $event['awayTeam']['name'],
            'homeScore' => $event['homeScore']['current'] ?? null,
            'awayScore' => $event['awayScore']['current'] ?? null,
            'clock' => $event['time']['currentPeriodStartTimestamp'] ?? null,
            'initial' => $event['time']['initial'] ?? null,
        ];
    }

    public static function mergeScore(array $fixture, array $data): array
    {
        $stamp = $data['changes.changeTimestamp'] ?? null;
        if ($stamp && $stamp < ($fixture['changed'] ?? 0)) {
            return $fixture;
        }
        foreach ([
            'homeScore.current' => 'homeScore', 'awayScore.current' => 'awayScore',
            'status.type' => 'status', 'status.description' => 'description',
            'time.currentPeriodStartTimestamp' => 'clock', 'time.initial' => 'initial',
            'startTimestamp' => 'kickoff', 'changes.changeTimestamp' => 'changed',
        ] as $field => $key) {
            if (array_key_exists($field, $data)) {
                $fixture[$key] = $data[$field];
            }
        }

        return $fixture;
    }

    // A snapshot replaces the entire timeline, including any corrections after VAR.
    public static function incidents(array $rows): array
    {
        $events = [];
        foreach ($rows as $index => $row) {
            $class = $row['incidentClass'] ?? '';
            $kind = match ($row['incidentType'] ?? '') {
                'goal' => $class === 'ownGoal' ? 'own_goal' : 'goal',
                'card' => $class === 'yellow' ? 'yellow_card' : (in_array($class, ['red', 'yellowRed']) ? 'red_card' : null),
                'substitution' => 'substitution',
                'varDecision' => 'var_check',
                'inGamePenalty' => $class === 'missed' ? 'penalty_miss' : null,
                default => null,
            };
            if (! $kind || ! isset($row['isHome'], $row['time'])) {
                continue;
            }
            $player = $row['player'] ?? $row['playerIn'] ?? [];
            $event = [
                'id' => (string) ($row['id'] ?? "$kind-$index"),
                'type' => $kind,
                'minute' => $row['time'],
                'added' => $row['addedTime'] ?? 0,
                'home' => $row['isHome'],
                'playerId' => 'sp-'.($player['id'] ?? ''),
                'playerName' => $player['name'] ?? $row['playerName'] ?? $row['text'] ?? '–',
                'detail' => $row['playerOut']['name'] ?? $row['reason'] ?? null,
            ];
            $events[] = $event;
            if ($kind === 'goal' && isset($row['assist1']['name'])) {
                $events[] = array_replace($event, [
                    'type' => 'assist', 'id' => $event['id'].'-assist',
                    'playerId' => 'sp-'.($row['assist1']['id'] ?? ''),
                    'playerName' => $row['assist1']['name'], 'detail' => null,
                ]);
            }
        }

        return $events;
    }

    public static function statistics(array $rows): array
    {
        $periods = [];
        $keys = [
            'ballPossession' => 'possession', 'expectedGoals' => 'expectedGoals',
            'bigChanceCreated' => 'bigChances', 'totalShotsOnGoal' => 'shots',
            'shotsOnGoal' => 'shotsOnTarget', 'cornerKicks' => 'corners', 'fouls' => 'fouls',
            'passes' => 'passes', 'offsides' => 'offsides', 'goalkeeperSaves' => 'saves',
            'yellowCards' => 'yellow', 'redCards' => 'red',
        ];
        foreach ($rows as $row) {
            $period = ['ALL' => 'match', '1ST' => 'first', '2ND' => 'second'][$row['period']] ?? null;
            if (! $period) {
                continue;
            }
            foreach ($row['groups'] ?? [] as $group) {
                foreach ($group['statisticsItems'] ?? [] as $item) {
                    $key = $keys[$item['key'] ?? ''] ?? null;
                    $home = rtrim((string) ($item['home'] ?? ''), '%');
                    $away = rtrim((string) ($item['away'] ?? ''), '%');
                    if ($key && is_numeric($home) && is_numeric($away)) {
                        $periods[$period][$key] = ['home' => (float) $home, 'away' => (float) $away];
                    }
                }
            }
        }

        return $periods;
    }

    public static function lineups(array $data): array
    {
        $result = ['confirmed' => $data['confirmed'] ?? false, 'version' => 3];
        foreach (['home', 'away'] as $side) {
            $team = $data[$side] ?? [];
            $roster = ['starters' => [], 'substitutes' => [], 'missing' => []];
            foreach (['playerColor' => 'outfield', 'goalkeeperColor' => 'goalkeeper'] as $key => $role) {
                foreach (['primary', 'number', 'outline'] as $part) {
                    $hex = ltrim((string) ($team[$key][$part] ?? ''), '#');
                    if (preg_match('/^[0-9a-f]{6}$/i', $hex)) {
                        $roster['kits'][$role][$part] = '#'.strtoupper($hex);
                    }
                }
            }
            foreach (['players', 'missingPlayers'] as $group) {
                foreach ($team[$group] ?? [] as $row) {
                    $p = $row['player'] ?? [];
                    if (! isset($p['id'], $p['name'])) {
                        continue;
                    }
                    $list = $group === 'missingPlayers' ? 'missing' : (($row['substitute'] ?? false) ? 'substitutes' : 'starters');
                    $stats = $row['statistics'] ?? [];
                    $estimate = $p['proposedMarketValueRaw'] ?? null;
                    $eur = ($estimate['currency'] ?? $p['marketValueCurrency'] ?? null) === 'EUR'
                        && is_numeric($estimate['value'] ?? null) && $estimate['value'] > 0 ? (int) $estimate['value'] : null;
                    $roster[$list][] = array_filter([
                        'marketValueEur' => $eur,
                        'playerId' => 'sp-'.$p['id'], 'name' => $p['name'], 'webName' => $p['shortName'] ?? $p['name'],
                        'position' => ['G' => 'GKP', 'D' => 'DEF', 'M' => 'MID', 'F' => 'FWD'][$row['position'] ?? $p['position'] ?? ''] ?? null,
                        'shirtNumber' => $row['shirtNumber'] ?? null, 'captain' => $row['captain'] ?? false,
                        'minutes' => $stats['minutesPlayed'] ?? null, 'rating' => $stats['rating'] ?? null,
                        'goals' => $stats['goals'] ?? null, 'assists' => $stats['goalAssist'] ?? null,
                        'saves' => $stats['saves'] ?? null, 'shotsOnTarget' => $stats['onTargetScoringAttempt'] ?? null,
                        'passes' => $stats['totalPass'] ?? null, 'tackles' => $stats['totalTackle'] ?? null,
                    ], static fn ($value) => $value !== null);
                }
            }
            $result[$side] = $roster;
        }

        return $result;
    }
}

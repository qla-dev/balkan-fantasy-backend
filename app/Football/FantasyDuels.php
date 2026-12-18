<?php

namespace App\Football;

final class FantasyDuels
{
    /** Use the same numbered gameweeks and pre-deadline scores as the classic table. */
    public static function board(array $rows, array $joined, array $rounds, array $totals, bool $withSchedule): array
    {
        $table = [];
        foreach ($rows as $row) {
            $table[$row['id']] = [
                ...$row, 'fantasyPoints' => $row['points'], 'points' => 0, 'rounds' => 0,
                'wins' => 0, 'draws' => 0, 'losses' => 0,
            ];
        }

        // A late join starts a new rotation at the next deadline. Standings never seed pairings.
        $joined = array_intersect_key($joined, $table);
        ksort($joined);
        $previous = [];
        $schedule = [];
        foreach ($rounds as $number => $round) {
            $finished = $round['status'] === 'finished';
            if (! $withSchedule && $round['status'] === 'scheduled') {
                break;
            }
            $members = array_keys(array_filter($joined, fn ($at) => $at < $round['deadline']));
            if (count($members) < 2) {
                continue;
            }
            if ($previous !== $members) {
                $previous = $members;
                $ring = $members;
                if (count($ring) % 2) {
                    $ring[] = null;
                }
            }

            $matches = [];
            $bye = null;
            for ($i = 0, $j = count($ring) - 1; $i < $j; $i++, $j--) {
                $home = $ring[$i];
                $away = $ring[$j];
                if ($home === null || $away === null) {
                    $bye = $home ?? $away;

                    continue;
                }
                $homeScore = $round['points'] ? ($totals[$home][$number] ?? 0) : null;
                $awayScore = $round['points'] ? ($totals[$away][$number] ?? 0) : null;
                if ($finished) {
                    $table[$home]['rounds']++;
                    $table[$away]['rounds']++;
                    if ($homeScore === $awayScore) {
                        $table[$home]['draws']++;
                        $table[$away]['draws']++;
                    } else {
                        [$winner, $loser] = $homeScore > $awayScore ? [$home, $away] : [$away, $home];
                        $table[$winner]['wins']++;
                        $table[$loser]['losses']++;
                    }
                }
                if ($withSchedule) {
                    $matches[] = compact('home', 'away', 'homeScore', 'awayScore');
                }
            }
            if ($withSchedule) {
                $schedule[] = [
                    'round' => $number, 'deadline' => $round['deadline'], 'status' => $round['status'],
                    'matches' => $matches, 'bye' => $bye,
                ];
            }
            // Circle method: fix the first team and rotate all others, including the bye.
            $last = array_pop($ring);
            array_splice($ring, 1, 0, [$last]);
        }

        foreach ($table as $id => $row) {
            $table[$id]['points'] = 3 * $row['wins'] + $row['draws'];
        }
        $rows = collect($table)->sortBy([['points', 'desc'], ['id', 'asc']])->values()->all();

        return compact('rows', 'schedule');
    }
}

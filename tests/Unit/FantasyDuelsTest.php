<?php

namespace Tests\Unit;

use App\Football\FantasyDuels;
use PHPUnit\Framework\TestCase;

class FantasyDuelsTest extends TestCase
{
    public function test_every_member_meets_each_opponent_once_per_rotation_and_byes_earn_no_points(): void
    {
        foreach ([2, 3, 4, 5, 6] as $size) {
            $ids = range(1, $size);
            $rows = array_map(fn ($id) => ['id' => $id, 'points' => 0], array_reverse($ids));
            $length = $size % 2 ? $size : $size - 1;
            $rounds = array_fill(1, $length, ['deadline' => 10, 'status' => 'finished', 'points' => ['sp-1' => 2]]);
            $totals = array_fill_keys($ids, array_fill(1, $length, 0));
            $board = FantasyDuels::board($rows, array_fill_keys($ids, 1), $rounds, $totals, true);
            $pairs = [];
            foreach ($board['schedule'] as $week) {
                $seen = $week['bye'] ? [$week['bye']] : [];
                foreach ($week['matches'] as $match) {
                    $pair = [$match['home'], $match['away']];
                    array_push($seen, ...$pair);
                    sort($pair);
                    $pairs[] = implode('-', $pair);
                }
                $this->assertEqualsCanonicalizing($ids, $seen);
            }
            $this->assertCount(intdiv($size * ($size - 1), 2), array_unique($pairs));
            foreach ($board['rows'] as $row) {
                $this->assertSame($size - 1, $row['rounds']);
                $this->assertSame($size - 1, $row['points']);
            }
        }
    }

    public function test_membership_at_the_deadline_does_not_change_that_round_or_credit_previous_points(): void
    {
        $rows = [['id' => 1, 'points' => 178], ['id' => 2, 'points' => 75]];
        $joined = [1 => 1, 2 => 10];
        $rounds = [
            1 => ['deadline' => 10, 'status' => 'finished', 'points' => ['sp-1' => 4]],
            2 => ['deadline' => 20, 'status' => 'finished', 'points' => ['sp-2' => 5]],
        ];
        $totals = [1 => [1 => 178, 2 => 0], 2 => [2 => 75]];
        $board = FantasyDuels::board($rows, $joined, $rounds, $totals, true);
        $this->assertSame([2], array_column($board['schedule'], 'round'));
        $this->assertSame([2, 1], array_column($board['rows'], 'id'));
        $this->assertSame([3, 0], array_column($board['rows'], 'points'));
        $this->assertSame([75, 178], array_column($board['rows'], 'fantasyPoints'));
        $this->assertSame($board['rows'], FantasyDuels::board($rows, $joined, $rounds, $totals, false)['rows']);
    }
}

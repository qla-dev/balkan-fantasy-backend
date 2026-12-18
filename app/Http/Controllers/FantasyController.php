<?php

namespace App\Http\Controllers;

use App\Football\FantasyResults;
use Illuminate\Database\Connection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FantasyController extends Controller
{
    private Connection $db;

    public function __construct(private FantasyResults $results)
    {
        $this->db = DB::connection(config('database.fantasy'));
    }

    private function account(Request $request): string
    {
        $account = $request->session()->get('manager.id');
        abort_unless(is_string($account) && $account !== '', 401);

        return $account;
    }

    private function manager(Request $request): object
    {
        $manager = $this->db->table('fantasy_managers')->where('account', $this->account($request))->first();
        abort_unless($manager, 409, 'Set up your team first.');

        return $manager;
    }

    public function sync(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $data = $request->validate([
            'team' => ['required', 'string', 'max:80'],
            'crest' => ['nullable', 'array:shape,pattern,symbol,palette', 'size:4'],
            'crest.shape' => ['required_with:crest', 'string', 'in:shield,round,diamond,classic,hex,oval'],
            'crest.pattern' => ['required_with:crest', 'string', 'in:stripes,sash,quarters,hoops,chevron,split'],
            'crest.symbol' => ['required_with:crest', 'string', 'in:eagle,wolf,ball,crown,bolt,star'],
            'crest.palette' => ['required_with:crest', 'string', 'in:ruby,blue,forest,gold,violet,black,sky,orange'],
            'country' => ['nullable', Rule::in(array_values(config('football.leagues')))],
            'squad' => ['nullable', 'array:players,captain,vice,chip'],
            'squad.players' => ['required_with:squad', 'array', 'list', 'size:15'],
            'squad.players.*' => ['string', 'distinct:strict', 'regex:/^sp-[0-9]{1,20}$/D'],
            'squad.captain' => ['required_with:squad', 'string'],
            'squad.vice' => ['required_with:squad', 'string', 'different:squad.captain'],
            'squad.chip' => ['required_with:squad', Rule::in(['NONE', 'WILDCARD', 'FREE_HIT', 'TRIPLE_CAPTAIN', 'BENCH_BOOST'])],
        ]);
        $squad = $data['squad'] ?? null;
        if ($squad) {
            $starters = array_slice($squad['players'], 0, 11);
            abort_unless(in_array($squad['captain'], $starters, true) && in_array($squad['vice'], $starters, true), 422);
        }

        $this->db->transaction(function () use ($account, $data, $squad) {
            $profile = ['account' => $account, 'team' => trim($data['team'])];
            if (array_key_exists('country', $data)) {
                $profile['country'] = $data['country'];
            }
            if (isset($data['crest'])) {
                $profile['crest'] = json_encode($data['crest'], JSON_THROW_ON_ERROR);
            }
            $this->db->table('fantasy_managers')->upsert([$profile], ['account'], array_slice(array_keys($profile), 1));
            if (! $squad) {
                return;
            }
            $id = $this->db->table('fantasy_managers')->where('account', $account)->value('id');
            $latest = $this->db->table('fantasy_entries')->where('manager_id', $id)->latest('id')->value('squad');
            if (! $latest || json_decode($latest, true) != $squad) {
                $this->db->table('fantasy_entries')->insert([
                    'manager_id' => $id, 'submitted_at' => now()->timestamp,
                    'squad' => json_encode($squad, JSON_THROW_ON_ERROR),
                ]);
            }
        });

        return $this->overview($request);
    }

    public function create(Request $request): JsonResponse
    {
        $manager = $this->manager($request);
        $name = $request->validate(['name' => ['required', 'string', 'min:2', 'max:40']])['name'];
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            try {
                $id = $this->db->transaction(function () use ($manager, $name, $code) {
                    $id = $this->db->table('fantasy_leagues')->insertGetId([
                        'name' => trim($name), 'owner_id' => $manager->id, 'code' => $code,
                    ]);
                    $this->db->table('fantasy_members')->insert(['league_id' => $id, 'manager_id' => $manager->id]);

                    return $id;
                });

                return response()->json(['id' => $id, 'code' => $code], 201);
            } catch (UniqueConstraintViolationException) {
                // The unique index also covers simultaneous code generation.
            }
        }
        abort(503);
    }

    public function join(Request $request): JsonResponse
    {
        $manager = $this->manager($request);
        $code = $request->validate(['code' => ['required', 'string', 'regex:/^[A-Za-z0-9]{6}$/D']])['code'];
        $id = $this->db->table('fantasy_leagues')->where('code', strtoupper($code))->value('id');
        abort_unless($id, 404);
        $joined = $this->db->table('fantasy_members')->insertOrIgnore(['league_id' => $id, 'manager_id' => $manager->id]);

        return response()->json(['id' => $id, 'joined' => (bool) $joined]);
    }

    private function table(int $self): array
    {
        $rounds = $this->results->rounds();
        $totals = $rounds ? $this->results->totals($rounds,
            $this->db->table('fantasy_entries')->orderBy('id')->cursor()) : [];

        return $this->db->table('fantasy_managers')->get(['id', 'team', 'country', 'crest'])
            ->map(function ($row) use ($totals, $self) {
                $weeks = $totals[$row->id] ?? [];

                return [
                    'id' => $row->id, 'team' => $row->team, 'country' => $row->country, 'me' => $self === $row->id,
                    'crest' => $row->crest ? json_decode($row->crest, true) : null,
                    'points' => array_sum($weeks), 'best' => $weeks ? max($weeks) : null,
                    'rounds' => count($weeks),
                ];
            })->sortBy([['points', 'desc'], ['id', 'asc']])->values()->all();
    }

    private function rank(array $rows): array
    {
        $previous = null;
        $position = 0;
        foreach (array_values($rows) as $index => $row) {
            if ($row['points'] !== $previous) {
                $position = $index + 1;
                $previous = $row['points'];
            }
            $ranked[] = $row + ['rank' => $row['rounds'] ? $position : null];
        }

        return $ranked ?? [];
    }

    private function leagueRows(array $rows, int $id): array
    {
        $members = $this->db->table('fantasy_members')->where('league_id', $id)->pluck('manager_id')->flip();

        return array_filter($rows, fn ($row) => $members->has($row['id']));
    }

    private function summary(array $rows): array
    {
        $self = collect($this->rank($rows))->firstWhere('me', true);

        return ['rank' => $self['rank'], 'count' => count($rows)];
    }

    public function overview(Request $request): JsonResponse
    {
        $manager = $this->manager($request);
        $rows = $this->table($manager->id);
        $self = collect($rows)->firstWhere('me', true);
        $leagues = $this->db->table('fantasy_leagues as l')->join('fantasy_members as m', 'm.league_id', '=', 'l.id')
            ->where('m.manager_id', $manager->id)->orderByDesc('l.id')->get(['l.id', 'l.name', 'l.owner_id'])
            ->map(fn ($league) => [
                'id' => $league->id, 'name' => $league->name, 'owner' => $league->owner_id === $manager->id,
                ...$this->summary($this->leagueRows($rows, $league->id)),
            ]);

        return response()->json([
            'world' => $this->summary($rows),
            'country' => $manager->country,
            'crest' => $self['crest'],
            'national' => $manager->country ? $this->summary(array_filter($rows, fn ($r) => $r['country'] === $manager->country)) : null,
            'points' => $self['points'], 'best' => $self['best'], 'rounds' => $self['rounds'], 'leagues' => $leagues,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function standings(Request $request, string $scope): JsonResponse
    {
        $manager = $this->manager($request);
        $league = null;
        if (ctype_digit($scope)) {
            $league = $this->db->table('fantasy_leagues as l')->join('fantasy_members as m', 'm.league_id', '=', 'l.id')
                ->where('m.manager_id', $manager->id)->where('l.id', (int) $scope)->first(['l.id', 'l.code', 'l.name']);
            abort_unless($league, 404);
        }
        $rows = $this->table($manager->id);
        if ($league) {
            $rows = $this->leagueRows($rows, $league->id);
        } elseif ($scope === 'country') {
            abort_unless($manager->country, 422);
            $rows = array_filter($rows, fn ($row) => $row['country'] === $manager->country);
        }

        return response()->json(['league' => $league, 'rows' => $this->rank($rows)])
            ->header('Cache-Control', 'private, no-store');
    }
}

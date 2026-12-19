<?php

namespace App\Http\Controllers;

use App\Football\FantasyDuels;
use App\Football\FantasyResults;
use App\Football\SquadClubs;
use App\Services\DeviceLogin;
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
        abort_unless(is_string($account) && $account !== '' && DeviceLogin::active($request), 401);

        return $account;
    }

    private function manager(Request $request): object
    {
        $manager = $this->db->table('fantasy_managers')->where('account', $this->account($request))->first();
        abort_if($request->session()->has('manager.profileId') && $request->session()->get('manager.profileId') !== $manager?->id, 410);
        abort_unless($manager, 409, 'Set up your team first.');

        return $manager;
    }

    public function country(Request $request): JsonResponse
    {
        $country = $this->db->table('fantasy_managers')->where('account', $this->account($request))->value('country');

        return response()->json(['country' => $country])->header('Cache-Control', 'private, no-store');
    }

    public function deleteProfile(Request $request, SocialLoginController $auth): JsonResponse
    {
        $account = $this->account($request);
        $request->validate(['confirmed' => ['required', 'accepted']]);
        $this->db->transaction(function () use ($account, $request) {
            $manager = $this->db->table('fantasy_managers')->where('account', $account)->lockForUpdate()->first();
            DeviceLogin::revokeAll($account);
            if (! $manager) {
                return;
            }
            abort_if($request->session()->get('manager.profileId', $manager->id) !== $manager->id, 409);

            // A league still in use must survive the foreign-key cascade on its owner.
            $leagues = $this->db->table('fantasy_leagues')->where('owner_id', $manager->id)
                ->orderBy('id')->lockForUpdate()->pluck('id');
            foreach ($leagues as $id) {
                $successor = $this->db->table('fantasy_members')->where('league_id', $id)
                    ->where('manager_id', '!=', $manager->id)->orderBy('joined_at')->orderBy('manager_id')
                    ->lockForUpdate()->value('manager_id');
                if ($successor !== null) {
                    $this->db->table('fantasy_leagues')->where('id', $id)->update(['owner_id' => $successor]);
                }
            }
            // Entries, memberships and leagues without another member are removed by their foreign keys.
            $this->db->table('fantasy_managers')->where('id', $manager->id)->delete();
        }, 3);

        return $auth->logout($request);
    }

    public function sync(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $data = $request->validate([
            'team' => ['required', 'string', 'max:80'],
            'profileId' => ['nullable', 'integer', 'min:1'],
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

        $clubs = $squad ? SquadClubs::directory() : [];
        $boundId = $request->session()->get('manager.profileId');
        $id = $this->db->transaction(function () use ($account, $data, $squad, $boundId, $clubs) {
            // A background sync from a second device must not recreate a deleted team.
            $manager = $this->db->table('fantasy_managers')->where('account', $account);
            if ($boundId !== null || isset($data['profileId'])) {
                $id = (clone $manager)->lockForUpdate()->value('id');
                abort_if(! $id || ($boundId !== null && $boundId !== $id)
                    || (isset($data['profileId']) && (int) $data['profileId'] !== $id), 410);
            }
            $profile = ['team' => trim($data['team'])];
            if (isset($data['crest'])) {
                $profile['crest'] = json_encode($data['crest'], JSON_THROW_ON_ERROR);
            }
            if (isset($id)) {
                (clone $manager)->update($profile);
            } else {
                $this->db->table('fantasy_managers')->upsert([['account' => $account] + $profile], ['account'], array_keys($profile));
            }
            // The account's unique key serializes concurrent registrations. Only a blank country can be filled.
            if (isset($data['country'])) {
                (clone $manager)->whereNull('country')->update(['country' => $data['country']]);
                abort_if($manager->value('country') !== $data['country'], 409, 'Country already confirmed.');
            }
            $id ??= $manager->value('id');
            if (! $squad) {
                return $id;
            }
            $latest = $this->db->table('fantasy_entries')->where('manager_id', $id)->latest('id')->value('squad');
            $previous = $latest ? json_decode($latest, true, flags: JSON_THROW_ON_ERROR) : null;
            if ($previous != $squad) {
                SquadClubs::validate($squad['players'], $previous['players'] ?? [], $clubs);
                $this->db->table('fantasy_entries')->insert([
                    'manager_id' => $id, 'submitted_at' => now()->timestamp,
                    'squad' => json_encode($squad, JSON_THROW_ON_ERROR),
                ]);
            }

            return $id;
        });
        $request->session()->put('manager.profileId', $id);

        return $this->overview($request);
    }

    public function create(Request $request): JsonResponse
    {
        $manager = $this->manager($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:40'],
            'mode' => ['sometimes', 'string', Rule::in(['classic', 'fantacalcio'])],
        ]);
        $name = trim($data['name']);
        $mode = $data['mode'] ?? 'classic';
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            try {
                $id = $this->db->transaction(function () use ($manager, $name, $code, $mode) {
                    $id = $this->db->table('fantasy_leagues')->insertGetId([
                        'name' => $name, 'owner_id' => $manager->id, 'code' => $code, 'mode' => $mode,
                    ]);
                    $this->db->table('fantasy_members')->insert([
                        'league_id' => $id, 'manager_id' => $manager->id, 'joined_at' => now()->timestamp,
                    ]);

                    return $id;
                });

                return response()->json(compact('id', 'code', 'mode'), 201);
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
        $joined = $this->db->table('fantasy_members')->insertOrIgnore([
            'league_id' => $id, 'manager_id' => $manager->id, 'joined_at' => now()->timestamp,
        ]);

        return response()->json(['id' => $id, 'joined' => (bool) $joined]);
    }

    private function table(int $self): array
    {
        $rounds = $this->results->rounds();
        $scored = array_filter($rounds, fn ($round) => $round['points']);
        $totals = $scored ? $this->results->totals($scored,
            $this->db->table('fantasy_entries')->orderBy('id')->cursor()) : [];

        $rows = $this->db->table('fantasy_managers')->get(['id', 'team', 'country', 'crest'])
            ->map(function ($row) use ($totals, $self) {
                $weeks = $totals[$row->id] ?? [];

                return [
                    'id' => $row->id, 'team' => $row->team, 'country' => $row->country, 'me' => $self === $row->id,
                    'crest' => $row->crest ? json_decode($row->crest, true) : null,
                    'points' => array_sum($weeks), 'best' => $weeks ? max($weeks) : null,
                    'rounds' => count($weeks),
                ];
            })->sortBy([['points', 'desc'], ['id', 'asc']])->values()->all();

        return [$rows, $rounds, $totals];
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

    private function leagueBoard(object $league, array $rows, array $rounds, array $totals, bool $withSchedule = false): array
    {
        $members = $this->db->table('fantasy_members')->where('league_id', $league->id)
            ->pluck('joined_at', 'manager_id')->all();
        $rows = array_filter($rows, fn ($row) => isset($members[$row['id']]));

        return $league->mode === 'fantacalcio'
            ? FantasyDuels::board($rows, $members, $rounds, $totals, $withSchedule)
            : ['rows' => $rows];
    }

    private function summary(array $rows): array
    {
        $self = collect($this->rank($rows))->firstWhere('me', true);

        return ['rank' => $self['rank'], 'count' => count($rows)];
    }

    public function profile(Request $request, int $id): JsonResponse
    {
        $this->manager($request);
        [$rows] = $this->table($id);
        $target = collect($rows)->firstWhere('me', true);
        abort_unless($target, 404);
        $country = $target['country'];

        return response()->json([
            'team' => $target['team'], 'crest' => $target['crest'], 'country' => $country,
            'points' => $target['points'], 'best' => $target['best'], 'rounds' => $target['rounds'],
            'world' => $this->summary($rows),
            'national' => $country ? $this->summary(array_filter($rows, fn ($row) => $row['country'] === $country)) : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function overview(Request $request): JsonResponse
    {
        $manager = $this->manager($request);
        [$rows, $rounds, $totals] = $this->table($manager->id);
        $self = collect($rows)->firstWhere('me', true);
        $leagues = $this->db->table('fantasy_leagues as l')->join('fantasy_members as m', 'm.league_id', '=', 'l.id')
            ->where('m.manager_id', $manager->id)->orderByDesc('l.id')->get(['l.id', 'l.name', 'l.mode', 'l.owner_id'])
            ->map(fn ($league) => [
                'id' => $league->id, 'name' => $league->name, 'mode' => $league->mode, 'owner' => $league->owner_id === $manager->id,
                ...$this->summary($this->leagueBoard($league, $rows, $rounds, $totals)['rows']),
            ]);

        return response()->json([
            'profileId' => $manager->id,
            'world' => $this->summary($rows),
            'countries' => (object) array_count_values(array_filter(array_column($rows, 'country'))),
            'country' => $manager->country,
            'crest' => $self['crest'],
            'national' => $manager->country ? $this->summary(array_filter($rows, fn ($r) => $r['country'] === $manager->country)) : null,
            'roundPoints' => (object) ($totals[$manager->id] ?? []),
            'points' => $self['points'], 'best' => $self['best'], 'rounds' => $self['rounds'], 'leagues' => $leagues,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function standings(Request $request, string $scope): JsonResponse
    {
        $manager = $this->manager($request);
        $league = null;
        if (ctype_digit($scope)) {
            $league = $this->db->table('fantasy_leagues as l')->join('fantasy_members as m', 'm.league_id', '=', 'l.id')
                ->where('m.manager_id', $manager->id)->where('l.id', (int) $scope)->first(['l.id', 'l.code', 'l.name', 'l.mode']);
            abort_unless($league, 404);
        }
        [$rows, $rounds, $totals] = $this->table($manager->id);
        if (! $league && $scope !== 'world') {
            $country = $scope === 'country' ? $manager->country : $scope;
            abort_unless(in_array($country, config('football.leagues'), true), 422);
            $rows = array_filter($rows, fn ($row) => $row['country'] === $country);
        }

        $board = $league ? $this->leagueBoard($league, $rows, $rounds, $totals, true) : ['rows' => $rows];
        $board['rows'] = $this->rank($board['rows']);

        return response()->json(['league' => $league, ...$board])
            ->header('Cache-Control', 'private, no-store');
    }
}

<?php

namespace App\Football;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

final class FixtureDirectory
{
    public static function load(): array
    {
        $fixtures = [];
        $disk = Storage::disk('local');
        foreach (array_keys(config('football.leagues')) as $league) {
            foreach (['last', 'next'] as $page) {
                $path = "football/$league-$page.json";
                $rows = $disk->json($path) ?? [];
                if (! $rows) {
                    continue;
                }
                $updated = $disk->lastModified($path);
                foreach ($rows as $row) {
                    $saved = Cache::store('file')->get('football-score:'.$row['id']);
                    $fixtures[$row['id']] = $saved && $saved['received'] > $updated ? $saved['fixture'] : $row;
                }
            }
        }

        return $fixtures;
    }
}

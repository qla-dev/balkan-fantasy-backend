<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WebAppTest extends TestCase
{
    public function test_login_documents_are_public_localized_pages_without_session_cookies(): void
    {
        config(['session.cookie' => 'test_session', 'session.lifetime' => 90]);
        foreach ([
            'bs' => ['Politika privatnosti', 'Uslovi korištenja', 'Kolačići'],
            'en' => ['Privacy policy', 'Terms of use', 'Cookies'],
            'de' => ['Datenschutzerklärung', 'Nutzungsbedingungen', 'Cookies'],
        ] as $language => $titles) {
            foreach (['privacy', 'terms', 'cookies'] as $index => $document) {
                $response = $this->get("/$document?lang=$language")->assertOk()
                    ->assertSee('<html lang="'.$language.'">', false)
                    ->assertSee('id="toolbar-background"', false)
                    ->assertSeeInOrder(['<header>', 'href="/login" aria-label="'.__('legal.back').'"', 'class="brand"', '<svg', 'Balkan Fantasy', '</header>'], false)
                    ->assertSee('<h1>'.$titles[$index].'</h1>', false)
                    ->assertSee('<span aria-current="page">'.__('legal.links.'.$document).'</span>', false)
                    ->assertSeeInOrder([__('legal.links.privacy'), '·', __('legal.links.terms'), '·', __('legal.links.cookies')])
                    ->assertDontSee('/_expo/');
                foreach (array_diff(['privacy', 'terms', 'cookies'], [$document]) as $other) {
                    $response->assertSee('href="/'.$other.'?lang='.$language.'"', false);
                }
                $this->assertEmpty($response->headers->getCookies());
                if ($document === 'cookies') {
                    $response->assertSee('test_session')->assertSee('90')->assertSee('XSRF-TOKEN');
                }
            }
        }
        $this->get('/privacy?lang=unknown')->assertOk()->assertSee('Politika privatnosti');
    }

    public function test_public_home_includes_rules_and_links_straight_to_sign_in(): void
    {
        Http::preventStrayRequests();
        foreach (['bs' => 'Započni odmah', 'en' => 'Get started', 'de' => 'Jetzt starten'] as $locale => $label) {
            $query = $locale === 'bs' ? '' : '?lang='.$locale;
            $page = $this->get('/'.$query)->assertOk()
                ->assertSee('<html lang="'.$locale.'">', false)
                ->assertSee('href="/login'.$query.'">'.$label, false)
                ->assertSee('id="rules"', false)
                ->assertSee('id="scoring"', false)
                ->assertSee('href="/match/sp-17377961'.$query.'"', false)
                ->assertSee('href="/standings/world'.$query.'"', false)
                ->assertSee('id="transfers"', false)->assertSee('id="outgoing"', false)
                ->assertSee('M. Livaja')->assertSee('I. Banić')
                ->assertDontSee('Demo ·')->assertDontSee('Izmišljeni')
                ->assertDontSee('/_expo/')->assertDontSee('adsbygoogle.js')
                ->assertDontSee('Sve utakmice')->assertDontSee('Istraži igru bez prijave');
            $this->assertSame(11, substr_count($page->getContent(), 'data-shirt'));
            $this->assertSame(8, substr_count($page->getContent(), 'class="tactics '));
            foreach (['BiH','Croatia','Serbia','Slovenia','Montenegro'] as $country) {
                $page->assertSee('href="/standings/'.$country.$query.'"', false);
            }
            $this->assertEmpty($page->headers->getCookies());
        }
        $this->get('/?lang=unknown')->assertOk()->assertSee('Započni odmah');
        Http::assertNothingSent();
    }

    public function test_home_squad_is_affordable_and_covers_all_five_leagues(): void
    {
        $data = json_decode(file_get_contents(resource_path('home-players.json')), true, flags: JSON_THROW_ON_ERROR);
        $players = [];
        foreach ($data['clubs'] as $club) {
            foreach ($club['players'] as $player) {
                $this->assertArrayNotHasKey($player['id'], $players);
                $players[$player['id']] = $player + ['country' => $club['country'], 'club' => $club['name']];
            }
        }
        $this->assertGreaterThan(1000, count($players));
        $squad = array_map(fn ($id) => $players[$id], $data['squad']);
        $this->assertSame(15, count(array_unique(array_column($squad, 'club'))));
        $this->assertSame([3, 3, 3, 3, 3], array_values(array_count_values(array_column($squad, 'country'))));
        $this->assertSame(['GKP' => 2, 'DEF' => 5, 'MID' => 5, 'FWD' => 3], array_count_values(array_column($squad, 'pos')));
        $this->assertLessThanOrEqual(1000, array_sum(array_column($squad, 'cost')));
    }

    public function test_team_and_direct_links_serve_the_same_expo_build(): void
    {
        foreach (['/?team=1', '/login', '/oauthredirect', '/matches', '/setup', '/match/321', '/player/sp-23', '/league/1', '/standings/world', '/standings/BiH', '/transfer/sp-17'] as $url) {
            $page = $this->get($url)->assertOk();
            $this->assertSame(public_path('index.html'), $page->baseResponse->getFile()->getPathname());
        }
        $html = file_get_contents(public_path('index.html'));
        $this->assertStringContainsString('<title>Balkan Fantasy</title>', $html);
        $this->assertStringContainsString('viewport-fit=cover', $html);
        $this->assertStringContainsString('name="apple-mobile-web-app-status-bar-style" content="default"', $html);
        $this->assertStringContainsString('name="theme-color"', $html);
        $this->assertStringContainsString('html, body { background-color: var(--bf-top, #fff); }', $html);
        // Login keeps its full-bleed header. The bottom edge is fixed on every screen.
        $this->assertMatchesRegularExpression('/<div id="root"><\/div>\s*<div id="status-background" aria-hidden="true"><\/div>\s*<div id="toolbar-background" aria-hidden="true"><\/div>/', $html);
        $this->assertStringContainsString('@media (max-width: 1024px)', $html);
        $this->assertMatchesRegularExpression('/html:not\(\[data-screen="login"\]\) #status-background,\s*#toolbar-background\s*\{[^}]*display: block;[^}]*position: fixed;/', $html);
        $this->assertMatchesRegularExpression('/#status-background\s*\{[^}]*safe-area-inset-top[^}]*background-color: var\(--bf-top, #fff\);/', $html);
        $this->assertMatchesRegularExpression('/#toolbar-background\s*\{\s*bottom: 0;[^}]*safe-area-inset-bottom[^}]*background-color: var\(--bf-bottom, #fff\);/', $html);
        $this->assertStringNotContainsString('user-scalable=no', $html);
        $this->assertStringNotContainsString('maximum-scale=', $html);
        $this->assertSame(1, preg_match('#src="(/_expo/[^"]+\.js)"#', $html, $matches));
        $this->assertFileExists(public_path(ltrim($matches[1], '/')));
        $this->assertSame(1, preg_match('#rel="stylesheet" href="(/_expo/[^"]+\.css)"#', $html, $styles));
        $css = file_get_contents(public_path(ltrim($styles[1], '/')));
        // The web renderer omits the type attribute for ordinary text inputs.
        $this->assertStringContainsString('input:not([type])', $css);
        $this->assertStringContainsString(':focus-within', $css);
        $this->assertStringContainsString('var(--bf-accent', $css);
        $this->assertDoesNotMatchRegularExpression('/(?:^|})(?![^{}]*:focus)[^{}]*input[^{}]*\{[^}]*border-color:[^;}]*--bf-accent/', $css);
        $this->assertMatchesRegularExpression('/html\[data-screen="?team"?\] \.bf-screen \*\s*\{[^}]*user-select:\s*none;[^}]*-webkit-touch-callout:\s*none;/', $css);
    }

    public function test_backend_and_missing_assets_do_not_serve_expo_html(): void
    {
        $this->get('/endpoints')->assertOk()->assertJsonPath('app', 'Balkan Fantasy');
        $this->get('/up')->assertOk();
        $this->get('/endpoints/ws')->assertStatus(426)->assertJsonPath('reason', 'upgrade_header_missing');
        $this->get('/endpoints/ws', ['Upgrade' => 'websocket'])
            ->assertStatus(426)->assertJsonPath('reason', 'upgrade_not_proxied');
        foreach (['/endpoints/api/missing', '/api/missing'] as $path) {
            $this->get($path)->assertNotFound()->assertHeader('Content-Type', 'application/json');
        }
        foreach (['/assets/missing.png', '/_expo/missing.js', '/.env', '/.git/config', '/composer.json'] as $path) {
            $this->get($path)->assertNotFound();
        }
    }

    public function test_snapshot_reads_local_data_and_keeps_the_latest_score(): void
    {
        Http::preventStrayRequests();
        Storage::fake('local');
        config(['football.leagues' => [222 => 'BiH'], 'cache.stores.file.driver' => 'array']);
        $fixture = ['id' => 123, 'country' => 'BiH', 'kickoff' => 100, 'status' => 'inprogress', 'homeScore' => 1];
        Storage::disk('local')->put('football/222-last.json', json_encode([$fixture]));
        Cache::store('file')->put('football-score:123', [
            'received' => time() + 10, 'fixture' => ['homeScore' => 2] + $fixture,
        ]);

        $this->get('/endpoints/api/football')->assertOk()
            ->assertJsonCount(1, 'fixtures')->assertJsonPath('fixtures.0.homeScore', 2)
            ->assertJsonPath('clubs', []);
        Http::assertNothingSent();
    }
}

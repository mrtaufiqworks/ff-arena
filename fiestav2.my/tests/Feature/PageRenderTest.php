<?php

namespace Tests\Feature;

use App\Models\Court;
use App\Models\GameMatch;
use App\Services\Competition\FixtureService;
use App\Services\Competition\GroupService;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Every portal and public page renders for its role, in English and Bahasa Melayu (no server errors). */
class PageRenderTest extends TestCase
{
    #[Test] public function all_get_pages_render_for_each_role_and_language(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $team = $this->lockedTeam(6);
        $other = $this->lockedTeam(6, \App\Models\School::create(['name' => 'PR SCHOOL', 'name_normalized' => 'PR SCHOOL', 'category' => 'SMK', 'is_active' => true]), 'OTHER FC');
        Court::create(['tournament_id' => $this->tournament->id, 'name' => 'COURT 1', 'is_active' => true]);
        app(GroupService::class)->createGroups($this->tournament, 1, 2);
        app(GroupService::class)->randomDraw($this->tournament);
        app(GroupService::class)->setPublished($this->tournament, true);
        app(FixtureService::class)->generateGroupFixtures($this->tournament, $this->makeAdmin());
        app(FixtureService::class)->setPublished($this->tournament, true);
        $match = GameMatch::first();
        $player = $team->players()->first();
        $sa = $this->makeSuperAdmin();

        $params = ['team' => $team->id, 'player' => $player->id, 'match' => $match->id, 'section' => 'groups', 'page' => 'about'];
        $skip = ['login', 'register', 'password.request', 'password.reset', 'verification.verify', 'mfa.setup', 'mfa.challenge', 'verification.notice',
            'admin.integrations.drive.connect', 'admin.integrations.drive.callback', 'admin.backups.download', 'captain.team.create', 'captain.players.create'];

        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => in_array('GET', $r->methods(), true) && $r->getName()
            && ! in_array($r->getName(), $skip, true) && ! str_starts_with($r->uri(), '_') && $r->uri() !== 'up');

        foreach (['en', 'ms'] as $locale) {
            foreach ($routes as $r) {
                $name = $r->getName();
                $user = match (true) {
                    str_starts_with($name, 'captain.') => $team->captain,
                    str_starts_with($name, 'admin.'), str_starts_with($name, 'marshal.') => $sa,
                    in_array($name, ['portal', 'account', 'documents.show', 'reauth.show'], true) => $sa,
                    default => null,
                };
                $args = [];
                foreach ($r->parameterNames() as $p) {
                    $args[$p] = match ($p) {
                        'document' => $player->photo_document_id,
                        default => $params[$p] ?? null,
                    };
                }
                if (in_array(null, $args, true)) {
                    continue;
                }
                $req = $user ? $this->actingAsUser($user) : $this;
                $res = $req->withSession(['locale' => $locale] + ($user ? ['ff_session_version' => $user->session_version, 'ff_last_activity' => time(), 'ff_mfa_passed' => true, 'ff_reauth_at' => time()] : []))
                    ->get(route($name, $args));
                $this->assertContains($res->getStatusCode(), [200, 302], "{$locale} {$name} returned {$res->getStatusCode()}");
                if ($res->getStatusCode() === 200 && str_contains((string) $res->headers->get('Content-Type'), 'text/html')) {
                    $this->assertStringNotContainsString('validation.', $res->getContent(), "{$name} shows an untranslated key");
                }
            }
        }
    }
}

<?php

namespace App\Http\Controllers;

use App\Enums\TeamStatus;
use App\Models\Announcement;
use App\Models\Team;
use App\Services\CurrentTournament;
use App\Services\WindowService;

/** Public website: only approved, intentionally public information (spec §22). */
class PublicSiteController extends Controller
{
    public function __construct(private readonly CurrentTournament $current) {}

    public function home(WindowService $windows)
    {
        $t = $this->current->get();
        $approved = $t ? Team::where('tournament_id', $t->id)->where('status', TeamStatus::APPROVED->value)->count() : 0;
        $occupied = $t ? Team::where('tournament_id', $t->id)->whereIn('status', TeamStatus::occupyingSlot())->count() : 0;

        return view('public.home', [
            't' => $t,
            'windows' => $t ? $windows->summary($t) : [],
            'approvedTeams' => $approved,
            'slotsLeft' => $t && $t->max_teams ? max(0, $t->max_teams - $occupied) : null,
            'announcements' => $t ? $this->announcementQuery($t)->limit(3)->get() : collect(),
        ]);
    }

    public function page(string $page)
    {
        abort_unless(in_array($page, ['about', 'tournament', 'registration', 'rules', 'faq', 'contact', 'privacy', 'terms'], true), 404);
        $t = $this->current->get();

        return view('public.'.$page, ['t' => $t, 'windows' => $t ? app(WindowService::class)->summary($t) : []]);
    }

    public function teams()
    {
        $t = $this->current->get();
        $teams = $t ? Team::with('school')->where('tournament_id', $t->id)->where('status', TeamStatus::APPROVED->value)->orderBy('name')->get() : collect();

        return view('public.teams', ['t' => $t, 'teams' => $teams]);
    }

    public function announcements()
    {
        $t = $this->current->get();

        return view('public.announcements', ['t' => $t, 'items' => $t ? $this->announcementQuery($t)->paginate(10) : null]);
    }

    public function competition(string $section)
    {
        abort_unless(in_array($section, ['groups', 'fixtures', 'results', 'standings'], true), 404);
        $t = $this->current->get();
        $groups = $t ? \App\Models\TournamentGroup::with(['teams.school', 'standings.team'])->where('tournament_id', $t->id)->where('is_published', true)->orderBy('sort_order')->get() : collect();
        $matches = $t ? \App\Models\GameMatch::with(['home', 'away', 'court', 'group'])->where('tournament_id', $t->id)->where('is_published', true)
            ->when($section === 'results', fn ($q) => $q->whereIn('status', \App\Models\GameMatch::DONE))
            ->orderBy('scheduled_at')->get() : collect();

        return view('public.competition', ['t' => $t, 'section' => $section, 'groups' => $groups, 'matches' => $matches]);
    }

    private function announcementQuery($t)
    {
        return Announcement::where('tournament_id', $t->id)->where('audience', 'PUBLIC')->whereNotNull('published_at')->where('published_at', '<=', now())->latest('published_at');
    }
}

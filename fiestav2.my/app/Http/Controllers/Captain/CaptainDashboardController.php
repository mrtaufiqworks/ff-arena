<?php

namespace App\Http\Controllers\Captain;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Team;
use App\Services\CurrentTournament;
use App\Services\Registration\SquadService;
use App\Services\WindowService;
use Illuminate\Http\Request;

class CaptainDashboardController extends Controller
{
    public function __invoke(Request $request, CurrentTournament $current, WindowService $windows, SquadService $squads)
    {
        $t = $current->get();
        $team = $t ? Team::with(['school', 'squad', 'receipts'])->where('tournament_id', $t->id)->where('captain_user_id', $request->user()->id)->first() : null;

        return view('captain.dashboard', [
            'tournament' => $t,
            'team' => $team,
            'windows' => $t ? $windows->summary($t) : [],
            'summary' => $team && $team->isApprovedAndPaid() ? $squads->summary($team) : null,
            'progress' => $this->progress($team, $team && $team->isApprovedAndPaid() ? $squads->summary($team) : null),
            'announcements' => $t ? Announcement::where('tournament_id', $t->id)->whereIn('audience', ['PUBLIC', 'CAPTAINS'])
                ->whereNotNull('published_at')->latest('published_at')->limit(5)->get() : collect(),
        ]);
    }

    /** Registration progress tracker (spec §20). */
    private function progress(?Team $team, ?array $summary): array
    {
        $squad = $team?->squad?->status?->value;

        return [
            ['key' => 'account', 'done' => true],
            ['key' => 'team', 'done' => $team && $team->status->value !== 'DRAFT'],
            ['key' => 'payment', 'done' => $team && in_array($team->payment_status->value, ['VERIFIED', 'OVERPAID'], true)],
            ['key' => 'approval', 'done' => $team && $team->status->value === 'APPROVED'],
            ['key' => 'players', 'done' => $summary && $summary['total'] >= $summary['min']],
            ['key' => 'final', 'done' => in_array($squad, ['SUBMITTED', 'UNDER_REVIEW', 'APPROVED', 'LOCKED'], true)],
            ['key' => 'locked', 'done' => $squad === 'LOCKED'],
        ];
    }
}

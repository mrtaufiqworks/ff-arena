<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PlayerCategory;
use App\Enums\PlayerStatus;
use App\Enums\TeamStatus;
use App\Http\Controllers\Controller;
use App\Models\IntegrationJob;
use App\Models\PaymentReceipt;
use App\Models\Player;
use App\Models\SchoolRequest;
use App\Models\SquadSubmission;
use App\Models\Team;
use App\Services\CurrentTournament;
use App\Services\WindowService;

/** All figures are live database queries — nothing hardcoded (spec §19). */
class AdminDashboardController extends Controller
{
    public function __invoke(CurrentTournament $current, WindowService $windows)
    {
        $t = $current->get();
        if (! $t) {
            return view('admin.dashboard', ['tournament' => null]);
        }
        $teams = Team::where('tournament_id', $t->id);
        $players = Player::where('tournament_id', $t->id)->whereIn('status', PlayerStatus::activeValues());
        $squads = SquadSubmission::whereIn('team_id', Team::where('tournament_id', $t->id)->select('id'));

        $stats = [
            'teams_registered' => (clone $teams)->where('status', '!=', TeamStatus::DRAFT->value)->count(),
            'teams_approved' => (clone $teams)->where('status', TeamStatus::APPROVED->value)->count(),
            'teams_pending' => (clone $teams)->whereIn('status', [TeamStatus::SUBMITTED->value, TeamStatus::UNDER_REVIEW->value])->count(),
            'teams_waitlisted' => (clone $teams)->where('status', TeamStatus::WAITLISTED->value)->count(),
            'payments_verified_cents' => (int) PaymentReceipt::where('tournament_id', $t->id)->where('status', 'VERIFIED')->sum('verified_amount_cents'),
            'receipts_pending' => PaymentReceipt::where('tournament_id', $t->id)->where('status', 'PENDING_VERIFICATION')->count(),
            'teams_outstanding' => (clone $teams)->whereIn('status', TeamStatus::occupyingSlot())->whereIn('payment_status', ['UNPAID', 'PENDING_VERIFICATION', 'PARTIALLY_PAID', 'REJECTED'])->count(),
            'players_registered' => (clone $players)->count(),
            'players_verified' => (clone $players)->where('status', PlayerStatus::APPROVED->value)->count(),
            'players_pending' => (clone $players)->whereIn('status', [PlayerStatus::SUBMITTED->value, PlayerStatus::UNDER_REVIEW->value])->count(),
            'alumni' => (clone $players)->where('category', PlayerCategory::ALUMNI->value)->count(),
            'imports' => (clone $players)->where('category', PlayerCategory::IMPORT->value)->count(),
            'squads_incomplete' => (clone $squads)->whereIn('status', ['NOT_STARTED', 'IN_PROGRESS', 'INCOMPLETE', 'CORRECTION_REQUIRED'])->count(),
            'squads_submitted' => (clone $squads)->whereIn('status', ['SUBMITTED', 'UNDER_REVIEW'])->count(),
            'squads_approved' => (clone $squads)->whereIn('status', ['APPROVED', 'LOCKED'])->count(),
            'checked_in' => \DB::table('attendance')->where('tournament_id', $t->id)->where('status', 'CHECKED_IN')->count(),
            'integration_failed' => IntegrationJob::where('status', 'FAILED')->count(),
            'integration_pending' => IntegrationJob::whereIn('status', ['PENDING', 'PROCESSING'])->count(),
            'school_requests' => SchoolRequest::where('status', 'PENDING')->count(),
        ];

        return view('admin.dashboard', ['tournament' => $t, 'stats' => $stats, 'windows' => $windows->summary($t)]);
    }
}

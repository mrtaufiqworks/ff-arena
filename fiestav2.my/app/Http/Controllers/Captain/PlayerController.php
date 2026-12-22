<?php

namespace App\Http\Controllers\Captain;

use App\Enums\PlayerStatus;
use App\Http\Controllers\Controller;
use App\Models\Player;
use App\Models\School;
use App\Models\Team;
use App\Services\CurrentTournament;
use App\Services\Normalizers\PhoneNormalizer;
use App\Services\Registration\EligibilityService;
use App\Services\Registration\PlayerRegistrationService;
use App\Services\Registration\SquadService;
use App\Services\Vault\PrivateDataStore;
use Illuminate\Http\Request;

class PlayerController extends Controller
{
    public function index(Request $request, CurrentTournament $current, SquadService $squads, PrivateDataStore $vault)
    {
        $team = $this->team($request, $current);
        $players = $team->players()->with(['photo', 'certificate', 'originalSchool'])->orderByRaw("CASE WHEN status IN ('RELEASED','REJECTED') THEN 1 ELSE 0 END")->orderBy('home_jersey')->get();
        $names = $this->names($vault, $players);

        return view('captain.players', [
            'team' => $team, 'players' => $players, 'names' => $names,
            'summary' => $team->isApprovedAndPaid() ? $squads->summary($team) : null,
            'canModify' => $this->canModify($team),
        ]);
    }

    public function create(Request $request, CurrentTournament $current, SquadService $squads)
    {
        $team = $this->team($request, $current);
        app(PlayerRegistrationService::class)->assertCaptainCanModify($team);
        $summary = $squads->summary($team);
        if ($summary['remaining'] <= 0) {
            return redirect()->route('captain.players.index')->with('error', __('eligibility.squad_full', ['max' => $summary['max']]));
        }

        return view('captain.player-form', ['team' => $team, 'player' => null, 'private' => null, 'summary' => $summary,
            'schools' => School::where('is_active', true)->orderBy('name')->get(['id', 'name'])]);
    }

    public function store(Request $request, CurrentTournament $current, PlayerRegistrationService $service)
    {
        $team = $this->team($request, $current);
        $this->validateRequest($request, true);
        $player = $service->register($team, $request->user(), $this->input($request), $request->file('photo'), $request->file('certificate'), $request->file('guardian_consent'));

        return redirect()->route('captain.players.index')->with('status', __('player.registered', ['code' => $player->code]));
    }

    public function edit(Request $request, Player $player, PrivateDataStore $vault, SquadService $squads)
    {
        $this->authorize('update', $player);
        app(PlayerRegistrationService::class)->assertCaptainCanModify($player->team);
        $private = null;
        try {
            $private = $vault->get('PRIVATE_PLAYERS', $player->id);
        } catch (\Throwable) {
        }

        return view('captain.player-form', ['team' => $player->team, 'player' => $player, 'private' => $private,
            'summary' => $squads->summary($player->team),
            'schools' => School::where('is_active', true)->orderBy('name')->get(['id', 'name'])]);
    }

    public function update(Request $request, Player $player, PlayerRegistrationService $service)
    {
        $this->authorize('update', $player);
        $this->validateRequest($request, false);
        $service->update($player, $request->user(), $this->input($request), $request->file('photo'), $request->file('certificate'), $request->file('guardian_consent'));

        return redirect()->route('captain.players.index')->with('status', __('player.updated', ['code' => $player->code]));
    }

    public function destroy(Request $request, Player $player, PlayerRegistrationService $service)
    {
        $this->authorize('update', $player);
        $service->release($player, $request->user(), 'Removed by captain');

        return redirect()->route('captain.players.index')->with('status', __('player.released', ['code' => $player->code]));
    }

    /** Debounced, rate-limited, authenticated eligibility check. Returns minimum information only (spec §12). */
    public function checkEligibility(Request $request, CurrentTournament $current, EligibilityService $eligibility)
    {
        $team = $this->team($request, $current);
        $request->validate(['mykad' => 'required|string|max:20', 'category' => 'nullable|in:ALUMNI,IMPORT', 'original_school_id' => 'nullable|uuid', 'player_id' => 'nullable|uuid']);
        $exclude = null;
        if ($pid = $request->input('player_id')) {
            $p = Player::findOrFail($pid);
            $this->authorize('update', $p);
            $exclude = $p->id;
        }
        $r = $eligibility->evaluate($current->require(), $team, $request->input('mykad'), $request->input('category'), $exclude, $request->input('original_school_id'));

        return response()->json([
            'status' => $r['status'],
            'messages' => $r['messages'],
            'birth_year' => $r['birth_year'],
            'category' => $r['category'],
            'allowed_categories' => $r['allowed_categories'],
            'import_slots_left' => $r['import_slots_left'],
            'squad_slots_left' => $r['squad_slots_left'],
            'requires_certificate' => $r['category'] === 'ALUMNI',
            'requires_guardian_consent' => $r['requires_guardian_consent'],
        ])->header('Cache-Control', 'no-store');
    }

    private function validateRequest(Request $request, bool $creating): void
    {
        $max = config('ffarena.uploads.max_kb');
        $request->validate([
            'full_name' => 'required|string|max:150',
            'mykad' => ($creating ? 'required' : 'nullable').'|string|max:20',
            'phone' => 'required|string|max:20',
            'email' => 'required|string|max:254',
            'spm_candidate_no' => 'nullable|string|max:30',
            'spm_exam_year' => 'nullable|string|max:4',
            'original_school_id' => 'nullable|uuid',
            'original_school_name' => 'nullable|string|max:150',
            'category' => 'required|in:ALUMNI,IMPORT',
            'home_jersey' => 'required',
            'away_jersey' => 'nullable',
            'photo' => ($creating ? 'required' : 'nullable').'|file|max:'.$max,
            'certificate' => 'nullable|file|max:'.$max,
            'guardian_consent' => 'nullable|file|max:'.$max,
            'declaration' => $creating ? 'accepted' : 'nullable',
        ]);
    }

    private function input(Request $request): array
    {
        return $request->only(['full_name', 'mykad', 'phone', 'email', 'spm_candidate_no', 'spm_exam_year', 'original_school_id', 'original_school_name', 'category', 'home_jersey', 'away_jersey'])
            + ['declaration' => $request->boolean('declaration')];
    }

    private function team(Request $request, CurrentTournament $current): Team
    {
        $team = Team::where('tournament_id', $current->require()->id)->where('captain_user_id', $request->user()->id)->first();
        if (! $team) {
            abort(redirect()->route('captain.team.create')->with('error', __('errors.no_team')));
        }
        if (! $team->isApprovedAndPaid()) {
            abort(redirect()->route('captain.dashboard')->with('error', __('errors.player_registration_locked')));
        }

        return $team;
    }

    private function canModify(Team $team): bool
    {
        try {
            app(PlayerRegistrationService::class)->assertCaptainCanModify($team);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function names(PrivateDataStore $vault, $players): array
    {
        try {
            return collect($vault->getMany('PRIVATE_PLAYERS', $players->pluck('id')->all()))->map(fn ($r) => $r['full_name'])->all();
        } catch (\Throwable) {
            return [];
        }
    }
}

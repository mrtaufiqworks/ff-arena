<?php

namespace App\Http\Controllers\Captain;

use App\Http\Controllers\Controller;
use App\Models\DataRequest;
use App\Models\Player;
use App\Models\Team;
use App\Services\AuditLogger;
use App\Services\CurrentTournament;
use Illuminate\Http\Request;

/** Access / correction / deletion requests on behalf of the Captain or their players (spec §28). */
class DataRequestController extends Controller
{
    public function index(Request $request, CurrentTournament $current)
    {
        $t = $current->require();
        $team = Team::where('tournament_id', $t->id)->where('captain_user_id', $request->user()->id)->first();

        return view('captain.data-requests', [
            'requests' => DataRequest::with('player')->where('requested_by', $request->user()->id)->latest()->get(),
            'players' => $team ? $team->players()->orderBy('code')->get() : collect(),
        ]);
    }

    public function store(Request $request, CurrentTournament $current, AuditLogger $audit)
    {
        $t = $current->require();
        $d = $request->validate(['type' => 'required|in:ACCESS,CORRECTION,DELETION', 'player_id' => 'nullable|uuid', 'details' => 'required|string|min:10|max:2000']);
        if ($d['player_id'] ?? null) {
            $this->authorize('update', Player::findOrFail($d['player_id']));
        }
        $r = new DataRequest;
        $r->forceFill(['tournament_id' => $t->id, 'requested_by' => $request->user()->id, 'player_id' => $d['player_id'] ?? null,
            'type' => $d['type'], 'details' => $d['details'], 'status' => 'OPEN'])->save();
        $audit->log('privacy.request_created', 'data_request', $r->id, null, ['type' => $r->type]);

        return back()->with('status', __('privacy.request_sent'));
    }
}

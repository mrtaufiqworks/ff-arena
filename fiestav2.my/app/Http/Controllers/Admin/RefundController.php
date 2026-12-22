<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Refund;
use App\Models\Team;
use App\Services\CurrentTournament;
use App\Services\Registration\RefundService;
use Illuminate\Http\Request;

class RefundController extends Controller
{
    public function index(CurrentTournament $current)
    {
        $t = $current->require();

        return view('admin.refunds', [
            'refunds' => Refund::with('team')->where('tournament_id', $t->id)->latest('refunded_at')->paginate(30),
            'teams' => Team::where('tournament_id', $t->id)->where('verified_amount_cents', '>', 0)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, RefundService $refunds)
    {
        $d = $request->validate(['team_id' => 'required|uuid', 'amount' => 'required|string|max:12', 'reason' => 'required|string|min:5|max:500',
            'details' => 'nullable|string|max:2000', 'proof' => 'nullable|file|max:'.config('ffarena.uploads.max_kb')]);
        $refunds->record(Team::findOrFail($d['team_id']), $request->user(), $d['amount'], $d['reason'], $d['details'] ?? null, $request->file('proof'));

        return back()->with('status', __('refunds.recorded'));
    }
}

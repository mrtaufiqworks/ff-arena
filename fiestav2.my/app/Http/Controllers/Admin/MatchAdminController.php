<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GameMatch;
use App\Services\Competition\MatchService;
use Illuminate\Http\Request;

/** Result approval, walkovers and corrections (permission results.approve). */
class MatchAdminController extends Controller
{
    public function approve(Request $request, GameMatch $match, MatchService $svc)
    {
        $svc->approve($match, $request->user());

        return back()->with('status', __('competition.result_approved'));
    }

    public function walkover(Request $request, GameMatch $match, MatchService $svc)
    {
        $d = $request->validate(['winner_id' => 'required|uuid', 'reason' => 'required|string|min:5|max:300']);
        $svc->walkover($match, $request->user(), $d['winner_id'], $d['reason']);

        return back()->with('status', __('competition.walkover_recorded'));
    }

    public function correct(Request $request, GameMatch $match, MatchService $svc)
    {
        $d = $request->validate(['home_score' => 'required|integer|min:0|max:99', 'away_score' => 'required|integer|min:0|max:99',
            'home_penalties' => 'nullable|integer|min:0|max:99', 'away_penalties' => 'nullable|integer|min:0|max:99', 'reason' => 'required|string|min:5|max:300']);
        $svc->correct($match, $request->user(), (int) $d['home_score'], (int) $d['away_score'],
            isset($d['home_penalties']) ? (int) $d['home_penalties'] : null, isset($d['away_penalties']) ? (int) $d['away_penalties'] : null, $d['reason']);

        return back()->with('status', __('competition.result_corrected'));
    }
}

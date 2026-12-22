<?php

namespace App\Http\Controllers\Captain;

use App\Http\Controllers\Controller;
use App\Models\PaymentReceipt;
use App\Models\Team;
use App\Services\CurrentTournament;
use App\Services\Registration\PaymentService;
use Illuminate\Http\Request;

class ReceiptController extends Controller
{
    public function store(Request $request, CurrentTournament $current, PaymentService $payments)
    {
        $team = Team::where('tournament_id', $current->require()->id)->where('captain_user_id', $request->user()->id)->firstOrFail();
        $this->authorize('update', $team);
        $request->validate([
            'receipts' => 'required|array|min:1|max:5',
            'receipts.*' => 'file|max:'.config('ffarena.uploads.max_kb'),
            'declared_amount' => 'nullable|string|max:12',
            'transaction_ref' => 'nullable|string|max:60',
            'payer_name' => 'nullable|string|max:120',
        ]);
        foreach ($request->file('receipts') as $file) {
            $payments->upload($team, $request->user(), $file, $request->input('declared_amount'), $request->input('transaction_ref'), $request->input('payer_name'));
        }

        return back()->with('status', __('payment.upload_done'));
    }

    public function destroy(Request $request, PaymentReceipt $receipt, PaymentService $payments)
    {
        $this->authorize('delete', $receipt);
        $payments->removeDraft($receipt);

        return back()->with('status', __('payment.removed'));
    }
}

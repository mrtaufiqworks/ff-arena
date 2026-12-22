<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentReceipt;
use App\Services\CurrentTournament;
use App\Services\Registration\PaymentService;
use Illuminate\Http\Request;

class PaymentReviewController extends Controller
{
    public function index(Request $request, CurrentTournament $current)
    {
        $status = in_array($request->query('status'), ['PENDING_VERIFICATION', 'VERIFIED', 'REJECTED', 'DRAFT'], true) ? $request->query('status') : 'PENDING_VERIFICATION';
        $receipts = PaymentReceipt::with(['team', 'document'])->where('tournament_id', $current->require()->id)
            ->where('status', $status)->orderBy('uploaded_at')->paginate(30)->withQueryString();

        return view('admin.payments.index', ['receipts' => $receipts, 'status' => $status]);
    }

    public function verify(Request $request, PaymentReceipt $receipt, PaymentService $payments)
    {
        $this->authorize('verify', $receipt);
        $payments->verify($receipt, $request->user(), $request->validate(['verified_amount' => 'required|string|max:12'])['verified_amount']);

        return back()->with('status', __('admin.receipt_verified'));
    }

    public function reject(Request $request, PaymentReceipt $receipt, PaymentService $payments)
    {
        $this->authorize('verify', $receipt);
        $payments->reject($receipt, $request->user(), $request->validate(['reason' => 'required|string|min:5|max:500'])['reason']);

        return back()->with('status', __('admin.receipt_rejected'));
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SecurityEvent;
use Illuminate\Http\Request;

class AuditController extends Controller
{
    public function index(Request $request)
    {
        $q = AuditLog::query();
        if ($a = $request->query('action')) {
            $q->where('action', 'like', addcslashes($a, '%_').'%');
        }
        if ($e = $request->query('entity_id')) {
            $q->where('entity_id', $e);
        }

        return view('admin.audit', [
            'logs' => $q->latest('id')->paginate(50)->withQueryString(),
            'security' => SecurityEvent::latest('id')->limit(30)->get(),
        ]);
    }
}

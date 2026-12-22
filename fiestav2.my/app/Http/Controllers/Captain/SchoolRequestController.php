<?php

namespace App\Http\Controllers\Captain;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\SchoolRequest;
use Illuminate\Http\Request;

class SchoolRequestController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|min:3|max:160',
            'category' => 'required|in:SBP,MRSM,SMK,OTHER',
            'state' => 'nullable|string|max:40',
        ]);
        $name = School::normalizeName($data['name']);
        if (School::where('name_normalized', $name)->exists()) {
            return back()->with('status', __('school.already_listed'));
        }
        if (SchoolRequest::where('requested_by', $request->user()->id)->where('status', 'PENDING')->count() >= 3) {
            return back()->with('error', __('school.too_many_requests'));
        }
        $r = new SchoolRequest(['name' => $name, 'category' => $data['category'], 'state' => $data['state'] ?? null]);
        $r->forceFill(['requested_by' => $request->user()->id, 'status' => 'PENDING'])->save();

        return back()->with('status', __('school.requested'));
    }
}

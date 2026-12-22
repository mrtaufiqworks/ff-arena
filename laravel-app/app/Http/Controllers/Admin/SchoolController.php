<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\SchoolRequest;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SchoolController extends Controller
{
    private const CATEGORIES = ['SBP', 'MRSM', 'SMK', 'OTHER'];

    public function index(Request $request)
    {
        $q = School::query();
        if ($s = trim((string) $request->query('q'))) {
            $q->where('name_normalized', 'like', '%'.addcslashes(School::normalizeName($s), '%_').'%');
        }

        return view('admin.schools.index', [
            'schools' => $q->orderBy('name')->paginate(50)->withQueryString(),
            'requests' => SchoolRequest::with('requester')->where('status', 'PENDING')->get(),
        ]);
    }

    public function store(Request $request, AuditLogger $audit)
    {
        $data = $request->validate(['name' => 'required|string|min:3|max:160', 'category' => 'required|in:'.implode(',', self::CATEGORIES), 'state' => 'nullable|string|max:40']);
        $norm = School::normalizeName($data['name']);
        $school = School::firstOrCreate(['name_normalized' => $norm], ['name' => $norm, 'category' => $data['category'], 'state' => $data['state'] ? mb_strtoupper($data['state']) : null, 'is_active' => true]);
        $audit->log('school.created', 'school', $school->id, null, ['name' => $school->name]);

        return back()->with('status', __('school.saved'));
    }

    /** Bulk entry: one school per line, "NAME | CATEGORY | STATE" (category and state optional). */
    public function bulk(Request $request, AuditLogger $audit)
    {
        $lines = preg_split('/\R/', (string) $request->validate(['lines' => 'required|string|max:100000'])['lines']);
        $created = 0;
        $skipped = 0;
        DB::transaction(function () use ($lines, &$created, &$skipped) {
            foreach ($lines as $line) {
                $parts = array_map('trim', explode('|', $line));
                $name = School::normalizeName($parts[0] ?? '');
                if ($name === '') {
                    continue;
                }
                if (mb_strlen($name) < 3 || mb_strlen($name) > 160 || preg_match('/^[=+\-@]/', $name)) {
                    $skipped++;

                    continue;
                }
                $cat = strtoupper($parts[1] ?? 'OTHER');
                $school = School::firstOrCreate(['name_normalized' => $name], ['name' => $name,
                    'category' => in_array($cat, self::CATEGORIES, true) ? $cat : 'OTHER',
                    'state' => ! empty($parts[2]) ? mb_strtoupper(mb_substr($parts[2], 0, 40)) : null, 'is_active' => true]);
                $school->wasRecentlyCreated ? $created++ : $skipped++;
            }
        });
        $audit->log('school.bulk_added', 'school', null, null, ['created' => $created, 'skipped' => $skipped]);

        return back()->with('status', __('school.imported', ['created' => $created, 'skipped' => $skipped]));
    }

    public function update(Request $request, School $school, AuditLogger $audit)
    {
        $data = $request->validate(['name' => 'required|string|min:3|max:160', 'category' => 'required|in:'.implode(',', self::CATEGORIES), 'state' => 'nullable|string|max:40']);
        $norm = School::normalizeName($data['name']);
        abort_if(School::where('name_normalized', $norm)->where('id', '!=', $school->id)->exists(), 422, __('school.duplicate_name'));
        $before = $school->only(['name', 'category', 'state']);
        $school->fill(['name' => $norm, 'name_normalized' => $norm, 'category' => $data['category'], 'state' => $data['state'] ? mb_strtoupper($data['state']) : null])->save();
        $audit->log('school.updated', 'school', $school->id, $before, $school->only(['name', 'category', 'state']));

        return back()->with('status', __('school.saved'));
    }

    public function toggle(School $school, AuditLogger $audit)
    {
        $school->forceFill(['is_active' => ! $school->is_active])->save();
        $audit->log('school.toggled', 'school', $school->id, null, ['active' => $school->is_active]);

        return back();
    }

    /** CSV import: header name,category,state. Formula-like cells are rejected. */
    public function import(Request $request, AuditLogger $audit)
    {
        $request->validate(['csv' => 'required|file|max:2048']);
        $file = $request->file('csv');
        abort_unless(in_array(strtolower($file->getClientOriginalExtension()), ['csv', 'txt'], true), 422, __('validation.custom.upload.type'));
        $h = fopen($file->getRealPath(), 'r');
        $header = array_map(fn ($c) => strtolower(trim((string) $c, "\xEF\xBB\xBF \t")), fgetcsv($h) ?: []);
        if (! in_array('name', $header, true)) {
            return back()->with('error', __('school.csv_header'));
        }
        $created = 0;
        $skipped = 0;
        DB::transaction(function () use ($h, $header, &$created, &$skipped) {
            while (($row = fgetcsv($h)) !== false) {
                $r = array_combine(array_slice($header, 0, count($row)), array_slice($row, 0, count($header))) ?: [];
                $name = School::normalizeName((string) ($r['name'] ?? ''));
                if (mb_strlen($name) < 3 || mb_strlen($name) > 160 || preg_match('/^[=+\-@]/', $name)) {
                    $skipped++;

                    continue;
                }
                $cat = strtoupper(trim((string) ($r['category'] ?? 'OTHER')));
                $school = School::firstOrCreate(['name_normalized' => $name], ['name' => $name, 'category' => in_array($cat, self::CATEGORIES, true) ? $cat : 'OTHER',
                    'state' => isset($r['state']) && $r['state'] !== '' ? mb_strtoupper(mb_substr(trim($r['state']), 0, 40)) : null, 'is_active' => true]);
                $school->wasRecentlyCreated ? $created++ : $skipped++;
            }
        });
        fclose($h);
        $audit->log('school.csv_imported', 'school', null, null, ['created' => $created, 'skipped' => $skipped]);

        return back()->with('status', __('school.imported', ['created' => $created, 'skipped' => $skipped]));
    }

    public function decideRequest(Request $request, SchoolRequest $schoolRequest, AuditLogger $audit)
    {
        $data = $request->validate(['decision' => 'required|in:APPROVED,REJECTED', 'note' => 'nullable|string|max:500']);
        abort_unless($schoolRequest->status === 'PENDING', 422);
        DB::transaction(function () use ($schoolRequest, $data, $request) {
            $schoolId = null;
            if ($data['decision'] === 'APPROVED') {
                $schoolId = School::firstOrCreate(['name_normalized' => $schoolRequest->name], ['name' => $schoolRequest->name, 'category' => $schoolRequest->category, 'state' => $schoolRequest->state, 'is_active' => true])->id;
            }
            $schoolRequest->forceFill(['status' => $data['decision'], 'school_id' => $schoolId, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'review_note' => $data['note'] ?? null])->save();
        });
        $audit->log('school.request_'.strtolower($data['decision']), 'school_request', (string) $schoolRequest->id);
        app(\App\Services\Notify::class)->user($schoolRequest->requester, 'school_request_'.strtolower($data['decision']), ['school' => $schoolRequest->name]);

        return back()->with('status', __('school.request_decided'));
    }
}

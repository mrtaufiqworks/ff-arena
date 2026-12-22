<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Backup;
use App\Services\AuditLogger;
use App\Services\Privacy\BackupService;
use Illuminate\Http\Request;

/** Super Admin backup management. Restoration is deliberately CLI-only (php artisan ffarena:restore). */
class BackupController extends Controller
{
    public function index(BackupService $svc)
    {
        return view('admin.backups', ['backups' => Backup::latest('id')->get(), 'dir' => $svc->dir()]);
    }

    public function store(Request $request, BackupService $svc)
    {
        @set_time_limit(120);
        $svc->create($request->user(), true, $request->boolean('documents'));

        return back()->with('status', __('backups.created'));
    }

    public function download(Backup $backup, BackupService $svc, AuditLogger $audit)
    {
        $audit->log('backup.downloaded', 'backup', (string) $backup->id);

        return response()->download($svc->dir().'/'.$backup->filename, $backup->filename, ['Cache-Control' => 'no-store, private', 'Content-Type' => 'application/octet-stream']);
    }

    public function destroy(Backup $backup, BackupService $svc, AuditLogger $audit)
    {
        @unlink($svc->dir().'/'.$backup->filename);
        $audit->log('backup.deleted', 'backup', (string) $backup->id);
        $backup->delete();

        return back()->with('status', __('backups.deleted'));
    }

    public function verify(Backup $backup, BackupService $svc)
    {
        try {
            $b = $svc->open($backup->filename);

            return back()->with('status', __('backups.verified', ['tables' => count($b['database']), 'documents' => count($b['documents'])]));
        } catch (\Throwable $e) {
            return back()->with('error', __('backups.verify_failed', ['error' => $e->getMessage()]));
        }
    }
}

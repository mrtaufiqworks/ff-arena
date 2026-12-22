<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\CurrentTournament;
use App\Services\Reports\PdfRenderer;
use App\Services\Reports\ReportService;
use Illuminate\Http\Request;

/** Authorised exports (spec §33): CSV (Excel-compatible), PDF and print-friendly HTML. */
class ReportController extends Controller
{
    public function index()
    {
        return view('admin.reports.index', ['reports' => ReportService::REPORTS, 'privateCapable' => ReportService::PRIVATE_CAPABLE]);
    }

    public function export(Request $request, string $report, CurrentTournament $current, ReportService $reports, PdfRenderer $pdf, AuditLogger $audit)
    {
        abort_unless(in_array($report, ReportService::REPORTS, true), 404);
        $format = in_array($request->query('format'), ['csv', 'pdf', 'html'], true) ? $request->query('format') : 'html';
        $private = $request->boolean('private');
        if ($private) {
            abort_unless($request->user()->hasPermission('reports.export_private'), 403);
            // Step-up authentication for personal-data exports.
            if (time() - (int) $request->session()->get('ff_reauth_at', 0) > config('ffarena.reauth_minutes') * 60) {
                $request->session()->put('url.intended', $request->fullUrl());

                return redirect()->route('reauth.show');
            }
        }
        if ($report === 'audit_summary') {
            abort_unless($request->user()->hasPermission('audit.view'), 403);
        }
        $t = $current->require();
        $data = $reports->build($t, $report, $private);
        $audit->log($private ? 'report.exported_private' : 'report.exported', 'report', $report, null, ['format' => $format, 'rows' => count($data['rows'])]);
        $filename = 'ff-'.str_replace('_', '-', $report).'-'.now()->format('Ymd-His');

        return match ($format) {
            'csv' => response($reports->csv($data), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="'.$filename.'.csv"', 'Cache-Control' => 'no-store, private']),
            'pdf' => $pdf->download(view('pdf.report', ['t' => $t, 'r' => $data, 'private' => $private])->render(), $filename.'.pdf', count($data['headers']) > 7 ? 'landscape' : 'portrait'),
            default => response()->view('admin.reports.print', ['t' => $t, 'r' => $data, 'private' => $private, 'key' => $report])->header('Cache-Control', 'no-store, private'),
        };
    }
}

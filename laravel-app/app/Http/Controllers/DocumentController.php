<?php

namespace App\Http\Controllers;

use App\Models\PrivateDocument;
use App\Services\AuditLogger;
use App\Services\Integration\DocumentService;
use Illuminate\Http\Request;

/**
 * The ONLY route through which private documents are served (spec §5.3).
 * Policy check on every request, audit on every access, no-store caching,
 * forced download for PDFs (untrusted content never renders inline).
 */
class DocumentController extends Controller
{
    public function show(Request $request, PrivateDocument $document, DocumentService $docs, AuditLogger $audit)
    {
        $this->authorize('view', $document);
        $audit->log('document.accessed', 'document', $document->id, null, ['kind' => $document->kind]);
        try {
            $bytes = $docs->read($document);
        } catch (\Throwable) {
            abort(503, __('errors.document_unavailable'));
        }
        $isImage = str_starts_with($document->mime, 'image/');
        $ext = match ($document->mime) { 'application/pdf' => 'pdf', 'image/png' => 'png', default => 'jpg' };

        return response($bytes, 200, [
            'Content-Type' => $document->mime,
            'Content-Disposition' => ($isImage && ! $request->boolean('download') ? 'inline' : 'attachment').'; filename="'.$document->kind.'-'.substr($document->id, 0, 8).'.'.$ext.'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; sandbox",
        ]);
    }
}

<?php

namespace App\Services\Reports;

use Dompdf\Dompdf;
use Dompdf\Options;

/** Server-side PDF rendering with remote fetching, PHP and JavaScript disabled. */
class PdfRenderer
{
    public function render(string $html, string $paper = 'A4', string $orientation = 'portrait'): string
    {
        $o = new Options;
        $o->setIsRemoteEnabled(false);
        $o->setIsPhpEnabled(false);
        $o->setIsJavascriptEnabled(false);
        $o->setDefaultFont('DejaVu Sans');
        $o->setChroot([resource_path('views/pdf')]);
        $d = new Dompdf($o);
        $d->loadHtml($html);
        $d->setPaper($paper, $orientation);
        $d->render();

        return $d->output();
    }

    public function download(string $html, string $filename, string $orientation = 'portrait')
    {
        return response($this->render($html, 'A4', $orientation), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}

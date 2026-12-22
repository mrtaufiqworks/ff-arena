<?php

namespace App\Services\Uploads;

use App\Exceptions\BusinessRuleException;
use Illuminate\Http\UploadedFile;

/**
 * Server-side upload validation (spec §26.5). Checks size, extension, real
 * content type (magic bytes), image integrity and dimensions; images are
 * re-encoded with GD, which strips EXIF/metadata and any trailing payloads.
 * PDFs containing active content (JavaScript, launch actions, embedded files)
 * are rejected. No malware scanning is claimed: see KNOWN_LIMITATIONS.md.
 */
class FileInspector
{
    private const MIME = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
    ];

    private const DANGEROUS_EXT = ['php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'pht', 'html', 'htm', 'svg', 'js', 'exe', 'sh', 'bat', 'cmd', 'cgi', 'pl', 'py', 'asp', 'aspx', 'jsp', 'htaccess', 'zip', 'rar', '7z'];

    /** @return array{bytes:string, mime:string, ext:string} */
    public function inspect(UploadedFile $file, array $allowedExt, bool $isPhoto = false): array
    {
        if (! $file->isValid()) {
            throw new BusinessRuleException(__('validation.custom.upload.failed'), 'file');
        }
        $maxBytes = config('ffarena.uploads.max_kb') * 1024;
        if ($file->getSize() <= 0 || $file->getSize() > $maxBytes) {
            throw new BusinessRuleException(__('validation.custom.upload.size', ['max' => (int) (config('ffarena.uploads.max_kb') / 1024)]), 'file');
        }

        $original = strtolower($file->getClientOriginalName());
        $parts = explode('.', $original);
        array_shift($parts);
        foreach ($parts as $p) {
            if (in_array($p, self::DANGEROUS_EXT, true)) {
                throw new BusinessRuleException(__('validation.custom.upload.type'), 'file');
            }
        }
        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, $allowedExt, true)) {
            throw new BusinessRuleException(__('validation.custom.upload.type'), 'file');
        }

        $bytes = (string) file_get_contents($file->getRealPath());
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: '';
        if (! in_array($mime, self::MIME[$ext] ?? [], true)) {
            throw new BusinessRuleException(__('validation.custom.upload.type'), 'file');
        }

        if ($mime === 'application/pdf') {
            $this->assertSafePdf($bytes);

            return ['bytes' => $bytes, 'mime' => $mime, 'ext' => 'pdf'];
        }

        $clean = $this->reencodeImage($bytes, $mime, $isPhoto);

        return ['bytes' => $clean, 'mime' => $mime, 'ext' => $mime === 'image/png' ? 'png' : 'jpg'];
    }

    /** Public team logo: re-encode to PNG (keeps transparency), max 512x512. */
    public function sanitiseLogo(UploadedFile $file): string
    {
        $r = $this->inspect($file, ['png', 'jpg', 'jpeg']);
        $img = @imagecreatefromstring($r['bytes']);
        if (! $img) {
            throw new BusinessRuleException(__('validation.custom.upload.corrupt'), 'logo');
        }
        $w = imagesx($img);
        $h = imagesy($img);
        if ($w < 64 || $h < 64) {
            throw new BusinessRuleException(__('validation.custom.upload.too_small', ['min' => 64]), 'logo');
        }
        $scale = min(1, 512 / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $out = imagecreatetruecolor($nw, $nh);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagepng($out, null, 6);

        return (string) ob_get_clean();
    }

    private function reencodeImage(string $bytes, string $mime, bool $isPhoto): string
    {
        $info = @getimagesizefromstring($bytes);
        if (! $info || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 40_000_000) {
            throw new BusinessRuleException(__('validation.custom.upload.corrupt'), 'file');
        }
        if ($isPhoto && ($info[0] < 200 || $info[1] < 250)) {
            throw new BusinessRuleException(__('validation.custom.upload.photo_small'), 'photo');
        }
        $img = @imagecreatefromstring($bytes);
        if (! $img) {
            throw new BusinessRuleException(__('validation.custom.upload.corrupt'), 'file');
        }
        // Respect camera orientation before metadata is discarded.
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));
            $img = match ($exif['Orientation'] ?? 1) {
                3 => imagerotate($img, 180, 0),
                6 => imagerotate($img, -90, 0),
                8 => imagerotate($img, 90, 0),
                default => $img,
            };
        }
        // Downscale very large images to keep storage and card rendering light.
        $w = imagesx($img);
        $h = imagesy($img);
        $max = $isPhoto ? 1200 : 2400;
        if (max($w, $h) > $max) {
            $s = $max / max($w, $h);
            $img = imagescale($img, (int) round($w * $s), (int) round($h * $s));
        }
        ob_start();
        if ($mime === 'image/png') {
            imagesavealpha($img, true);
            imagepng($img, null, 6);
        } else {
            imagejpeg($img, null, 88);
        }

        return (string) ob_get_clean();
    }

    private function assertSafePdf(string $bytes): void
    {
        if (! str_starts_with($bytes, '%PDF-') || ! str_contains(substr($bytes, -2048), '%%EOF')) {
            throw new BusinessRuleException(__('validation.custom.upload.corrupt'), 'file');
        }
        if (preg_match('#/(JavaScript|JS|Launch|EmbeddedFile|RichMedia|XFA|OpenAction\s*<<[^>]*/S\s*/JavaScript)#', $bytes)) {
            throw new BusinessRuleException(__('validation.custom.upload.pdf_active'), 'file');
        }
    }
}

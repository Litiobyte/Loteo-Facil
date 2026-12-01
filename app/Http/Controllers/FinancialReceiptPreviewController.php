<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinancialReceiptPreviewController extends Controller
{
    public function __invoke(Request $request, string $filename): StreamedResponse
    {
        abort_unless($request->hasValidSignature(), 403);
        abort_unless(
            $request->user()?->hasAnyRole(['admin', 'super_admin'])
                && (int) $request->query('user') === $request->user()->getKey(),
            403,
        );
        abort_unless(
            preg_match('~\A[A-Za-z0-9]{30,40}(?:-meta[A-Za-z0-9_+=-]+-)?\.(?:bin|pdf|jpg|jpeg|png|webp)\z~', $filename),
            404,
        );

        $storage = FileUploadConfiguration::storage();
        $path = FileUploadConfiguration::path($filename);
        abort_unless($storage->exists($path), 404);
        $stream = $storage->readStream($path);
        abort_unless(is_resource($stream), 404);
        try {
            $bytes = fread($stream, 8192);
            $mimeType = is_string($bytes) ? (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) : false;
        } finally {
            fclose($stream);
        }
        abort_unless(in_array($mimeType, [
            'application/pdf', 'image/jpeg', 'image/png', 'image/webp',
        ], true), 404);

        return $storage->response($path, $filename, [
            'Content-Type' => $mimeType,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }
}

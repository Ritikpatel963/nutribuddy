<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;

class StorageController extends Controller
{
    /** Extensions allowed to render inline; all others download as attachments with nosniff. */
    private const INLINE_SAFE_EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'gif', 'webp', 'mp4', 'mov', 'webm', 'pdf',
    ];

    public function showPublic(string $path)
    {
        $normalizedPath = trim(str_replace('\\', '/', $path));
        $segments = explode('/', $normalizedPath);

        abort_if(
            $normalizedPath === ''
            || str_contains($normalizedPath, "\0")
            || str_starts_with($normalizedPath, '/')
            || in_array('..', $segments, true),
            404
        );

        $disk = Storage::disk('public');

        abort_unless($disk->exists($normalizedPath), 404);

        $headers = [
            'Cache-Control' => 'public, max-age=31536000',
            'X-Content-Type-Options' => 'nosniff',
        ];

        $ext = strtolower(pathinfo($normalizedPath, PATHINFO_EXTENSION));
        if (! in_array($ext, self::INLINE_SAFE_EXTENSIONS, true)) {
            $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($normalizedPath)) ?: 'download';
            $headers['Content-Disposition'] = 'attachment; filename="' . $safeName . '"';
        }

        return $disk->response($normalizedPath, null, $headers);
    }
}

<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;

class DocumentSignatureImages
{
    public static function fromSettings(): array
    {
        $keys = ['stamp' => 'company_stamp_path', 'signature' => 'company_signature_path'];
        $paths = Setting::whereIn('key', array_values($keys))->pluck('value', 'key');
        $disk = Storage::disk('public');
        $images = [];

        foreach ($keys as $name => $key) {
            $path = $paths->get($key);
            if (!$path || !$disk->exists($path)) {
                continue;
            }

            $mime = $disk->mimeType($path);
            if (in_array($mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/svg+xml'], true)) {
                $images[$name] = 'data:' . $mime . ';base64,' . base64_encode($disk->get($path));
            }
        }

        return $images;
    }
}

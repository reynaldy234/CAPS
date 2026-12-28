<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Menu photo handling.
 *
 * The `products.image` column holds one of three things:
 *   null                  -> no photo, the UI draws a local placeholder
 *   https://...           -> an external URL the owner pasted in
 *   products/xxx.jpg      -> an uploaded file under storage/app/public
 *
 * The three cases are distinguished by looking at the value, so old rows with
 * pasted URLs keep working and no migration is needed.
 *
 * Uploads are resized on the way in. Phone photos are routinely 4000px wide and
 * 3-5 MB, which is wasteful on a cafe's mobile data, and the menu only ever
 * shows them at a few hundred pixels.
 */
class ProductImage
{
    public const DIRECTORY = 'products';

    public const MAX_UPLOAD_KB = 4096;

    /** Longest edge after resizing, in pixels. */
    public const MAX_DIMENSION = 900;

    public const ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    /**
     * The public URL used in the page, or null when the owner pasted a URL.
     */
    public static function url(?string $image, ?string $name = null): ?string
    {
        $image = trim((string) $image);

        if ($image === '') {
            return $name ? (self::localIllustrationFor($name) ?: null) : null;
        }

        if (self::isExternal($image)) {
            if ($name && str_contains($image, 'unsplash.com')) {
                $local = self::localIllustrationFor($name);
                if ($local !== null) {
                    // '' = a dish whose own photo is not in place yet: draw the placeholder.
                    return $local === '' ? null : $local;
                }
            }
            return $image;
        }

        return '/storage/'.$image;
    }

    /**
     * Dishes that must only ever show their own photo. Drop the file into
     * public/assets/images/menu/ as <slug>.jpg|jpeg|png|webp and it is used;
     * until then the menu shows the icon placeholder rather than a borrowed
     * photo of a different dish.
     */
    public const DEDICATED_PHOTOS = [
        'caramel' => 'caramel-macchiato',
        'gula aren' => 'es-kopi-susu-gula-aren',
        'ayam bakar' => 'ayam-bakar-madu-pedas',
        'tahu' => 'tahu-cabe-garam',
        'cireng' => 'cireng-bumbu-rujak',
        'mie goreng' => 'mie-goreng-seafood',
        'buntut' => 'sop-buntut',
        'berry' => 'berry-sunset-sparkler',
        'alpukat' => 'jus-alpukat',
        'mangga' => 'jus-mangga',
    ];

    /**
     * Local photo for a seeded menu item: a URL, '' when the dish has a
     * dedicated photo slot that is still empty, or null when nothing matches.
     */
    public static function localIllustrationFor(string $name): ?string
    {
        $pName = strtolower($name);

        foreach (self::DEDICATED_PHOTOS as $keyword => $slug) {
            if (str_contains($pName, $keyword)) {
                return self::menuPhoto($slug) ?? '';
            }
        }

        if (str_contains($pName, 'gula aren') || str_contains($pName, 'aren') || str_contains($pName, 'caramel') || str_contains($pName, 'kopi')) {
            return '/assets/images/ChatGPT-Image-Oct-2_-2026_-09_13_15-PM-2.png';
        }
        if (str_contains($pName, 'v60') || str_contains($pName, 'gayo') || str_contains($pName, 'americano')) {
            return '/assets/images/ChatGPT-Image-Oct-2_-2026_-09_13_16-PM-3.png';
        }
        if (str_contains($pName, 'matcha')) {
            return '/assets/images/ChatGPT-Image-Oct-2_-2026_-09_13_17-PM-4.png';
        }
        if (str_contains($pName, 'nasi goreng')) {
            return '/assets/images/ChatGPT-Image-Oct-2_-2026_-09_13_19-PM-5.png';
        }
        if (str_contains($pName, 'sandwich')) {
            return '/assets/images/ChatGPT-Image-Oct-2_-2026_-09_13_20-PM-6.png';
        }
        if (str_contains($pName, 'croissant')) {
            return '/assets/images/ChatGPT-Image-Oct-2_-2026_-09_28_55-PM-1.png';
        }
        if (str_contains($pName, 'avocado toast') || str_contains($pName, 'roti alpukat')) {
            return '/assets/images/ChatGPT-Image-Oct-2_-2026_-09_28_56-PM-2.png';
        }
        if (str_contains($pName, 'kentang') || str_contains($pName, 'truffle') || str_contains($pName, 'fries')) {
            return '/assets/images/ChatGPT-Image-Oct-2_-2026_-09_13_21-PM-7.png';
        }
        return null;
    }

    private static function menuPhoto(string $slug): ?string
    {
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $extension) {
            $relative = "assets/images/menu/{$slug}.{$extension}";
            if (is_file(public_path($relative))) {
                return '/'.$relative;
            }
        }

        return null;
    }

    public static function isExternal(?string $image): bool
    {
        return str_starts_with(trim((string) $image), 'http://')
            || str_starts_with(trim((string) $image), 'https://');
    }

    public static function isManagedBlob(?string $image): bool
    {
        $trimmed = trim((string) $image);

        return self::isExternal($trimmed)
            && str_contains($trimmed, '.blob.vercel-storage.com/');
    }

    /**
     * Store an uploaded photo, downscaling it first.
     *
     * When BLOB_READ_WRITE_TOKEN is configured (Vercel Production & Preview),
     * uploads directly to Vercel Blob so the photo persists across serverless
     * invocations and is served from Vercel's public CDN. Falls back to the
     * local `public` disk for localhost/VPS installs.
     *
     * @return string the value to persist in products.image
     */
    public static function store(UploadedFile $file): string
    {
        $extension = strtolower($file->getClientOriginalExtension()) ?: 'jpg';

        if (! in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $extension = 'jpg';
        }

        $name = Str::random(20).'.'.$extension;
        $relative = self::DIRECTORY.'/'.$name;

        $temporary = $file->getRealPath();

        if (self::canResize($file)) {
            $temporary = self::resize($temporary, $extension);
        }

        try {
            $bytes = (string) file_get_contents($temporary);
            $mimeType = match ($extension) {
                'png' => 'image/png',
                'webp' => 'image/webp',
                default => 'image/jpeg',
            };

            $blobToken = self::blobToken();
            if ($blobToken !== '') {
                return self::uploadToVercelBlob($relative, $bytes, $mimeType, $blobToken);
            }

            $disk = Storage::disk('public');

            if (! $disk->exists(self::DIRECTORY)) {
                $disk->makeDirectory(self::DIRECTORY);
            }

            $disk->put($relative, $bytes);

            return $relative;
        } finally {
            if ($temporary !== $file->getRealPath() && is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    /**
     * Remove a previously uploaded file. Unmanaged external URLs are left alone.
     */
    public static function delete(?string $image): void
    {
        $image = trim((string) $image);

        if ($image === '') {
            return;
        }

        if (self::isManagedBlob($image)) {
            $blobToken = self::blobToken();
            if ($blobToken !== '') {
                try {
                    Http::withHeaders([
                        'Authorization' => 'Bearer '.$blobToken,
                        'x-api-version' => '7',
                    ])
                        ->withOptions(self::httpOptions())
                        ->timeout(15)
                        ->post('https://blob.vercel-storage.com/delete', [
                            'urls' => [$image],
                        ]);
                } catch (\Throwable $e) {
                    Log::warning('Failed to delete product image from Vercel Blob', [
                        'url' => $image,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            return;
        }

        if (self::isExternal($image)) {
            return;
        }

        Storage::disk('public')->delete($image);
    }

    private static function blobToken(): string
    {
        return trim((string) config('services.vercel_blob.token', ''));
    }

    private static function uploadToVercelBlob(string $pathname, string $bytes, string $mimeType, string $token): string
    {
        $response = Http::withHeaders([
            'Authorization' => 'Bearer '.$token,
            'x-api-version' => '7',
            'x-content-type' => $mimeType,
            'x-add-random-suffix' => '0',
        ])
            ->withOptions(self::httpOptions())
            ->timeout(25)
            ->withBody($bytes, $mimeType)
            ->put('https://blob.vercel-storage.com/'.ltrim($pathname, '/'));

        if (! $response->successful()) {
            Log::error('Vercel Blob upload failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            throw new RuntimeException('Gagal mengunggah foto menu ke cloud storage (HTTP '.$response->status().')');
        }

        $url = trim((string) $response->json('url', ''));
        if ($url === '') {
            throw new RuntimeException('Gagal membaca URL foto dari cloud storage');
        }

        return $url;
    }

    private static function httpOptions(): array
    {
        $options = [];
        $caBundle = ini_get('curl.cainfo') ?: ini_get('openssl.cafile');

        if (! $caBundle || ! is_file($caBundle)) {
            foreach ([
                'C:/Program Files/Git/mingw64/etc/ssl/certs/ca-bundle.crt',
                'C:/xampp/apache/bin/curl-ca-bundle.crt',
                '/etc/ssl/certs/ca-certificates.crt',
                '/etc/pki/tls/certs/ca-bundle.crt',
            ] as $candidate) {
                if (is_file($candidate)) {
                    $options['verify'] = $candidate;
                    break;
                }
            }
        }

        return $options;
    }

    private static function canResize(UploadedFile $file): bool
    {
        return function_exists('imagecreatetruecolor')
            && function_exists('imagecopyresampled')
            && in_array($file->getMimeType(), ['image/jpeg', 'image/png'], true);
    }

    /**
     * Downscale to MAX_DIMENSION, preserving aspect ratio.
     *
     * @return string path to the resized temporary file
     */
    private static function resize(string $source, string $extension): string
    {
        $info = @getimagesize($source);

        if ($info === false) {
            return $source;
        }

        [$width, $height] = $info;

        $type = $info[2];
        $image = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($source),
            IMAGETYPE_PNG => @imagecreatefrompng($source),
            default => false,
        };

        if ($image === false) {
            return $source;
        }

        $scale = min(1.0, self::MAX_DIMENSION / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($newWidth, $newHeight);

        // PNG transparency must survive the copy or drinks get a black box.
        if ($type === IMAGETYPE_PNG) {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
        }

        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        $target = tempnam(sys_get_temp_dir(), 'img').'.'.$extension;

        if ($extension === 'png') {
            imagepng($canvas, $target, 6);
        } else {
            imagejpeg($canvas, $target, 85);
        }

        imagedestroy($image);
        imagedestroy($canvas);

        return is_file($target) ? $target : $source;
    }
}

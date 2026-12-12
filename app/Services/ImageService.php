<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ImageService
{
    /**
     * Perkecil gambar (sisi terpanjang maksimal $maks px), putar sesuai arah foto kamera,
     * simpan sebagai WebP (atau JPEG kalau WebP tidak didukung), lalu kembalikan path di disk "public".
     */
    public static function simpan(UploadedFile $file, string $folder, int $maks = 800): string
    {
        $src = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $src) {
            throw ValidationException::withMessages(['gambar' => 'Gambar tidak bisa dibaca. Coba foto atau file lain.']);
        }

        // foto dari kamera HP/tablet sering menyimpan arah putar di data EXIF
        if (function_exists('exif_read_data') && in_array(strtolower($file->getClientOriginalExtension()), ['jpg', 'jpeg'], true)) {
            $exif = @exif_read_data($file->getRealPath());
            $angle = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 1] ?? 0;
            if ($angle !== 0) {
                $rot = imagerotate($src, $angle, 0);
                if ($rot) {
                    $src = $rot;
                }
            }
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $skala = min(1, $maks / max($w, $h));
        $nw = max(1, (int) round($w * $skala));
        $nh = max(1, (int) round($h * $skala));

        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255)); // latar putih untuk PNG transparan
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        ob_start();
        if (function_exists('imagewebp')) {
            imagewebp($dst, null, 82);
            $ext = 'webp';
        } else {
            imagejpeg($dst, null, 85);
            $ext = 'jpg';
        }
        $biner = (string) ob_get_clean();

        $path = trim($folder, '/') . '/' . Str::uuid() . '.' . $ext;
        Storage::disk('public')->put($path, $biner);

        return $path;
    }

    public static function hapus(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }
}
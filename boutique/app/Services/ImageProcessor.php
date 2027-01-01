<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Photos de téléphone (3 à 5 Mo) -> WebP léger pour la 3G.
 * Grande image 1080 px (~100 Ko) + vignette 400 px (~20 Ko) pour la grille.
 * GD uniquement : aucune dépendance en plus.
 */
class ImageProcessor
{
    public const LARGE = 1080;

    public const THUMB = 400;

    public const QUALITY = 75;

    /** Plus grand côté gardé en mémoire : au-delà, aucune de nos images n'en a besoin. */
    private const WORK = 1600;

    public const LOGO = 320;

    /** Couverture de la vitrine, en 5:2. */
    public const COVER_WIDTH = 1200;

    public const COVER_HEIGHT = 480;

    /** Aperçu des liens partagés (WhatsApp, Facebook) : 1200 × 630, format conseillé par ces apps. */
    public const PREVIEW_WIDTH = 1200;

    public const PREVIEW_HEIGHT = 630;

    /**
     * @return array{path:string, thumb_path:string}
     */
    public function storeProductPhoto(UploadedFile $file, string $directory, string $disk = 'public'): array
    {
        $image = $this->load($file);
        $name = $directory.'/'.Str::ulid();

        $path = $name.'.webp';
        $thumb = $name.'-400.webp';
        Storage::disk($disk)->put($path, $this->encode($this->resize($image, self::LARGE)));
        Storage::disk($disk)->put($thumb, $this->encode($this->resize($image, self::THUMB, square: true)));
        imagedestroy($image);

        return ['path' => $path, 'thumb_path' => $thumb];
    }

    /** Logo entier sur un carré blanc : un logo large ou transparent n'est jamais coupé. */
    public function storeLogo(UploadedFile $file, string $directory, string $disk = 'public'): string
    {
        $src = $this->load($file);
        $w = imagesx($src);
        $h = imagesy($src);
        $canvas = imagecreatetruecolor(self::LOGO, self::LOGO);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        $ratio = self::LOGO / max($w, $h);
        $nw = max(1, (int) round($w * $ratio));
        $nh = max(1, (int) round($h * $ratio));
        imagecopyresampled($canvas, $src, intdiv(self::LOGO - $nw, 2), intdiv(self::LOGO - $nh, 2), 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);

        return $this->put($canvas, $directory, $disk);
    }

    /** Bandeau en haut de la vitrine : la photo recadrée au centre, en 5:2. */
    public function storeCover(UploadedFile $file, string $directory, string $disk = 'public'): string
    {
        $src = $this->load($file);
        $w = imagesx($src);
        $h = imagesy($src);
        $ratio = self::COVER_WIDTH / self::COVER_HEIGHT;
        $cw = min($w, (int) round($h * $ratio));
        $ch = min($h, (int) round($w / $ratio));
        $nw = min(self::COVER_WIDTH, $cw);
        $nh = max(1, (int) round($nw / $ratio));
        $canvas = imagecreatetruecolor($nw, $nh);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $src, 0, 0, intdiv($w - $cw, 2), intdiv($h - $ch, 2), $nw, $nh, $cw, $ch);
        imagedestroy($src);

        return $this->put($canvas, $directory, $disk);
    }

    private function put(\GdImage $image, string $directory, string $disk): string
    {
        $path = $directory.'/'.Str::ulid().'.webp';
        Storage::disk($disk)->put($path, $this->encode($image));

        return $path;
    }

    /** Une seule image réduite (preuve de paiement). */
    public function storeSingle(UploadedFile $file, string $directory, string $disk, int $max = self::LARGE): string
    {
        $image = $this->load($file);
        $path = $directory.'/'.Str::ulid().'.webp';
        Storage::disk($disk)->put($path, $this->encode($this->resize($image, $max)));
        imagedestroy($image);

        return $path;
    }

    /**
     * Aperçu JPEG d'une photo, créé à la première demande puis gardé à côté d'elle.
     * WhatsApp n'affiche pas toujours le WebP et ignore les images de plus de 300 Ko :
     * on livre un JPEG d'environ 100 Ko, la photo entière sur fond indigo.
     */
    public function preview(string $path, string $disk = 'public'): ?string
    {
        $storage = Storage::disk($disk);
        $target = self::previewPath($path);

        if ($storage->exists($target)) {
            return $target;
        }

        $src = $storage->exists($path) ? @imagecreatefromstring((string) $storage->get($path)) : false;
        if (! $src) {
            return null;
        }

        $canvas = imagecreatetruecolor(self::PREVIEW_WIDTH, self::PREVIEW_HEIGHT);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 0x1E, 0x1B, 0x4B));

        $w = imagesx($src);
        $h = imagesy($src);
        $ratio = min(self::PREVIEW_WIDTH / $w, self::PREVIEW_HEIGHT / $h);
        $nw = (int) round($w * $ratio);
        $nh = (int) round($h * $ratio);
        imagecopyresampled($canvas, $src, intdiv(self::PREVIEW_WIDTH - $nw, 2), intdiv(self::PREVIEW_HEIGHT - $nh, 2), 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);

        ob_start();
        imagejpeg($canvas, null, 80);
        imagedestroy($canvas);
        $storage->put($target, (string) ob_get_clean());

        return $target;
    }

    /** stores/1/products/abc.webp -> stores/1/products/abc-og.jpg */
    public static function previewPath(string $path): string
    {
        return preg_replace('/\.[a-z0-9]+$/i', '', $path).'-og.jpg';
    }

    /** Photo réduite en JPEG, sans les données du téléphone (date, position GPS) : pour l'aide à l'écriture par IA. */
    public function jpeg(UploadedFile|string $source, int $max = 768): string
    {
        $src = $source instanceof UploadedFile ? $this->load($source) : @imagecreatefromstring($source);
        if (! $src) {
            throw new RuntimeException('Image illisible.');
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $ratio = min(1, $max / max($w, $h));
        $nw = max(1, (int) round($w * $ratio));
        $nh = max(1, (int) round($h * $ratio));
        $canvas = imagecreatetruecolor($nw, $nh);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);

        ob_start();
        imagejpeg($canvas, null, 82);
        imagedestroy($canvas);

        return (string) ob_get_clean();
    }

    private function load(UploadedFile $file): \GdImage
    {
        $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $image) {
            throw new RuntimeException('Image illisible.');
        }

        // Réduite avant d'être redressée : une photo de 50 mégapixels n'occupe qu'une fois sa place en mémoire.
        if (max(imagesx($image), imagesy($image)) > self::WORK) {
            $small = $this->resize($image, self::WORK);
            imagedestroy($image);
            $image = $small;
        }

        // Les photos de téléphone sont souvent "couchées" : on applique l'orientation EXIF.
        if (function_exists('exif_read_data') && in_array($file->getMimeType(), ['image/jpeg', 'image/jpg'], true)) {
            $orientation = (int) (@exif_read_data($file->getRealPath())['Orientation'] ?? 1);
            $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;
            if ($angle !== 0) {
                $rotated = imagerotate($image, $angle, 0);
                imagedestroy($image);
                $image = $rotated;
            }
        }

        return $image;
    }

    private function resize(\GdImage $src, int $max, bool $square = false): \GdImage
    {
        $w = imagesx($src);
        $h = imagesy($src);

        if ($square) {
            // Recadrage carré centré pour la grille.
            $side = min($w, $h);
            $sx = intdiv($w - $side, 2);
            $sy = intdiv($h - $side, 2);
            $size = min($max, $side);
            $dst = imagecreatetruecolor($size, $size);
            imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $size, $size, $side, $side);

            return $dst;
        }

        $ratio = min(1, $max / max($w, $h));
        $nw = max(1, (int) round($w * $ratio));
        $nh = max(1, (int) round($h * $ratio));
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        return $dst;
    }

    private function encode(\GdImage $image): string
    {
        ob_start();
        imagewebp($image, null, self::QUALITY);
        imagedestroy($image);

        return (string) ob_get_clean();
    }
}

<?php

namespace App\Services;

use App\Exceptions\PictureException;
use Illuminate\Http\UploadedFile;

class PostPictureResizer
{
    public const MAX_WIDTH = 400;

    public const MAX_HEIGHT = 300;

    public const MAX_UPLOAD_KILOBYTES = 2048;

    public const REJECTED = 'Please upload a readable JPG, PNG or WebP image.';

    public const TOO_LARGE = 'This picture is larger than 2 MB.';

    /**
     * Sniffed image type => stored extension, encoder, and that encoder's quality/compression
     * argument.
     */
    private const FORMATS = [
        IMAGETYPE_JPEG => ['jpeg', 'imagejpeg', 90],
        IMAGETYPE_PNG => ['png', 'imagepng', 6],
        IMAGETYPE_WEBP => ['webp', 'imagewebp', 90],
    ];

    /**
     * Apply the EXIF orientation, scale the image to fit inside 400x300 without upscaling, and
     * re-encode it in its source format so a transparent PNG stays transparent.
     *
     * @return array{bytes: string, extension: string, width: int, height: int}
     */
    public function normalize(UploadedFile $file): array
    {
        if ((int) $file->getSize() > self::MAX_UPLOAD_KILOBYTES * 1024) {
            throw new PictureException(self::TOO_LARGE);
        }

        $path = $file->getRealPath();
        $detected = $path === false ? false : @getimagesize($path);
        $type = $detected === false ? null : $detected[2];

        if (! isset(self::FORMATS[$type])) {
            throw new PictureException(self::REJECTED);
        }

        [$extension, $encoder, $quality] = self::FORMATS[$type];

        $source = @imagecreatefromstring((string) @file_get_contents($path));

        if ($source === false) {
            throw new PictureException(self::REJECTED);
        }

        $source = $this->orient($source, $path);

        if (! imageistruecolor($source)) {
            imagepalettetotruecolor($source);
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);

        if ($sourceWidth < 1 || $sourceHeight < 1) {
            imagedestroy($source);
            throw new PictureException(self::REJECTED);
        }

        $scale = min(1.0, self::MAX_WIDTH / $sourceWidth, self::MAX_HEIGHT / $sourceHeight);
        $width = max(1, (int) round($sourceWidth * $scale));
        $height = max(1, (int) round($sourceHeight * $scale));

        $target = imagecreatetruecolor($width, $height);

        if ($target === false) {
            imagedestroy($source);
            throw new PictureException(self::REJECTED);
        }

        // Blending left on would composite a transparent source onto the default black canvas.
        imagealphablending($target, false);
        imagesavealpha($target, true);

        imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, $sourceWidth, $sourceHeight);
        imagedestroy($source);

        ob_start();
        $encoder($target, null, $quality);
        $bytes = (string) ob_get_clean();
        imagedestroy($target);

        if ($bytes === '') {
            throw new PictureException(self::REJECTED);
        }

        return [
            'bytes' => $bytes,
            'extension' => $extension,
            'width' => $width,
            'height' => $height,
        ];
    }

    /**
     * Rotate according to EXIF orientation before resizing when the extension is available.
     *
     * @param  resource|\GdImage  $source
     * @return resource|\GdImage
     */
    private function orient($source, string $path)
    {
        if (! function_exists('exif_read_data')) {
            return $source;
        }

        $exif = @exif_read_data($path);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $source;
        }

        $rotated = @imagerotate($source, $angle, 0);

        if ($rotated === false) {
            return $source;
        }

        imagedestroy($source);

        return $rotated;
    }
}

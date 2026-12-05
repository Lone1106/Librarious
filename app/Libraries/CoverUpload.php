<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * Covers uploaded by administrators on the book form (instead of, or replacing, the one loaded online), compressed by
 * ImageCompressor into public/uploads/covers/ under a random name – opaque (transparency → white).
 */
final class CoverUpload
{
    public const FIELD      = 'cover_file';
    public const MAX_KB     = 10240;  // phone photos – the server's upload_max_filesize may be lower (see maxLabel())
    public const MAX_WIDTH  = 600;    // stored size – plenty for the detail page (shown at ≤ 300 px, ×2 for sharp screens)
    public const MAX_HEIGHT = 900;

    /**
     * Rules for the cover upload, with the app's messages. Empty if no file was chosen.
     *
     * @return array<string, array{rules: string, errors: array<string, string>}>
     */
    public static function rules(?UploadedFile $file): array
    {
        return ImageCompressor::rules(self::FIELD, $file, self::MAX_KB,
            static fn () => t('The image must be smaller than {size}.', ['size' => self::maxLabel()]));
    }

    /** Compress a validated upload into the cover folder. Returns the file name, or null if that failed. */
    public static function store(UploadedFile $file): ?string
    {
        $dir = BookData::COVER_DIR;
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            log_error('Cannot create the cover folder ' . $dir);

            return null;
        }
        $name = 'cover-' . bin2hex(random_bytes(8)) . '.' . ImageCompressor::outputType(true)[1];

        return ImageCompressor::compress($file->getTempName(), $dir . DIRECTORY_SEPARATOR . $name, self::MAX_WIDTH, self::MAX_HEIGHT, true)
            ? $name : null;
    }

    /** The upload limit for people, e.g. "10 MB". */
    public static function maxLabel(): string
    {
        return ImageCompressor::maxLabel(self::MAX_KB);
    }
}

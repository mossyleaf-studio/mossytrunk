<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Api;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;

final class UploadLimit
{
    public const int MAX_BYTES = 5 * 1024 * 1024;

    public static function isExceededBy(Request $request): bool
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return $request->server->getInt('CONTENT_LENGTH') > self::MAX_BYTES;
        }

        return \UPLOAD_ERR_INI_SIZE === $file->getError() || ($file->isValid() && $file->getSize() > self::MAX_BYTES);
    }
}

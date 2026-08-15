<?php

declare(strict_types=1);

namespace App;

use RuntimeException;

final class MediaUploadService
{
    public function __construct(
        private readonly array $config,
        private readonly ModerationService $moderation,
    ) {
    }

    public function store(?array $file, ?int $imageMaxBytes = null): array
    {
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new RuntimeException('Alege o fotografie sau un videoclip.');
        }
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
            throw new RuntimeException('Fișierul nu a putut fi încărcat.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($file['tmp_name']);
        $isImage = in_array($mime, $this->config['allowed_image_mime'], true);
        $isVideo = in_array($mime, $this->config['allowed_video_mime'], true);
        if (!$isImage && !$isVideo) {
            throw new RuntimeException('Acceptăm JPG, PNG, WebP, MP4, WebM sau MOV.');
        }

        $size = (int) ($file['size'] ?? 0);
        $max = $isImage ? ($imageMaxBytes ?? (int) $this->config['max_image_bytes']) : (int) $this->config['max_video_bytes'];
        if ($size < 1 || $size > $max) {
            throw new RuntimeException($isImage ? 'Imaginea depășește limita permisă.' : 'Videoclipul poate avea maximum 120 MB.');
        }

        $width = null;
        $height = null;
        if ($isImage) {
            $dimensions = @getimagesize($file['tmp_name']);
            if (!$dimensions || $dimensions[0] < 1 || $dimensions[1] < 1 || $dimensions[0] > 12000 || $dimensions[1] > 12000) {
                throw new RuntimeException('Imaginea este invalidă sau are dimensiuni nepermise.');
            }
            [$width, $height] = $dimensions;
        }

        $extensions = [
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif',
            'video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/quicktime' => 'mov',
        ];
        $path = rtrim($this->config['directory'], '/\\') . DIRECTORY_SEPARATOR . bin2hex(random_bytes(24)) . '.' . $extensions[$mime];
        if (!move_uploaded_file($file['tmp_name'], $path)) {
            throw new RuntimeException('Fișierul nu a putut fi salvat.');
        }

        try {
            $decision = $isImage ? $this->moderation->image($path, $mime) : $this->moderation->video($path, $mime);
        } catch (\Throwable $exception) {
            @unlink($path);
            throw $exception;
        }

        return [
            'type' => $isImage ? 'image' : 'video',
            'path' => $path,
            'mime' => $mime,
            'size' => $size,
            'width' => $width,
            'height' => $height,
            'duration' => null,
            'decision' => $decision,
        ];
    }
}

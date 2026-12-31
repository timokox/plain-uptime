<?php

declare(strict_types=1);

namespace App\Status;

use RuntimeException;

/**
 * Logos of status pages. They lie outside of the web root, under a random name, and are only delivered as the kind
 * of picture they were checked to be. SVG is not allowed, because it can contain scripts.
 */
final readonly class LogoStore
{
    public const array TYPES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'];

    private const array EXTENSIONS = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];
    private const int MAX_BYTES = 512 * 1024;
    private const int MAX_PIXELS = 2000;

    public function __construct(private string $directory)
    {
    }

    /** @param mixed $upload entry of $_FILES */
    public static function isSent(mixed $upload): bool
    {
        return is_array($upload) && ($upload['error'] ?? null) !== UPLOAD_ERR_NO_FILE;
    }

    /**
     * @param mixed $upload entry of $_FILES
     * @return string|null translation key, null when the file can be stored
     */
    public static function error(mixed $upload): ?string
    {
        $error = is_array($upload) ? $upload['error'] ?? null : null;
        $file = is_array($upload) ? $upload['tmp_name'] ?? null : null;

        return match (true) {
            in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) => 'status_pages.error.logo_size',
            $error !== UPLOAD_ERR_OK, !is_string($file), !is_file($file) => 'status_pages.error.logo_upload',
            filesize($file) > self::MAX_BYTES => 'status_pages.error.logo_size',
            default => self::pictureError($file),
        };
    }

    /**
     * @param string $file has passed error()
     * @return string name to find the logo again
     */
    public function add(string $file): string
    {
        $type = @getimagesize($file)[2] ?? null;
        $name = bin2hex(random_bytes(16)) . '.' . (self::EXTENSIONS[$type] ?? throw new RuntimeException('Not a picture'));
        if (!is_dir($this->directory)) {
            @mkdir($this->directory, 0775, true);
        }
        if (!@copy($file, "{$this->directory}/{$name}")) {
            throw new RuntimeException("Cannot store a logo in {$this->directory}");
        }

        return $name;
    }

    /** @return array{file: string, type: string, width: int, height: int}|null null when there is no such logo */
    public function find(?string $name): ?array
    {
        if ($name === null || preg_match('/\A[0-9a-f]{32}\.(png|jpg|webp)\z/', $name, $matches) !== 1) {
            return null;
        }
        $file = "{$this->directory}/{$name}";
        $size = is_file($file) ? @getimagesize($file) : false;

        return $size === false
            ? null
            : ['file' => $file, 'type' => self::TYPES[$matches[1]], 'width' => $size[0], 'height' => $size[1]];
    }

    public function delete(?string $name): void
    {
        $logo = $this->find($name);
        if ($logo !== null) {
            @unlink($logo['file']);
        }
    }

    private static function pictureError(string $file): ?string
    {
        $size = @getimagesize($file);
        if ($size === false || !isset(self::EXTENSIONS[$size[2]])) {
            return 'status_pages.error.logo_type';
        }
        if (min($size[0], $size[1]) < 1 || max($size[0], $size[1]) > self::MAX_PIXELS) {
            return 'status_pages.error.logo_pixels';
        }

        // getimagesize() only reads the beginning. GD finds damaged files, but not every host has it.
        $isReadable = !function_exists('imagecreatefromstring')
            || (self::EXTENSIONS[$size[2]] === 'webp' && !function_exists('imagecreatefromwebp'))
            || @imagecreatefromstring((string) file_get_contents($file)) !== false;

        return $isReadable ? null : 'status_pages.error.logo_type';
    }
}

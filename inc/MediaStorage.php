<?php

namespace Wolf\Gallery;

use Wolf\Gallery\Files\FilesClient;

/**
 * Media of the gallery, stored in the public bucket of the files service
 * under albums/{album_id}/. Media stored before (wp-content/uploads/wolf-gallery)
 * keep their URLs; they can still be deleted.
 */
class MediaStorage
{
    public const PHOTO_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'];
    public const VIDEO_EXTENSIONS = ['mp4', 'm4v', 'mov', 'webm', 'ogv'];
    public const PHOTO_MAX_BYTES = 25 * 1024 * 1024;

    private ?FilesClient $files;

    public function __construct(?FilesClient $files = null)
    {
        $this->files = $files;
    }

    public function files(): FilesClient
    {
        return $this->files ??= FilesClient::fromConfig();
    }

    /**
     * Type of a media from its file name.
     *
     * @return array{item_type: string, content_type: string, max_bytes: int}|null
     */
    public function mediaType(string $name): ?array
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $isPhoto = in_array($extension, self::PHOTO_EXTENSIONS, true);
        if (!$isPhoto && !in_array($extension, self::VIDEO_EXTENSIONS, true)) {
            return null;
        }
        $type = wp_check_filetype('media.' . $extension, get_allowed_mime_types())['type'] ?? '';
        if (!is_string($type) || strpos($type, $isPhoto ? 'image/' : 'video/') !== 0) {
            return null;
        }

        return [
            'item_type' => $isPhoto ? 'photo' : 'video',
            'content_type' => $type,
            'max_bytes' => $isPhoto ? min(self::PHOTO_MAX_BYTES, $this->files()->maxBytes()) : $this->files()->maxBytes(),
        ];
    }

    /**
     * Presigned URL for the browser to upload a media of the album directly.
     *
     * @return array{upload_url: string, url: string, key: string}|\WP_Error
     */
    public function presignUpload(string $name, int $albumId, string $contentType)
    {
        if (!$this->files()->isConfigured()) {
            return FilesClient::notConfigured();
        }
        $key = $this->newKey($name, $albumId);

        return [
            'upload_url' => $this->files()->presignUpload($key, $contentType),
            'url' => $this->files()->url($key),
            'key' => $key,
        ];
    }

    /**
     * Sends a file of the server (ZIP import) to the album.
     *
     * @return array{url: string, key: string}|\WP_Error
     */
    public function store(string $sourcePath, string $name, int $albumId, string $contentType)
    {
        $key = $this->newKey($name, $albumId);
        $result = $this->files()->put($key, $sourcePath, $contentType);
        if (is_wp_error($result)) {
            return $result;
        }

        return ['url' => $this->files()->url($key), 'key' => $key];
    }

    /** @return true|\WP_Error */
    public function delete(string $key)
    {
        $result = $this->files()->delete($key);

        return is_wp_error($result) ? $result : true;
    }

    /**
     * Deletes a media of the album from its URL (upload whose item could not
     * be saved): an object of the files service, or a former local file.
     *
     * @return true|\WP_Error
     */
    public function deleteUploaded(string $url, int $albumId)
    {
        $key = $this->files()->keyFromUrl($url, $this->prefix($albumId));
        if ($key !== null) {
            return $this->delete($key);
        }

        return $this->deleteLocal($url, $albumId);
    }

    private function deleteLocal(string $url, int $albumId)
    {
        $uploads = wp_upload_dir();
        if (!empty($uploads['error'])) {
            return new \WP_Error('wolf_gallery_upload_directory', 'Impossible d\'acceder au dossier de stockage.');
        }

        $urlPrefix = trailingslashit($uploads['baseurl']) . 'wolf-gallery/' . $albumId . '/';
        if (strpos($url, $urlPrefix) !== 0) {
            return new \WP_Error('wolf_gallery_invalid_media_url', 'Le media ne fait pas partie de cet album.');
        }

        $filename = rawurldecode(substr($url, strlen($urlPrefix)));
        if ($filename === '' || basename($filename) !== $filename) {
            return new \WP_Error('wolf_gallery_invalid_media_url', 'URL de media invalide.');
        }
        $path = trailingslashit($uploads['basedir']) . 'wolf-gallery/' . $albumId . '/' . $filename;
        if (!is_file($path) || !unlink($path)) {
            return new \WP_Error('wolf_gallery_media_delete_failed', 'Impossible de supprimer ce media.');
        }

        return true;
    }

    private function prefix(int $albumId): string
    {
        return 'albums/' . $albumId . '/';
    }

    private function newKey(string $name, int $albumId): string
    {
        $filename = sanitize_file_name(basename(str_replace('\\', '/', $name)));
        if ($filename === '' || $filename === '.' || $filename === '..') {
            $filename = 'media';
        }

        return $this->prefix($albumId) . bin2hex(random_bytes(6)) . '-' . $filename;
    }
}

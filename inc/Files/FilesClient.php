<?php

namespace Wolf\Gallery\Files;

/**
 * Client of the files service (object storage of the Wolfzy applications)
 * for the gallery bucket.
 *
 * Configuration, from wp-config.php constants or environment variables:
 *
 *   WOLF_GALLERY_FILES_SERVER           public URL of the service (browser uploads, media URLs)
 *   WOLF_GALLERY_FILES_INTERNAL_SERVER  URL used by WordPress itself (optional, e.g. http://files in Docker)
 *   WOLF_GALLERY_FILES_BUCKET           public bucket of the gallery (default "gallery")
 *   WOLF_GALLERY_FILES_KEY_ID           access key reaching the bucket
 *   WOLF_GALLERY_FILES_SECRET
 *   WOLF_GALLERY_FILES_MAX_BYTES        storage.max_object_size of the service (default 100 MiB)
 */
class FilesClient
{
    private const DEFAULT_MAX_BYTES = 100 * 1024 * 1024;

    public function __construct(
        private string $server,
        private string $bucket,
        private string $keyId,
        private string $secret,
        private string $internalServer = '',
        private int $maxBytes = self::DEFAULT_MAX_BYTES,
    ) {
        $this->server = rtrim($server, '/');
        $this->internalServer = rtrim($internalServer, '/');
    }

    public static function fromConfig(): self
    {
        return new self(
            self::config('SERVER'),
            self::config('BUCKET') ?: 'gallery',
            self::config('KEY_ID'),
            self::config('SECRET'),
            self::config('INTERNAL_SERVER'),
            (int) self::config('MAX_BYTES') ?: self::DEFAULT_MAX_BYTES
        );
    }

    private static function config(string $name): string
    {
        $name = 'WOLF_GALLERY_FILES_' . $name;
        if (defined($name)) {
            return (string) constant($name);
        }
        $value = getenv($name);

        return is_string($value) ? $value : '';
    }

    public function isConfigured(): bool
    {
        return $this->server !== '' && $this->bucket !== '' && $this->keyId !== '' && $this->secret !== '';
    }

    public function maxBytes(): int
    {
        return $this->maxBytes;
    }

    /** Public URL of an object (the gallery bucket is public). */
    public function url(string $key): string
    {
        return $this->server . Signer::canonicalPath($this->path($key));
    }

    /** The object key of a URL of the bucket under $prefix, or null. */
    public function keyFromUrl(string $url, string $prefix = ''): ?string
    {
        $base = $this->server . '/' . rawurlencode($this->bucket) . '/';
        if ($this->server === '' || strpos($url, $base) !== 0) {
            return null;
        }
        $segments = array_map('rawurldecode', explode('/', strtok(substr($url, strlen($base)), '?#')));
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return null;
            }
        }
        $key = implode('/', $segments);

        return strpos($key, $prefix) === 0 ? $key : null;
    }

    /** Presigned upload URL, only accepting $contentType. */
    public function presignUpload(string $key, string $contentType, int $expiresIn = 900): string
    {
        $query = ['content-type' => $contentType];
        $expires = time() + $expiresIn;
        $signature = Signer::sign($this->secret, 'PUT', $this->path($key), $query, $this->keyId, $expires);

        return $this->url($key) . '?' . http_build_query($query + [
            Signer::KEY => $this->keyId,
            Signer::EXPIRES => $expires,
            Signer::SIGNATURE => $signature,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** @return array<string, mixed>|\WP_Error the upload response of the service */
    public function put(string $key, string $sourcePath, string $contentType)
    {
        $body = file_get_contents($sourcePath);
        if ($body === false) {
            return new \WP_Error('wolf_gallery_files_read', 'Impossible de lire le media a envoyer.');
        }

        return $this->request('PUT', $key, $body, ['Content-Type' => $contentType]);
    }

    /** @return array<string, mixed>|\WP_Error */
    public function delete(string $key)
    {
        return $this->request('DELETE', $key);
    }

    /** @return array<string, mixed>|\WP_Error */
    private function request(string $method, string $key, ?string $body = null, array $headers = [])
    {
        if (!$this->isConfigured()) {
            return self::notConfigured();
        }

        $path = $this->path($key);
        $expires = time() + 300;
        $headers += [
            Signer::KEY => $this->keyId,
            Signer::EXPIRES => (string) $expires,
            Signer::SIGNATURE => Signer::sign($this->secret, $method, $path, [], $this->keyId, $expires),
        ];
        $response = wp_remote_request(($this->internalServer ?: $this->server) . Signer::canonicalPath($path), [
            'method' => $method,
            'headers' => $headers,
            'body' => $body,
            'timeout' => 120,
        ]);
        if (is_wp_error($response)) {
            return new \WP_Error('wolf_gallery_files_unreachable', 'Le service de stockage des medias est injoignable.');
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode((string) wp_remote_retrieve_body($response), true);
        if ($status < 200 || $status >= 300 || !is_array($data) || empty($data['success'])) {
            $code = is_array($data) ? ($data['error']['code'] ?? '') : '';

            return new \WP_Error('wolf_gallery_files_error', 'Le service de stockage des medias a refuse la requete' . ($code ? ' (' . $code . ')' : '') . '.', ['status' => 502]);
        }

        return $data;
    }

    public static function notConfigured(): \WP_Error
    {
        return new \WP_Error('wolf_gallery_files_not_configured', 'Le stockage des medias (service files) n\'est pas configure.', ['status' => 503]);
    }

    private function path(string $key): string
    {
        return '/' . $this->bucket . '/' . ltrim($key, '/');
    }
}

<?php

/**
 * Files service of the tests: keeps the objects in memory.
 */
class GalleryTestFilesClient extends \Wolf\Gallery\Files\FilesClient
{
    /** @var array<string, array{body: string, content_type: string}> */
    public array $objects = [];
    public bool $failPut = false;
    /** @var string[] keys whose deletion the service refuses */
    public array $failDelete = [];

    public function __construct(bool $configured = true)
    {
        parent::__construct($configured ? 'https://files.test' : '', 'gallery', 'FKTEST', 'test-secret', '', 50 * 1024 * 1024);
    }

    public function put(string $key, string $sourcePath, string $contentType)
    {
        if ($this->failPut) {
            return new \WP_Error('wolf_gallery_files_error', 'Refused');
        }
        $this->objects[$key] = ['body' => (string) file_get_contents($sourcePath), 'content_type' => $contentType];

        return ['success' => true, 'key' => $key];
    }

    public function delete(string $key)
    {
        if (in_array($key, $this->failDelete, true)) {
            return new \WP_Error('wolf_gallery_files_error', 'Refused');
        }
        unset($this->objects[$key]);

        return ['success' => true, 'deleted' => true];
    }
}

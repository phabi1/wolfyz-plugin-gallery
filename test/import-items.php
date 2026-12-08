<?php

namespace {
    if (PHP_SAPI !== 'cli') {
        http_response_code(403);
        exit;
    }
    require getenv('WOLF_GALLERY_WP_LOAD') ?: '/var/www/html/wp-load.php';
    require __DIR__ . '/FakeFilesClient.php';

    class ImportTestAlbumRepository extends \Wolf\Gallery\Entity\Repository\AlbumRepository
    {
        public function findById($id): \stdClass|null
        {
            return $id === 7 ? (object) ['id' => 7] : null;
        }
    }

    class ImportTestItemRepository extends \Wolf\Gallery\Entity\Repository\ItemRepository
    {
        public array $created = [];
        public bool $fail = false;

        public function find($filters = [], $options = []): array
        {
            checkImport($filters === ['album_id' => ['eq' => 7]], 'Last item lookup is album-scoped');
            checkImport($options === ['limit' => 1, 'sort' => 'sort_order', 'order' => 'desc'], 'Last item lookup is ordered and limited');
            return [(object) ['sort_order' => 4]];
        }

        public function insert($data): \stdClass
        {
            if ($this->fail) {
                throw new \RuntimeException('Simulated persistence failure');
            }
            $this->created[] = $data;
            return (object) ($data + ['id' => count($this->created)]);
        }
    }

    class ImportTestEntityManager extends \Wolf\Core\Entity\EntityManager
    {
        public ImportTestAlbumRepository $albums;
        public ImportTestItemRepository $items;

        public function __construct()
        {
            $this->albums = new ImportTestAlbumRepository();
            $this->items = new ImportTestItemRepository();
        }

        public function getRepository($entityName): \Wolf\Core\Entity\EntityRepositoryInterface
        {
            return $entityName === 'wolf-gallery.album' ? $this->albums : $this->items;
        }
    }

    $checks = 0;
    $archives = [];
    $uploadedFiles = [];
    $sourceFiles = [];
    function checkImport($condition, $message)
    {
        global $checks;
        $checks++;
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    function archiveFixture(array $files): string
    {
        global $archives;
        $path = tempnam(sys_get_temp_dir(), 'gallery-import-test-');
        $archives[] = $path;
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach ($files as $name => $contents) {
            $zip->addFromString($name, $contents);
        }
        $zip->close();
        return $path;
    }

    function oversizedArchiveFixture(): string
    {
        global $archives, $sourceFiles;
        $source = tempnam(sys_get_temp_dir(), 'gallery-import-large-');
        $sourceFiles[] = $source;
        $stream = fopen($source, 'wb');
        $chunk = str_repeat('x', 1024 * 1024);
        $remaining = 25 * 1024 * 1024 + 1;
        while ($remaining > 0) {
            $written = fwrite($stream, substr($chunk, 0, min(strlen($chunk), $remaining)));
            if ($written === false || $written === 0) {
                throw new \RuntimeException('Unable to create oversized archive fixture');
            }
            $remaining -= $written;
        }
        fclose($stream);

        $path = tempnam(sys_get_temp_dir(), 'gallery-import-test-');
        $archives[] = $path;
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFile($source, 'large.jpg');
        $zip->setCompressionName('large.jpg', \ZipArchive::CM_STORE);
        $zip->close();
        return $path;
    }

    try {
        $entityManager = new ImportTestEntityManager();
        $itemRepository = $entityManager->items;
        $files = new GalleryTestFilesClient();
        $import = new \Wolf\Gallery\UseCase\ImportItemsUseCase($entityManager, new \Wolf\Gallery\MediaStorage($files));
        $unconfigured = new \Wolf\Gallery\UseCase\ImportItemsUseCase($entityManager, new \Wolf\Gallery\MediaStorage(new GalleryTestFilesClient(false)));
        $result = $unconfigured->execute(['album_id' => 7, 'file_path' => archiveFixture(['a.png' => 'x'])]);
        checkImport(is_wp_error($result) && $result->get_error_code() === 'wolf_gallery_files_not_configured', 'Files service required');

        $result = $import->execute(['album_id' => 999]);
        checkImport(is_wp_error($result) && $result->get_error_code() === 'wolf_gallery_album_not_found', 'Missing album');
        $result = $import->execute(['album_id' => 7]);
        checkImport(is_wp_error($result) && $result->get_error_code() === 'wolf_gallery_invalid_zip', 'Missing file path');
        foreach ([[], '/wolf-gallery-missing/archive.zip', sys_get_temp_dir()] as $path) {
            $result = $import->execute(['album_id' => 7, 'file_path' => $path]);
            checkImport(is_wp_error($result) && $result->get_error_code() === 'wolf_gallery_invalid_zip', 'Invalid file path rejected');
        }
        $controller = new \Wolf\Gallery\Controller\ItemController();
        checkImport(!$controller->importPermissionsCheck(null), 'Anonymous upload denied');

        foreach (['../photo.jpg', '/photo.jpg', 'C:\\photo.jpg', 'folder/../../photo.jpg'] as $name) {
            $result = $import->execute(['album_id' => 7, 'file_path' => archiveFixture([$name => 'invalid'])]);
            checkImport(is_wp_error($result) && $result->get_error_code() === 'wolf_gallery_unsafe_zip', 'Unsafe archive path rejected');
        }
        $result = $import->execute(['album_id' => 7, 'file_path' => archiveFixture(['fake.jpg' => 'This is not an image'])]);
        checkImport($result['imported'] === 0 && count($result['errors']) === 1, 'Disguised media rejected');

        $corrupt = archiveFixture(['readme.txt' => 'text']);
        file_put_contents($corrupt, 'not a ZIP archive');
        $result = $import->execute(['album_id' => 7, 'file_path' => $corrupt]);
        checkImport(is_wp_error($result) && $result->get_error_code() === 'wolf_gallery_invalid_zip', 'Corrupt archive rejected');

        $oversized = oversizedArchiveFixture();
        $result = $import->execute(['album_id' => 7, 'file_path' => $oversized]);
        checkImport(is_wp_error($result) && $result->get_error_code() === 'wolf_gallery_zip_limits', 'Decompressed file limit');

        $tooMany = [];
        for ($index = 0; $index < 101; $index++) {
            $tooMany['photo-' . $index . '.jpg'] = 'invalid';
        }
        $result = $import->execute(['album_id' => 7, 'file_path' => archiveFixture($tooMany)]);
        checkImport(is_wp_error($result) && $result->get_error_code() === 'wolf_gallery_zip_limits', 'Media count limit');

        $image = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $fixture = archiveFixture([
            'photos/test.png' => $image,
            'photos/invalid.jpg' => 'not an image',
            'script.php' => '<?php echo 1;',
            '__MACOSX/._test.png' => 'metadata',
        ]);
        $result = $import->execute(['album_id' => 7, 'file_path' => $fixture]);
        checkImport($result['imported'] === 1, 'Valid image imported');
        checkImport($result['skipped'] === 2 && count($result['errors']) === 1, 'Partial report');
        checkImport($itemRepository->created[0]['album_id'] === 7 && $itemRepository->created[0]['item_type'] === 'photo', 'Album and type');
        checkImport($itemRepository->created[0]['sort_order'] === 5, 'Imported media appended');
        $mediaUrl = $itemRepository->created[0]['media_url'];
        $key = substr($mediaUrl, strlen('https://files.test/gallery/'));
        checkImport(strpos($key, 'albums/7/') === 0 && isset($files->objects[$key]), 'Media stored in the files service');
        checkImport($files->objects[$key]['body'] === $image && $files->objects[$key]['content_type'] === 'image/png', 'Stored content and type');
        checkImport($itemRepository->created[0]['thumbnail_url'] === $mediaUrl, 'Photo thumbnail uses original media');
        checkImport((new \Wolf\Gallery\MediaStorage($files))->deleteUploaded($mediaUrl, 7) === true && !isset($files->objects[$key]), 'Uploaded media can be cleaned up');

        $objectsBeforeFailure = $files->objects;
        $itemRepository->fail = true;
        $result = $import->execute(['album_id' => 7, 'file_path' => archiveFixture(['failed.png' => $image])]);
        checkImport($result['imported'] === 0 && count($result['errors']) === 1, 'Persistence error reported');
        checkImport($files->objects === $objectsBeforeFailure, 'Failed item object cleaned up');
        $itemRepository->fail = false;
        $files->failPut = true;
        $result = $import->execute(['album_id' => 7, 'file_path' => archiveFixture(['refused.png' => $image])]);
        checkImport($result['imported'] === 0 && count($result['errors']) === 1, 'Files service error reported');
        echo "OK: $checks ZIP import checks with files service storage.\n";
    } finally {
        foreach ($uploadedFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        foreach ($archives as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        foreach ($sourceFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
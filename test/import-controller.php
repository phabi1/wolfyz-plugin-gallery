<?php

namespace Wolf\Gallery\Controller {
    function is_uploaded_file($path)
    {
        return \is_file($path);
    }
}

namespace {
    if (PHP_SAPI !== 'cli') {
        http_response_code(403);
        exit;
    }

    require getenv('WOLF_GALLERY_WP_LOAD') ?: '/var/www/html/wp-load.php';
    require __DIR__ . '/FakeFilesClient.php';

    class ImportControllerTestUseCaseBus
    {
        public array $calls = [];

        public function execute($useCase, array $params = [])
        {
            $this->calls[] = [$useCase, $params];
            return ['imported' => 0, 'skipped' => 0, 'errors' => []];
        }
    }

    class ImportControllerTestAlbumRepository
    {
        public function findById($id)
        {
            return $id === 7 ? (object) ['id' => 7] : null;
        }
    }

    class ImportControllerTestController extends \Wolf\Gallery\Controller\ItemController
    {
        public ImportControllerTestUseCaseBus $import;
        public \Wolf\Gallery\MediaStorage $storage;

        protected function getService($key)
        {
            if ($key === 'wolf.use-case.bus') {
                return $this->import;
            }
            if ($key === 'wolf-gallery.media.storage') {
                return $this->storage;
            }
            if ($key === 'wolf.entity.manager') {
                return new class {
                    public function getRepository($name)
                    {
                        return $name === 'wolf-gallery.album' ? new ImportControllerTestAlbumRepository() : null;
                    }
                };
            }
            throw new \RuntimeException('Unexpected service requested');
        }
    }

    $checks = 0;
    function checkImportController($condition, $message)
    {
        global $checks;
        $checks++;
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    $path = tempnam(sys_get_temp_dir(), 'gallery-controller-test-');
    $stream = fopen($path, 'wb');
    $uploadLimit = 1024;
    $limitFilter = static function () use (&$uploadLimit) {
        return $uploadLimit;
    };
    add_filter('upload_size_limit', $limitFilter);

    try {
        $controller = new ImportControllerTestController();
        $controller->import = new ImportControllerTestUseCaseBus();
        $request = new \WP_REST_Request('POST');
        $request->set_param('album_id', '7');
        $archive = ['name' => 'medias.zip', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK];
        $request->set_file_params(['archive' => $archive]);

        foreach ([1024, 100 * 1024 * 1024] as $uploadLimit) {
            $limit = $uploadLimit;
            foreach ([$limit - 1, $limit, $limit + 1] as $size) {
                ftruncate($stream, $size);
                clearstatcache(true, $path);
                $callsBefore = count($controller->import->calls);
                $result = $controller->importAction($request);
                if ($size > $limit) {
                    checkImportController(is_wp_error($result) && $result->get_error_code() === 'wolf_gallery_zip_too_large', 'Oversized ZIP rejected');
                    checkImportController($result->get_error_data()['status'] === 413, 'Oversized ZIP returns HTTP 413');
                    checkImportController(count($controller->import->calls) === $callsBefore, 'Oversized ZIP does not reach use case');
                } else {
                    checkImportController($result === ['imported' => 0, 'skipped' => 0, 'errors' => []], 'Use case result preserved');
                    checkImportController(count($controller->import->calls) === $callsBefore + 1, 'Allowed ZIP reaches use case');
                    checkImportController(end($controller->import->calls) === ['wolf-gallery.import-items', ['album_id' => 7, 'file_path' => $path]], 'Only album ID and file path reach use case');
                }
            }
        }

        foreach ([
            [[], 'wolf_gallery_upload_failed'],
            [['archive' => array_replace($archive, ['error' => UPLOAD_ERR_INI_SIZE])], 'wolf_gallery_upload_failed'],
            [['archive' => array_replace($archive, ['tmp_name' => ''])], 'wolf_gallery_invalid_zip'],
            [['archive' => array_replace($archive, ['name' => 'medias.txt'])], 'wolf_gallery_invalid_zip'],
        ] as [$files, $errorCode]) {
            $request->set_file_params($files);
            $callsBefore = count($controller->import->calls);
            $result = $controller->importAction($request);
            checkImportController(is_wp_error($result) && $result->get_error_code() === $errorCode, 'Invalid upload rejected by controller');
            checkImportController($result->get_error_data()['status'] === 400, 'Invalid upload returns HTTP 400');
            checkImportController(count($controller->import->calls) === $callsBefore, 'Invalid upload does not reach use case');
        }

        $files = new GalleryTestFilesClient();
        $controller->storage = new \Wolf\Gallery\MediaStorage($files);
        $uploadRequest = new \WP_REST_Request('POST');
        $uploadRequest->set_param('album_id', '7');
        $uploadRequest->set_param('filename', 'Photo du club.png');
        $uploadRequest->set_param('size', 2048);
        $photo = $controller->uploadUrlAction($uploadRequest);
        checkImportController(is_array($photo) && $photo['item_type'] === 'photo' && $photo['content_type'] === 'image/png', 'Photo upload URL type');
        checkImportController(strpos($photo['media_url'], 'https://files.test/gallery/albums/7/') === 0 && $photo['thumbnail_url'] === $photo['media_url'], 'Photo stored in the album prefix of the bucket');
        $parts = parse_url($photo['upload_url']);
        parse_str($parts['query'], $query);
        checkImportController(strpos($photo['upload_url'], $photo['media_url'] . '?') === 0 && $query['content-type'] === 'image/png', 'Presigned upload pinned to the content type');
        $signature = \Wolf\Gallery\Files\Signer::sign('test-secret', 'PUT', rawurldecode($parts['path']), ['content-type' => 'image/png'], 'FKTEST', (int) $query['X-Files-Expires']);
        checkImportController(hash_equals($signature, $query['X-Files-Signature']) && $query['X-Files-Key'] === 'FKTEST', 'Upload URL signature');
        checkImportController($query['X-Files-Expires'] > time() && $query['X-Files-Expires'] <= time() + 900, 'Upload URL expires soon');

        $uploadRequest->set_param('filename', 'clip.MOV');
        $uploadRequest->set_param('size', 40 * 1024 * 1024);
        $video = $controller->uploadUrlAction($uploadRequest);
        checkImportController(is_array($video) && $video['item_type'] === 'video' && $video['content_type'] === 'video/quicktime' && $video['thumbnail_url'] === '', 'Video upload URL');

        foreach ([
            [['filename' => 'notes.txt', 'size' => 10], 'wolf_gallery_media_type', 400, '7'],
            [['filename' => 'page.html', 'size' => 10], 'wolf_gallery_media_type', 400, '7'],
            [['filename' => 'big.jpg', 'size' => 25 * 1024 * 1024 + 1], 'wolf_gallery_media_size', 400, '7'],
            [['filename' => 'big.mp4', 'size' => 50 * 1024 * 1024 + 1], 'wolf_gallery_media_size', 400, '7'],
            [['filename' => 'photo.jpg', 'size' => 0], 'wolf_gallery_invalid_upload', 400, '7'],
            [['filename' => 'photo.jpg', 'size' => 10], 'wolf_gallery_album_not_found', 404, '8'],
        ] as [$params, $errorCode, $status, $albumId]) {
            $invalid = new \WP_REST_Request('POST');
            $invalid->set_param('album_id', $albumId);
            foreach ($params as $name => $value) {
                $invalid->set_param($name, $value);
            }
            $result = $controller->uploadUrlAction($invalid);
            checkImportController(is_wp_error($result) && $result->get_error_code() === $errorCode && $result->get_error_data()['status'] === $status, 'Upload URL refused: ' . $params['filename']);
        }

        $controller->storage = new \Wolf\Gallery\MediaStorage(new GalleryTestFilesClient(false));
        $uploadRequest->set_param('filename', 'photo.jpg');
        $uploadRequest->set_param('size', 10);
        $result = $controller->uploadUrlAction($uploadRequest);
        checkImportController(is_wp_error($result) && $result->get_error_data()['status'] === 503, 'Files service not configured');

        $controller->storage = new \Wolf\Gallery\MediaStorage($files);
        $key = 'albums/7/' . basename(parse_url($photo['media_url'], PHP_URL_PATH));
        $files->objects[$key] = ['body' => 'x', 'content_type' => 'image/png'];
        $request->set_param('media_url', $photo['media_url']);
        checkImportController($controller->deleteUploadedPhotoAction($request) === true && !isset($files->objects[$key]), 'Failed item photo can be cleaned up');
        $request->set_param('album_id', '8');
        $files->objects[$key] = ['body' => 'x', 'content_type' => 'image/png'];
        checkImportController(is_wp_error($controller->deleteUploadedPhotoAction($request)) && isset($files->objects[$key]), 'Media of another album is not deleted');

        echo "OK: $checks import controller checks.\n";
    } finally {
        remove_filter('upload_size_limit', $limitFilter);
        fclose($stream);
        unlink($path);
    }
}

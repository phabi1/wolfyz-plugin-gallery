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

        protected function getService($key)
        {
            if ($key === 'wolf.use-case.bus') {
                return $this->import;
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
    $photoPath = tempnam(sys_get_temp_dir(), 'gallery-controller-photo-');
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

        file_put_contents($photoPath, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
        $request->set_param('album_id', '7');
        $request->set_file_params(['file' => [
            'name' => 'photo.png',
            'tmp_name' => $photoPath,
            'error' => UPLOAD_ERR_OK,
        ]]);
        $photo = $controller->uploadPhotoAction($request);
        checkImportController(is_array($photo) && strpos($photo['media_url'], '/wolf-gallery/7/') !== false, 'Photo upload returns gallery storage URL');
        $uploads = wp_upload_dir();
        $storedPhoto = trailingslashit($uploads['basedir']) . 'wolf-gallery/7/' . basename(rawurldecode(parse_url($photo['media_url'], PHP_URL_PATH)));
        checkImportController(is_file($storedPhoto), 'Photo upload stores file outside media library');
        $request->set_param('media_url', $photo['media_url']);
        checkImportController($controller->deleteUploadedPhotoAction($request) === true && !is_file($storedPhoto), 'Failed item photo can be cleaned up');

        echo "OK: $checks import controller checks.\n";
    } finally {
        remove_filter('upload_size_limit', $limitFilter);
        fclose($stream);
        unlink($path);
        unlink($photoPath);
    }
}

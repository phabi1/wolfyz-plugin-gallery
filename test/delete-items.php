<?php

namespace {
    if (PHP_SAPI !== 'cli') {
        http_response_code(403);
        exit;
    }
    require getenv('WOLF_GALLERY_WP_LOAD') ?: '/var/www/html/wp-load.php';
    require __DIR__ . '/FakeFilesClient.php';

    /** In-memory rows, filtered like EntityRepository::find with "eq" filters. */
    trait DeleteTestRows
    {
        public array $rows = [];

        public function findById($id): \stdClass|null
        {
            return isset($this->rows[$id]) ? (object) $this->rows[$id] : null;
        }

        public function find($filters = [], $options = []): array
        {
            $found = array_filter($this->rows, function ($row) use ($filters) {
                foreach ($filters as $field => $condition) {
                    if (($row[$field] ?? null) !== $condition['eq']) {
                        return false;
                    }
                }
                return true;
            });
            $found = array_map(fn ($row) => (object) $row, array_values($found));

            return isset($options['limit']) ? array_slice($found, 0, $options['limit']) : $found;
        }

        public function delete($id)
        {
            unset($this->rows[$id]);
        }
    }

    class DeleteTestAlbumRepository extends \Wolf\Gallery\Entity\Repository\AlbumRepository
    {
        use DeleteTestRows;
    }

    class DeleteTestItemRepository extends \Wolf\Gallery\Entity\Repository\ItemRepository
    {
        use DeleteTestRows;
    }

    class DeleteTestEntityManager extends \Wolf\Core\Entity\EntityManager
    {
        public DeleteTestAlbumRepository $albums;
        public DeleteTestItemRepository $items;

        public function __construct()
        {
            $this->albums = new DeleteTestAlbumRepository();
            $this->items = new DeleteTestItemRepository();
        }

        public function getRepository($entityName): \Wolf\Core\Entity\EntityRepositoryInterface
        {
            return $entityName === 'wolf-gallery.album' ? $this->albums : $this->items;
        }
    }

    $checks = 0;
    function checkDelete($condition, $message)
    {
        global $checks;
        $checks++;
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    $base = 'https://files.test/gallery/';
    $files = new GalleryTestFilesClient();
    $em = new DeleteTestEntityManager();
    $useCase = new \Wolf\Gallery\UseCase\DeleteItemsUseCase($em, new \Wolf\Gallery\MediaCleaner($em, new \Wolf\Gallery\MediaStorage($files)));
    $item = fn ($id, $album, $media, $thumbnail = '') => ['id' => $id, 'album_id' => $album, 'media_url' => $media, 'thumbnail_url' => $thumbnail];

    foreach (['albums/7/a.jpg', 'albums/7/b.jpg', 'albums/7/shared.jpg', 'albums/7/cover.jpg', 'albums/7/v.mp4', 'albums/7/poster.jpg', 'albums/8/c.jpg', 'albums/8/cover.jpg'] as $key) {
        $files->objects[$key] = ['body' => 'x', 'content_type' => 'image/jpeg'];
    }
    $em->albums->rows = [
        7 => ['id' => 7, 'cover_url' => $base . 'albums/7/cover.jpg'],
        8 => ['id' => 8, 'cover_url' => $base . 'albums/8/cover.jpg'],
    ];
    $em->items->rows = [
        1 => $item(1, 7, $base . 'albums/7/a.jpg', $base . 'albums/7/a.jpg'),
        2 => $item(2, 7, $base . 'albums/7/shared.jpg'),
        3 => $item(3, 7, $base . 'albums/7/shared.jpg'),
        4 => $item(4, 7, $base . 'albums/7/cover.jpg'),
        5 => $item(5, 7, 'https://www.youtube.com/watch?v=abc'),
        6 => $item(6, 7, $base . 'albums/7/v.mp4', $base . 'albums/7/poster.jpg'),
        7 => $item(7, 8, $base . 'albums/8/c.jpg'),
        8 => $item(8, 7, $base . 'albums/8/c.jpg'),
    ];

    $result = $useCase->execute(['album_id' => 8, 'item_id' => 1]);
    checkDelete(is_wp_error($result) && $result->get_error_data()['status'] === 404, 'Item of another album refused');
    checkDelete(isset($em->items->rows[1]), 'Refused item kept');
    $result = $useCase->execute(['album_id' => 7, 'item_id' => 99]);
    checkDelete(is_wp_error($result) && $result->get_error_code() === 'wolf_gallery_item_not_found', 'Missing item');

    $result = $useCase->execute(['album_id' => 7, 'item_id' => 1]);
    checkDelete(!isset($em->items->rows[1]) && !isset($files->objects['albums/7/a.jpg']), 'Item and its media deleted');
    checkDelete($result === ['deleted' => 1, 'media_deleted' => 1, 'media_errors' => 0], 'Report counts the media once');

    $useCase->execute(['album_id' => 7, 'item_id' => 2]);
    checkDelete(isset($files->objects['albums/7/shared.jpg']), 'Media used by another item kept');
    $useCase->execute(['album_id' => 7, 'item_id' => 3]);
    checkDelete(!isset($files->objects['albums/7/shared.jpg']), 'Media deleted with its last item');

    $useCase->execute(['album_id' => 7, 'item_id' => 4]);
    checkDelete(isset($files->objects['albums/7/cover.jpg']), 'Media used as album cover kept');

    $result = $useCase->execute(['album_id' => 7, 'item_id' => 5]);
    checkDelete(!isset($em->items->rows[5]) && $result['media_deleted'] === 0 && $result['media_errors'] === 0, 'External video URL left alone');

    $result = $useCase->execute(['album_id' => 7, 'item_id' => 6]);
    checkDelete(!isset($files->objects['albums/7/v.mp4']) && !isset($files->objects['albums/7/poster.jpg']), 'Video and poster deleted');

    $result = $useCase->execute(['album_id' => 7, 'item_id' => 8]);
    checkDelete(isset($files->objects['albums/8/c.jpg']) && $result['media_errors'] === 0, 'Media of another album never deleted');

    $em->items->rows[9] = $item(9, 7, $base . 'albums/7/b.jpg');
    $em->items->rows[10] = $item(10, 7, $base . 'albums/7/refused.jpg');
    $files->objects['albums/7/refused.jpg'] = ['body' => 'x', 'content_type' => 'image/jpeg'];
    $files->failDelete = ['albums/7/refused.jpg'];
    $result = $useCase->execute(['album_id' => 7]);
    checkDelete(!isset($em->albums->rows[7]) && $em->items->find(['album_id' => ['eq' => 7]]) === [], 'Album and its items deleted');
    checkDelete(!isset($files->objects['albums/7/b.jpg']) && !isset($files->objects['albums/7/cover.jpg']), 'Album media and cover deleted');
    checkDelete($result['deleted'] === 2 && $result['media_errors'] === 1, 'Refused media deletion reported, items still deleted');
    checkDelete(isset($em->albums->rows[8], $em->items->rows[7], $files->objects['albums/8/c.jpg'], $files->objects['albums/8/cover.jpg']), 'Other album untouched');
    $result = $useCase->execute(['album_id' => 7]);
    checkDelete(is_wp_error($result) && $result->get_error_code() === 'wolf_gallery_album_not_found', 'Missing album');

    foreach ([\Wolf\Gallery\Controller\AlbumController::class, \Wolf\Gallery\Controller\ItemController::class] as $class) {
        $controller = new $class();
        wp_set_current_user(0);
        checkDelete($controller->permissionsCheck(new \WP_REST_Request('GET')) === true, 'Anonymous read allowed');
        foreach (['POST', 'PUT', 'DELETE'] as $method) {
            checkDelete($controller->permissionsCheck(new \WP_REST_Request($method)) === false, 'Anonymous ' . $method . ' denied');
        }
    }

    echo "OK: $checks item deletion checks.\n";
}

<?php

namespace Wolf\Gallery\UseCase;

use Wolf\Core\Entity\EntityManager;
use Wolf\Core\Entity\EntityRepositoryInterface;
use Wolf\Core\UseCase\UseCaseInterface;
use Wolf\Gallery\MediaStorage;

/**
 * Deletes one item of an album (item_id given), or a whole album with its
 * items, then the media they stored: objects of the album in the files
 * service or former local files. A media still used by another item or by an
 * album cover is kept; external URLs (YouTube...) are left alone.
 */
class DeleteItemsUseCase implements UseCaseInterface
{
    private EntityRepositoryInterface $albums;
    private EntityRepositoryInterface $items;
    private MediaStorage $mediaStorage;

    public function __construct(EntityManager $entityManager, MediaStorage $mediaStorage)
    {
        $this->albums = $entityManager->getRepository('wolf-gallery.album');
        $this->items = $entityManager->getRepository('wolf-gallery.item');
        $this->mediaStorage = $mediaStorage;
    }

    /**
     * @return array{deleted: int, media_deleted: int, media_errors: int}|\WP_Error
     */
    public function execute(array $params = [])
    {
        $albumId = (int) ($params['album_id'] ?? 0);
        $itemId = isset($params['item_id']) ? (int) $params['item_id'] : null;

        $urls = [];
        if ($itemId !== null) {
            $item = $this->items->findById($itemId);
            if (!$item || (int) $item->album_id !== $albumId) {
                return new \WP_Error('wolf_gallery_item_not_found', 'Item introuvable.', ['status' => 404]);
            }
            $items = [$item];
        } else {
            $album = $this->albums->findById($albumId);
            if (!$album) {
                return new \WP_Error('wolf_gallery_album_not_found', 'Album introuvable.', ['status' => 404]);
            }
            $items = $this->items->find(['album_id' => ['eq' => $albumId]]);
            $urls[] = $album->cover_url ?? '';
        }

        foreach ($items as $item) {
            $this->items->delete((int) $item->id);
            $urls[] = $item->media_url ?? '';
            $urls[] = $item->thumbnail_url ?? '';
        }
        if ($itemId === null) {
            $this->albums->delete($albumId);
        }

        $result = ['deleted' => count($items), 'media_deleted' => 0, 'media_errors' => 0];
        foreach (array_unique(array_filter($urls, 'is_string')) as $url) {
            if ($url === '' || $this->isUsed($url)) {
                continue;
            }
            $deleted = $this->mediaStorage->deleteUploaded($url, $albumId);
            if ($deleted === true) {
                $result['media_deleted']++;
            } elseif ($deleted->get_error_code() !== 'wolf_gallery_invalid_media_url') {
                // The item is gone; the media stays as an orphan in the storage.
                $result['media_errors']++;
                error_log('wolf-gallery: media not deleted (' . $url . '): ' . $deleted->get_error_message());
            }
        }

        return $result;
    }

    private function isUsed(string $url): bool
    {
        return (bool) $this->items->find(['media_url' => ['eq' => $url]], ['limit' => 1])
            || (bool) $this->items->find(['thumbnail_url' => ['eq' => $url]], ['limit' => 1])
            || (bool) $this->albums->find(['cover_url' => ['eq' => $url]], ['limit' => 1]);
    }
}

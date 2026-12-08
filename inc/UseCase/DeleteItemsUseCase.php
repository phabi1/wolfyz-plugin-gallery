<?php

namespace Wolf\Gallery\UseCase;

use Wolf\Core\Entity\EntityManager;
use Wolf\Core\Entity\EntityRepositoryInterface;
use Wolf\Core\UseCase\UseCaseInterface;
use Wolf\Gallery\MediaCleaner;

/**
 * Deletes one item of an album (item_id given), or a whole album with its
 * items, then the media they no longer use (see MediaCleaner).
 */
class DeleteItemsUseCase implements UseCaseInterface
{
    private EntityRepositoryInterface $albums;
    private EntityRepositoryInterface $items;
    private MediaCleaner $mediaCleaner;

    public function __construct(EntityManager $entityManager, MediaCleaner $mediaCleaner)
    {
        $this->albums = $entityManager->getRepository('wolf-gallery.album');
        $this->items = $entityManager->getRepository('wolf-gallery.item');
        $this->mediaCleaner = $mediaCleaner;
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

        return ['deleted' => count($items)] + $this->mediaCleaner->deleteUnused($urls, $albumId);
    }
}

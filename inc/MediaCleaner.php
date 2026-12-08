<?php

namespace Wolf\Gallery;

use Wolf\Core\Entity\EntityManager;

/**
 * Deletes the media of an album that no item and no album cover use anymore
 * (item or album deleted, photo replaced). External URLs (YouTube...) and
 * media of other albums are left alone.
 */
class MediaCleaner
{
    private EntityManager $entityManager;
    private MediaStorage $mediaStorage;

    public function __construct(EntityManager $entityManager, MediaStorage $mediaStorage)
    {
        $this->entityManager = $entityManager;
        $this->mediaStorage = $mediaStorage;
    }

    /**
     * @param array<mixed> $urls media URLs that may have become unused
     * @return array{media_deleted: int, media_errors: int}
     */
    public function deleteUnused(array $urls, int $albumId): array
    {
        $result = ['media_deleted' => 0, 'media_errors' => 0];
        foreach (array_unique(array_filter($urls, 'is_string')) as $url) {
            if ($url === '' || $this->isUsed($url)) {
                continue;
            }
            $deleted = $this->mediaStorage->deleteUploaded($url, $albumId);
            if ($deleted === true) {
                $result['media_deleted']++;
            } elseif ($deleted->get_error_code() !== 'wolf_gallery_invalid_media_url') {
                // The media stays as an orphan in the storage.
                $result['media_errors']++;
                error_log('wolf-gallery: media not deleted (' . $url . '): ' . $deleted->get_error_message());
            }
        }

        return $result;
    }

    private function isUsed(string $url): bool
    {
        $items = $this->entityManager->getRepository('wolf-gallery.item');
        $albums = $this->entityManager->getRepository('wolf-gallery.album');

        return (bool) $items->find(['media_url' => ['eq' => $url]], ['limit' => 1])
            || (bool) $items->find(['thumbnail_url' => ['eq' => $url]], ['limit' => 1])
            || (bool) $albums->find(['cover_url' => ['eq' => $url]], ['limit' => 1]);
    }
}

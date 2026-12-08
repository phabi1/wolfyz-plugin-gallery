<?php

namespace Wolf\Gallery\UseCase;

use Wolf\Core\Entity\EntityManager;
use Wolf\Core\Entity\EntityRepositoryInterface;
use Wolf\Core\UseCase\UseCaseInterface;
use Wolf\Gallery\MediaStorage;

class ImportItemsUseCase implements UseCaseInterface
{
    private const MAX_ENTRIES = 500;
    private const MAX_MEDIA = 100;
    private const MAX_FILE_BYTES = 25 * 1024 * 1024;
    private const MAX_TOTAL_BYTES = 200 * 1024 * 1024;
    private const MEDIA_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'mp4', 'm4v', 'mov', 'webm', 'ogv'];

    private EntityRepositoryInterface $albums;
    private EntityRepositoryInterface $items;
    private MediaStorage $mediaStorage;

    public function __construct(EntityManager $entityManager, MediaStorage $mediaStorage)
    {
        $this->albums = $entityManager->getRepository('wolf-gallery.album');
        $this->items = $entityManager->getRepository('wolf-gallery.item');
        $this->mediaStorage = $mediaStorage;
    }

    public function execute(array $params = [])
    {
        $albumId = (int) ($params['album_id'] ?? 0);
        if (!$this->albums->findById($albumId)) {
            return new \WP_Error('wolf_gallery_album_not_found', 'Album introuvable.', ['status' => 404]);
        }
        if (!$this->mediaStorage->files()->isConfigured()) {
            return \Wolf\Gallery\Files\FilesClient::notConfigured();
        }
        if (!class_exists(\ZipArchive::class)) {
            return new \WP_Error('wolf_gallery_zip_unavailable', 'Le support ZIP est indisponible.', ['status' => 503]);
        }

        $path = $params['file_path'] ?? '';
        if (!is_string($path) || $path === '' || !is_file($path) || !is_readable($path)) {
            return new \WP_Error('wolf_gallery_invalid_zip', 'Archive ZIP introuvable ou illisible.', ['status' => 400]);
        }
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            return new \WP_Error('wolf_gallery_invalid_zip', 'Archive ZIP illisible ou corrompue.', ['status' => 400]);
        }

        try {
            $entries = $this->validateEntries($zip);
            if (is_wp_error($entries)) {
                return $entries;
            }

            require_once ABSPATH . 'wp-admin/includes/file.php';

            $result = ['imported' => 0, 'skipped' => $entries['skipped'], 'errors' => []];
            $lastItems = $this->items->find(
                ['album_id' => ['eq' => $albumId]],
                ['limit' => 1, 'sort' => 'sort_order', 'order' => 'desc']
            );
            $sortOrder = $lastItems ? (int) $lastItems[0]->sort_order + 1 : 0;
            foreach ($entries['media'] as $entry) {
                $imported = $this->importEntry($zip, $entry, $albumId, $sortOrder);
                if (is_wp_error($imported)) {
                    $result['errors'][] = ['file' => $entry['name'], 'message' => $imported->get_error_message()];
                    continue;
                }
                $result['imported']++;
                $sortOrder++;
            }

            return $result;
        } finally {
            $zip->close();
        }
    }

    private function validateEntries(\ZipArchive $zip)
    {
        if ($zip->numFiles > self::MAX_ENTRIES) {
            return new \WP_Error('wolf_gallery_zip_limits', 'Le ZIP contient trop de fichiers (500 entrees maximum).', ['status' => 400]);
        }

        $media = [];
        $skipped = 0;
        $totalBytes = 0;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $entry = $zip->statIndex($index);
            if (!$entry) {
                return new \WP_Error('wolf_gallery_invalid_zip', 'Archive ZIP illisible.', ['status' => 400]);
            }
            $name = str_replace('\\', '/', $entry['name']);
            if (strpos($name, "\0") !== false || preg_match('~(^/|^[a-z]:|(^|/)\.\.(/|$))~i', $name)) {
                return new \WP_Error('wolf_gallery_unsafe_zip', 'Le ZIP contient un chemin non autorise.', ['status' => 400]);
            }
            if (substr($name, -1) === '/') {
                continue;
            }
            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $fileType = wp_check_filetype($name, get_allowed_mime_types());
            if (strpos($name, '__MACOSX/') === 0 || substr(basename($name), 0, 1) === '.' ||
                !in_array($extension, self::MEDIA_EXTENSIONS, true) || !$fileType['type']) {
                $skipped++;
                continue;
            }

            $totalBytes += $entry['size'];
            if ($entry['size'] > self::MAX_FILE_BYTES ||
                $totalBytes > self::MAX_TOTAL_BYTES || count($media) >= self::MAX_MEDIA ||
                !empty($entry['encryption_method'])) {
                return new \WP_Error('wolf_gallery_zip_limits', 'ZIP non autorise : maximum 100 medias, 25 Mo par media, 200 Mo decomprimes, sans chiffrement.', ['status' => 400]);
            }
            $media[] = $entry;
        }

        return ['media' => $media, 'skipped' => $skipped];
    }

    private function importEntry(\ZipArchive $zip, array $entry, int $albumId, int $sortOrder)
    {
        $name = sanitize_file_name(basename(str_replace('\\', '/', $entry['name'])));
        $temporary = wp_tempnam($name);
        if (!$temporary) {
            return new \WP_Error('wolf_gallery_temp_failed', 'Impossible de creer un fichier temporaire.');
        }
        $storedMedia = null;
        try {
            $input = $zip->getStream($entry['name']);
            $output = fopen($temporary, 'wb');
            if (!$input || !$output) {
                if (is_resource($input)) {
                    fclose($input);
                }
                if (is_resource($output)) {
                    fclose($output);
                }
                return new \WP_Error('wolf_gallery_extract_failed', 'Impossible de lire ce media.');
            }
            try {
                $bytes = stream_copy_to_stream($input, $output, self::MAX_FILE_BYTES + 1);
            } finally {
                fclose($input);
                fclose($output);
            }
            if ($bytes === false || $bytes !== $entry['size'] || $bytes > self::MAX_FILE_BYTES) {
                return new \WP_Error('wolf_gallery_media_size', 'Media incomplet ou trop volumineux.');
            }

            $fileType = wp_check_filetype_and_ext($temporary, $name, get_allowed_mime_types());
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($temporary);
            if (!$fileType['type'] || !is_string($mime) || !preg_match('~^(image|video)/~', $mime)) {
                return new \WP_Error('wolf_gallery_media_type', 'Le contenu du fichier n\'est pas une photo ou une video autorisee.');
            }
            $title = sanitize_text_field(pathinfo($name, PATHINFO_FILENAME));
            if ($title === '') {
                $title = 'Media';
            }
            $storedMedia = $this->mediaStorage->store($temporary, $name, $albumId, $fileType['type']);
            if (is_wp_error($storedMedia)) {
                return $storedMedia;
            }
            $isPhoto = strpos($mime, 'image/') === 0;
            $item = $this->items->insert([
                'album_id' => $albumId,
                'item_type' => $isPhoto ? 'photo' : 'video',
                'title' => $title,
                'description' => '',
                'media_url' => $storedMedia['url'],
                'thumbnail_url' => $isPhoto ? $storedMedia['url'] : '',
                'sort_order' => $sortOrder,
            ]);
            if (!$item) {
                throw new \RuntimeException('Item creation failed');
            }
            return true;
        } catch (\Throwable $exception) {
            if ($storedMedia) {
                $this->mediaStorage->delete($storedMedia['key']);
            }
            return new \WP_Error('wolf_gallery_import_failed', 'Impossible d\'ajouter ce media a l\'album.');
        } finally {
            if (file_exists($temporary)) {
                wp_delete_file($temporary);
            }
        }
    }
}
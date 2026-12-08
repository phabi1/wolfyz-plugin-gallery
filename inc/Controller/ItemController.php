<?php

namespace Wolf\Gallery\Controller;

use Wolf\Core\Mvc\Controller\EntityController;
use Wolf\Gallery\MediaStorage;

class ItemController extends EntityController
{
    protected $entityName = 'wolf-gallery.item';

    /** Items are public; only administrators change them. */
    public function permissionsCheck($request)
    {
        return $request->get_method() === 'GET' || current_user_can('manage_options');
    }

    /**
     * Updates the item of the album; a media it no longer uses (photo
     * replaced, URL changed) is deleted.
     */
    public function updateAction($request)
    {
        $albumId = (int) $request->get_param('album_id');
        $items = $this->getService('wolf.entity.manager')->getRepository('wolf-gallery.item');
        $before = $items->findById((int) $this->getIdentifierValue($request));
        if (!$before || (int) $before->album_id !== $albumId) {
            return new \WP_Error('wolf_gallery_item_not_found', 'Item introuvable.', ['status' => 404]);
        }

        $item = parent::updateAction($request);
        $this->getService('wolf-gallery.media.cleaner')->deleteUnused(
            [$before->media_url ?? '', $before->thumbnail_url ?? ''],
            $albumId
        );

        return $item;
    }

    /** Deletes the item of the album and its media. */
    public function deleteAction($request)
    {
        $result = $this->getService('wolf.use-case.bus')->execute('wolf-gallery.delete-items', [
            'album_id' => (int) $request->get_param('album_id'),
            'item_id' => (int) $this->getIdentifierValue($request),
        ]);

        return is_wp_error($result) ? $result : ['success' => true] + $result;
    }

    public function importPermissionsCheck($request)
    {
        return current_user_can('manage_options') && current_user_can('upload_files');
    }

    public function importAction($request)
    {
        $files = $request->get_file_params();
        try {
            $archive = $files['archive'] ?? [];
            if (($archive['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                return new \WP_Error('wolf_gallery_upload_failed', 'Le transfert du ZIP a echoue. Verifiez la limite de taille du serveur.', ['status' => 400]);
            }
            $path = $archive['tmp_name'] ?? '';
            if (!is_uploaded_file($path) || strtolower(pathinfo($archive['name'] ?? '', PATHINFO_EXTENSION)) !== 'zip') {
                return new \WP_Error('wolf_gallery_invalid_zip', 'Un fichier ZIP est requis.', ['status' => 400]);
            }
            if (filesize($path) > wp_max_upload_size()) {
                return new \WP_Error('wolf_gallery_zip_too_large', 'Le fichier ZIP depasse la taille autorisee.', ['status' => 413]);
            }

            return $this->getService('wolf.use-case.bus')->execute('wolf-gallery.import-items', [
                'album_id' => (int) $request->get_param('album_id'),
                'file_path' => $path,
            ]);
        } catch (\Throwable $exception) {
            return new \WP_Error('wolf_gallery_import_failed', 'Impossible de traiter cette archive.', ['status' => 500]);
        }
    }

    /**
     * Presigned URL to upload a photo or a video of the album directly to the
     * files service. The URL only accepts the content type returned here.
     */
    public function uploadUrlAction($request)
    {
        $albumId = (int) $request->get_param('album_id');
        $albums = $this->getService('wolf.entity.manager')->getRepository('wolf-gallery.album');
        if (!$albums->findById($albumId)) {
            return new \WP_Error('wolf_gallery_album_not_found', 'Album introuvable.', ['status' => 404]);
        }

        $name = $request->get_param('filename');
        $size = $request->get_param('size');
        if (!is_string($name) || trim($name) === '' || !is_numeric($size) || (int) $size < 1) {
            return new \WP_Error('wolf_gallery_invalid_upload', 'Nom ou taille du fichier manquant.', ['status' => 400]);
        }

        /** @var MediaStorage $storage */
        $storage = $this->getService('wolf-gallery.media.storage');
        $type = $storage->mediaType($name);
        if ($type === null) {
            return new \WP_Error('wolf_gallery_media_type', 'Format non pris en charge (photos JPG, PNG, GIF, WebP, AVIF ou videos MP4, MOV, WebM, OGV).', ['status' => 400]);
        }
        if ((int) $size > $type['max_bytes']) {
            return new \WP_Error('wolf_gallery_media_size', 'Le fichier depasse la taille autorisee (' . size_format($type['max_bytes']) . ').', ['status' => 400]);
        }

        $upload = $storage->presignUpload($name, $albumId, $type['content_type']);
        if (is_wp_error($upload)) {
            return $upload;
        }

        return [
            'upload_url' => $upload['upload_url'],
            'content_type' => $type['content_type'],
            'item_type' => $type['item_type'],
            'media_url' => $upload['url'],
            'thumbnail_url' => $type['item_type'] === 'photo' ? $upload['url'] : '',
        ];
    }

    public function deleteUploadedPhotoAction($request)
    {
        $url = $request->get_param('media_url');
        if (!is_string($url)) {
            return new \WP_Error('wolf_gallery_invalid_media_url', 'URL de media invalide.', ['status' => 400]);
        }

        return $this->getService('wolf-gallery.media.storage')->deleteUploaded($url, (int) $request->get_param('album_id'));
    }
}

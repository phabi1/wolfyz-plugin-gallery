<?php

namespace Wolf\Gallery\Controller;

use Wolf\Core\Mvc\Controller\EntityController;
use Wolf\Gallery\MediaStorage;

class ItemController extends EntityController
{
    protected $entityName = 'wolf-gallery.item';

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
            var_dump($exception->getMessage());
            return new \WP_Error('wolf_gallery_import_failed', 'Impossible de traiter cette archive.', ['status' => 500]);
        }
    }

    public function uploadPhotoAction($request)
    {
        $albumId = (int) $request->get_param('album_id');
        $albums = $this->getService('wolf-gallery.repository.album');
        if (!$albums->findById($albumId)) {
            return new \WP_Error('wolf_gallery_album_not_found', 'Album introuvable.', ['status' => 404]);
        }

        $file = $request->get_file_params()['file'] ?? [];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ||
            !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
            return new \WP_Error('wolf_gallery_upload_failed', 'Le transfert de la photo a echoue.', ['status' => 400]);
        }

        $name = sanitize_file_name(is_string($file['name'] ?? null) ? $file['name'] : '');
        $size = filesize($file['tmp_name']);
        if (!$name || $size === false || $size > min(25 * 1024 * 1024, wp_max_upload_size())) {
            return new \WP_Error('wolf_gallery_media_size', 'La photo depasse la taille autorisee.', ['status' => 400]);
        }
        $fileType = wp_check_filetype_and_ext($file['tmp_name'], $name, get_allowed_mime_types());
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!$fileType['type'] || strpos($fileType['type'], 'image/') !== 0 ||
            !is_string($mime) || strpos($mime, 'image/') !== 0) {
            return new \WP_Error('wolf_gallery_media_type', 'Le contenu du fichier n\'est pas une photo autorisee.', ['status' => 400]);
        }

        $media = (new MediaStorage())->store($file['tmp_name'], $name, $albumId);
        if (is_wp_error($media)) {
            return $media;
        }

        return ['media_url' => $media['url'], 'thumbnail_url' => $media['url']];
    }

    public function deleteUploadedPhotoAction($request)
    {
        $url = $request->get_param('media_url');
        if (!is_string($url)) {
            return new \WP_Error('wolf_gallery_invalid_media_url', 'URL de media invalide.', ['status' => 400]);
        }

        return (new MediaStorage())->deleteUploaded($url, (int) $request->get_param('album_id'));
    }
}

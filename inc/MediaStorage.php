<?php

namespace Wolf\Gallery;

class MediaStorage
{
    public function store(string $sourcePath, string $name, int $albumId)
    {
        $uploads = wp_upload_dir();
        if (!empty($uploads['error'])) {
            return new \WP_Error('wolf_gallery_upload_directory', 'Impossible d\'acceder au dossier de stockage.');
        }

        $directory = trailingslashit($uploads['basedir']) . 'wolf-gallery/' . $albumId;
        if (!wp_mkdir_p($directory)) {
            return new \WP_Error('wolf_gallery_upload_directory', 'Impossible de creer le dossier de stockage.');
        }

        $filename = wp_unique_filename($directory, sanitize_file_name($name));
        $path = trailingslashit($directory) . $filename;
        if (!copy($sourcePath, $path)) {
            return new \WP_Error('wolf_gallery_upload_failed', 'Impossible de stocker ce media.');
        }

        return [
            'path' => $path,
            'url' => trailingslashit($uploads['baseurl']) . 'wolf-gallery/' . $albumId . '/' . rawurlencode($filename),
        ];
    }

    public function deleteUploaded(string $url, int $albumId)
    {
        $uploads = wp_upload_dir();
        if (!empty($uploads['error'])) {
            return new \WP_Error('wolf_gallery_upload_directory', 'Impossible d\'acceder au dossier de stockage.');
        }

        $urlPrefix = trailingslashit($uploads['baseurl']) . 'wolf-gallery/' . $albumId . '/';
        if (strpos($url, $urlPrefix) !== 0) {
            return new \WP_Error('wolf_gallery_invalid_media_url', 'Le media ne fait pas partie de cet album.');
        }

        $filename = rawurldecode(substr($url, strlen($urlPrefix)));
        if ($filename === '' || basename($filename) !== $filename) {
            return new \WP_Error('wolf_gallery_invalid_media_url', 'URL de media invalide.');
        }
        $path = trailingslashit($uploads['basedir']) . 'wolf-gallery/' . $albumId . '/' . $filename;
        if (!is_file($path) || !unlink($path)) {
            return new \WP_Error('wolf_gallery_media_delete_failed', 'Impossible de supprimer ce media.');
        }

        return true;
    }

    public function deletePath(string $path): void
    {
        if (is_file($path)) {
            wp_delete_file($path);
        }
    }
}

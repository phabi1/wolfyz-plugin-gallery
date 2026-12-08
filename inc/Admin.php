<?php

namespace Wolf\Gallery;

class Admin
{
    private $pageHooks = [];

    public function setup()
    {
        add_action('admin_menu', [$this, 'registerMenu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
    }

    public function registerMenu()
    {
        $this->pageHooks[] = add_menu_page(
            'Gallery',
            'Albums',
            'manage_options',
            'wolf_gallery',
            [$this, 'renderPage'],
            'dashicons-format-gallery',
            58
        );

        $this->pageHooks[] = add_submenu_page(
            'wolf_gallery',
            'Album',
            'Ajouter un album',
            'manage_options',
            'wolf_gallery_album',
            [$this, 'renderPage']
        );
    }

    public function enqueueAssets($hookSuffix)
    {
        if (!in_array($hookSuffix, $this->pageHooks, true)) {
            return;
        }

        wp_enqueue_script(
            'wolf-gallery-api',
            WOLF_GALLERY_PLUGIN_URL . 'assets/api.js',
            ['wp-api-fetch'],
            (string) filemtime(WOLF_GALLERY_PLUGIN_DIR . 'assets/api.js'),
            true
        );

        $asset = require WOLF_GALLERY_PLUGIN_DIR . 'dist/admin.jsx.asset.php';
        wp_enqueue_script(
            'wolf-gallery-admin',
            WOLF_GALLERY_PLUGIN_URL . 'dist/admin.jsx.js',
            array_merge($asset['dependencies'], ['wolf-gallery-api']),
            $asset['version'],
            true
        );

        wp_enqueue_style('wp-components');
        wp_enqueue_style(
            'wolf-gallery-admin',
            WOLF_GALLERY_PLUGIN_URL . 'assets/admin.css',
            ['wp-components'],
            WOLF_GALLERY_PLUGIN_VERSION
        );

        $files = \Wolf\Gallery\Files\FilesClient::fromConfig();
        wp_localize_script('wolf-gallery-api', 'WolfGalleryAdmin', [
            'restBase' => esc_url_raw(rest_url('wolf-gallery/v1')),
            'nonce' => wp_create_nonce('wp_rest'),
            'zipMaxBytes' => wp_max_upload_size(),
            // Photos and videos go to the files service, not through PHP uploads
            'photoMaxBytes' => min(MediaStorage::PHOTO_MAX_BYTES, $files->maxBytes()),
            'videoMaxBytes' => $files->maxBytes(),
        ]);
    }

    public function renderPage()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        echo '<div class="wrap"><h1>Gallery</h1><div id="wolf-gallery-admin-root"></div></div>';
    }
}

<?php

namespace Wolf\Gallery;

class Blocks
{
    public function register(): void
    {
        wp_register_block_types_from_metadata_collection(
            WOLF_GALLERY_PLUGIN_DIR . 'build',
            WOLF_GALLERY_PLUGIN_DIR . 'build/blocks-manifest.php'
        );
    }
}
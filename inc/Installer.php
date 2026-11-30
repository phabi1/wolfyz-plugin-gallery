<?php

namespace Wolf\Gallery;

class Installer
{
    public static function activate()
    {
        global $wpdb;

        $charsetCollate = $wpdb->get_charset_collate();
        $albumsTable = $wpdb->prefix . 'wolf_gallery_album';
        $itemsTable = $wpdb->prefix . 'wolf_gallery_item';

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $sql = "
        CREATE TABLE {$albumsTable} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            title VARCHAR(191) NOT NULL,
            slug VARCHAR(191) NOT NULL,
            description TEXT NULL,
            cover_url TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY slug (slug)
        ) {$charsetCollate};

        CREATE TABLE {$itemsTable} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            album_id BIGINT(20) UNSIGNED NOT NULL,
            item_type VARCHAR(20) NOT NULL,
            title VARCHAR(191) NOT NULL,
            description TEXT NULL,
            media_url TEXT NOT NULL,
            thumbnail_url TEXT NULL,
            sort_order INT(11) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY album_id (album_id),
            KEY item_type (item_type)
        ) {$charsetCollate};
        ";

        dbDelta($sql);
    }
}

<?php

use Wolf\Core\Entity\Definition\Field;

return [
    'wolf-gallery.album' => [
        'table' => 'wolf_gallery_album',
        'repository' => 'wolf-gallery.repository.album',
        'fields' => [
            'id' => ['type' => Field::TYPE_INTEGER],
            'title' => ['type' => Field::TYPE_STRING, 'required' => true],
            'slug' => ['type' => Field::TYPE_STRING, 'required' => true, 'unique' => true],
            'description' => ['type' => Field::TYPE_STRING, 'nullable' => true],
            'cover_url' => ['type' => Field::TYPE_STRING, 'nullable' => true],
            'created_at' => ['type' => Field::TYPE_DATETIME, 'readonly' => true],
            'updated_at' => ['type' => Field::TYPE_DATETIME, 'readonly' => true],
        ],
        'relations' => [],
    ],
    'wolf-gallery.item' => [
        'table' => 'wolf_gallery_item',
        'repository' => 'wolf-gallery.repository.item',
        'fields' => [
            'id' => ['type' => Field::TYPE_INTEGER],
            'album_id' => ['type' => Field::TYPE_INTEGER, 'required' => true],
            'item_type' => ['type' => Field::TYPE_STRING, 'required' => true, 'enum' => ['photo', 'video']],
            'title' => ['type' => Field::TYPE_STRING, 'required' => true],
            'description' => ['type' => Field::TYPE_STRING, 'nullable' => true],
            'media_url' => ['type' => Field::TYPE_STRING, 'required' => true],
            'thumbnail_url' => ['type' => Field::TYPE_STRING, 'nullable' => true],
            'sort_order' => ['type' => Field::TYPE_INTEGER],
            'created_at' => ['type' => Field::TYPE_DATETIME, 'readonly' => true],
            'updated_at' => ['type' => Field::TYPE_DATETIME, 'readonly' => true],
        ],
        'relations' => [],
    ],
];

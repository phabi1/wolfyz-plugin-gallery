<?php

return [
    'wolf-gallery.controller.album' => [
        'class' => \Wolf\Gallery\Controller\AlbumController::class,
    ],
    'wolf-gallery.controller.item' => [
        'class' => \Wolf\Gallery\Controller\ItemController::class,
    ],
    'wolf-gallery.repository.album' => [
        'class' => \Wolf\Gallery\Entity\Repository\AlbumRepository::class,
    ],
    'wolf-gallery.repository.item' => [
        'class' => \Wolf\Gallery\Entity\Repository\ItemRepository::class,
    ],
    'wolf-gallery.use_case.import-items' => [
        'class' => \Wolf\Gallery\UseCase\ImportItemsUseCase::class,
        'arguments' => ['@wolf.entity.manager', '@wolf-gallery.media.storage'],
        'tags' => [['name' => 'use_case', 'value' => 'wolf-gallery.import-items']],
        'shared' => false,
    ],
    'wolf-gallery.use_case.delete-items' => [
        'class' => \Wolf\Gallery\UseCase\DeleteItemsUseCase::class,
        'arguments' => ['@wolf.entity.manager', '@wolf-gallery.media.cleaner'],
        'tags' => [['name' => 'use_case', 'value' => 'wolf-gallery.delete-items']],
        'shared' => false,
    ],
    'wolf-gallery.media.storage' => [
        'class' => \Wolf\Gallery\MediaStorage::class,
    ],
    'wolf-gallery.media.cleaner' => [
        'class' => \Wolf\Gallery\MediaCleaner::class,
        'arguments' => ['@wolf.entity.manager', '@wolf-gallery.media.storage'],
        'shared' => false,
    ],
    'wolf-gallery.blocks' => [
        'class' => \Wolf\Gallery\Blocks::class,
        'arguments' => ['@wolf.entity.manager'],
        'shared' => false,
    ],
];

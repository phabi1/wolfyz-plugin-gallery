<?php
/**
 * Server rendering of the wolf-gallery/albums block.
 *
 * @var array $attributes Block attributes.
 */

echo \Wolf\Core\Plugin::getContainer()->get('wolf-gallery.blocks')->renderAlbums($attributes);

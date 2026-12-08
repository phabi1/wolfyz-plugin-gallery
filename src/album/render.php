<?php
/**
 * Server rendering of the wolf-gallery/album block.
 *
 * @var array $attributes Block attributes.
 */

echo \Wolf\Core\Plugin::getContainer()->get('wolf-gallery.blocks')->renderAlbum($attributes);

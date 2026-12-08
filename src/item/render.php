<?php
/**
 * Server rendering of the wolf-gallery/item block.
 *
 * @var array $attributes Block attributes.
 */

echo \Wolf\Core\Plugin::getContainer()->get('wolf-gallery.blocks')->renderItem($attributes);

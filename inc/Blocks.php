<?php

namespace Wolf\Gallery;

use stdClass;
use Wolf\Core\Entity\EntityManager;
use Wolf\Core\Entity\EntityRepositoryInterface;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Registers the gallery blocks and renders them on the server:
 * albums (list, or one album opened from ?wolf_album), album and item.
 */
class Blocks
{
    private const BATCH_SIZE = 50;

    private ?EntityManager $entityManager;
    private ?EntityRepositoryInterface $albumRepository = null;
    private ?EntityRepositoryInterface $itemRepository = null;

    public function __construct(?EntityManager $entityManager = null)
    {
        $this->entityManager = $entityManager;
    }

    public function register(): void
    {
        wp_register_block_types_from_metadata_collection(
            WOLF_GALLERY_PLUGIN_DIR . 'build',
            WOLF_GALLERY_PLUGIN_DIR . 'build/blocks-manifest.php'
        );
    }

    public function renderAlbums($attributes): string
    {
        $attributes = (array) $attributes;
        $destination = esc_url_raw($attributes['albumPageUrl'] ?? '');
        $selected = $this->albumIdFromUrl();
        if ($destination === '' && $selected !== null) {
            return $this->wrap(
                $this->albumDetails($this->albums()->findById($selected), $attributes, remove_query_arg('wolf_album'), 0),
                $attributes
            );
        }

        $albums = $this->albums()->find([], [
            'limit' => max(1, min(100, (int) ($attributes['limit'] ?? 12))),
            'sort' => 'created_at',
            'order' => 'desc',
        ]);

        $body = empty($albums)
            ? $this->notice(__('Aucun album.', 'wolf-gallery'))
            : $this->albumList($albums, $attributes, $destination);

        return $this->wrap($body, $attributes);
    }

    public function renderAlbum($attributes): string
    {
        $attributes = (array) $attributes;
        $albumId = absint($attributes['albumId'] ?? 0);
        if (!empty($attributes['useUrlAlbum'])) {
            $albumId = $this->albumIdFromUrl() ?? $albumId;
        }
        $album = $albumId ? $this->albums()->findById($albumId) : null;

        return $this->wrap(
            $this->albumDetails($album, $attributes, '', max(0, (int) ($attributes['limit'] ?? 0))),
            $attributes
        );
    }

    public function renderItem($attributes): string
    {
        $attributes = (array) $attributes;
        $albumId = absint($attributes['albumId'] ?? 0);
        $itemId = absint($attributes['itemId'] ?? 0);
        $album = $albumId ? $this->albums()->findById($albumId) : null;
        $item = $album && $itemId ? $this->items()->findById($itemId) : null;

        if (!$album) {
            $body = $this->notice(__('Album introuvable.', 'wolf-gallery'));
        } elseif (!$item || (int) $item->album_id !== (int) $album->id) {
            $body = $this->notice(__('Item introuvable.', 'wolf-gallery'));
        } else {
            $body = $this->itemMarkup($item, $attributes);
        }

        return '<div ' . get_block_wrapper_attributes(['class' => 'wolf-gallery-block wolf-gallery-block-single']) . '>' . $body . '</div>';
    }

    /**
     * REST callback of /albums/{id}/items/batch: the next items of an album,
     * as list items for the "Charger plus" button of the albums and album blocks.
     */
    public function loadItems(WP_REST_Request $request)
    {
        $albumId = absint($request->get_param('album_id'));
        if (!$this->albums()->findById($albumId)) {
            return new \WP_Error('wolf_gallery_album_not_found', __('Album introuvable.', 'wolf-gallery'), ['status' => 404]);
        }

        $offset = absint($request->get_param('offset'));
        $items = $this->findItems($albumId, self::BATCH_SIZE + 1, $offset);
        $hasMore = count($items) > self::BATCH_SIZE;
        $items = array_slice($items, 0, self::BATCH_SIZE);
        $attributes = [
            'showTitle' => rest_sanitize_boolean($request->get_param('show_title')),
            'showDescription' => rest_sanitize_boolean($request->get_param('show_description')),
        ];
        $html = '';
        foreach ($items as $item) {
            $html .= '<li class="wolf-gallery-block-card">' . $this->itemMarkup($item, $attributes) . '</li>';
        }

        return new WP_REST_Response([
            'html' => $html,
            'has_more' => $hasMore,
            'next_offset' => $offset + count($items),
        ]);
    }

    /**
     * One album with its items. With a limit, only the first items are shown;
     * without one, items come by batches with a "Charger plus" button.
     */
    private function albumDetails(?stdClass $album, array $attributes, string $backUrl, int $limit): string
    {
        $backLink = $backUrl !== ''
            ? '<a class="wolf-gallery-block-back" href="' . esc_url($backUrl) . '">' . esc_html__('Tous les albums', 'wolf-gallery') . '</a>'
            : '';
        if (!$album) {
            return $backLink . $this->notice(__('Album introuvable.', 'wolf-gallery'));
        }

        $showTitle = (bool) ($attributes['showTitle'] ?? true);
        $showDescription = (bool) ($attributes['showDescription'] ?? true);
        $content = $backLink . ($showTitle ? '<h2>' . esc_html($album->title) . '</h2>' : '');
        if ($showDescription && !empty($album->description)) {
            $content .= '<p>' . nl2br(esc_html($album->description)) . '</p>';
        }

        $items = $this->findItems((int) $album->id, $limit > 0 ? $limit : self::BATCH_SIZE + 1, 0);
        $hasMore = $limit === 0 && count($items) > self::BATCH_SIZE;
        if ($limit === 0) {
            $items = array_slice($items, 0, self::BATCH_SIZE);
        }

        if (empty($items)) {
            return $content . $this->notice(__('Aucun item dans cet album.', 'wolf-gallery'));
        }

        $media = '';
        foreach ($items as $item) {
            $media .= '<li class="wolf-gallery-block-card">' . $this->itemMarkup($item, $attributes) . '</li>';
        }

        $gridAttributes = '';
        if ($hasMore) {
            $gridAttributes = ' data-load-url="' . esc_url(rest_url('wolf-gallery/v1/albums/' . (int) $album->id . '/items/batch')) . '"'
                . ' data-offset="' . count($items) . '"'
                . ' data-show-title="' . ($showTitle ? '1' : '0') . '"'
                . ' data-show-description="' . ($showDescription ? '1' : '0') . '"';
            $media .= '<li class="wolf-gallery-block-load-more"><button type="button"'
                . ' data-loading-label="' . esc_attr__('Chargement…', 'wolf-gallery') . '"'
                . ' data-load-more-label="' . esc_attr__('Charger plus', 'wolf-gallery') . '"'
                . ' data-error-label="' . esc_attr__('Erreur de chargement. Réessayer', 'wolf-gallery') . '">'
                . esc_html__('Charger plus', 'wolf-gallery') . '</button></li>';
        }

        return $content . '<ul class="wolf-gallery-block-grid wolf-gallery-block-items"' . $gridAttributes . '>' . $media . '</ul>';
    }

    private function albumList(array $albums, array $attributes, string $destination): string
    {
        $content = '';
        foreach ($albums as $album) {
            $cover = !empty($album->cover_url)
                ? '<img src="' . esc_url($album->cover_url) . '" alt="' . esc_attr($album->title) . '" loading="lazy" class="wolf-gallery-block-cover">'
                : '<span class="wolf-gallery-block-no-cover" aria-hidden="true"></span>';
            $title = ($attributes['showTitle'] ?? true) ? '<h3>' . esc_html($album->title) . '</h3>' : '';
            $url = $destination !== ''
                ? add_query_arg('wolf_album', (int) $album->id, $destination)
                : add_query_arg('wolf_album', (int) $album->id);
            $heading = '<a href="' . esc_url($url) . '" aria-label="' . esc_attr($album->title) . '">' . $cover . $title . '</a>';
            $description = ($attributes['showDescription'] ?? true) && !empty($album->description)
                ? '<p>' . nl2br(esc_html($album->description)) . '</p>' : '';
            $content .= '<li class="wolf-gallery-block-card">' . $heading . $description . '</li>';
        }

        return '<ul class="wolf-gallery-block-grid">' . $content . '</ul>';
    }

    private function itemMarkup(stdClass $item, array $attributes): string
    {
        $url = esc_url($item->media_url);
        if ($item->item_type === 'photo') {
            $media = '<a href="' . $url . '"><img src="' . $url . '" alt="' . esc_attr($item->title) . '" loading="lazy" class="wolf-gallery-block-photo"></a>';
        } elseif (preg_match('~\.(mp4|m4v|mov|webm|ogv)(\?.*)?$~i', $item->media_url)) {
            $poster = !empty($item->thumbnail_url) ? ' poster="' . esc_url($item->thumbnail_url) . '"' : '';
            $media = '<video controls preload="metadata" src="' . $url . '" aria-label="' . esc_attr($item->title) . '"' . $poster . '><a href="' . $url . '">' . esc_html($item->title) . '</a></video>';
        } else {
            $key = 'wolf_gallery_embed_' . md5($item->media_url);
            $embed = get_transient($key);
            if ($embed === false) {
                $embed = wp_oembed_get($item->media_url, ['discover' => false]) ?: '';
                set_transient($key, $embed, DAY_IN_SECONDS);
            }
            $media = $embed !== '' ? '<div class="wolf-gallery-block-embed">' . $embed . '</div>' : '<a href="' . $url . '">' . esc_html($item->title) . '</a>';
        }

        $showTitle = (bool) ($attributes['showTitle'] ?? true);
        $showDescription = (bool) ($attributes['showDescription'] ?? true) && !empty($item->description);
        $content = '<figure class="wolf-gallery-block-media">' . $media;
        if ($showTitle || $showDescription) {
            $content .= '<figcaption>';
            if ($showTitle) {
                $content .= '<h3>' . esc_html($item->title) . '</h3>';
            }
            if ($showDescription) {
                $content .= '<p>' . nl2br(esc_html($item->description)) . '</p>';
            }
            $content .= '</figcaption>';
        }

        return $content . '</figure>';
    }

    private function findItems(int $albumId, int $limit, int $offset): array
    {
        return $this->items()->find(['album_id' => ['eq' => $albumId]], [
            'limit' => $limit,
            'offset' => $offset,
            'sort' => 'sort_order',
            'order' => 'asc',
        ]);
    }

    /** The album asked for in ?wolf_album, or null when absent or malformed. */
    private function albumIdFromUrl(): ?int
    {
        if (!isset($_GET['wolf_album']) || !is_scalar($_GET['wolf_album'])) {
            return null;
        }

        return absint($_GET['wolf_album']);
    }

    private function wrap(string $body, array $attributes): string
    {
        $columns = max(1, min(6, (int) ($attributes['columns'] ?? 3)));
        return '<div ' . get_block_wrapper_attributes(['class' => 'wolf-gallery-block wolf-gallery-columns-' . $columns]) . '>' . $body . '</div>';
    }

    private function notice(string $message): string
    {
        return '<p class="wolf-gallery-block-notice">' . esc_html($message) . '</p>';
    }

    private function albums(): EntityRepositoryInterface
    {
        return $this->albumRepository ??= $this->manager()->getRepository('wolf-gallery.album');
    }

    private function items(): EntityRepositoryInterface
    {
        return $this->itemRepository ??= $this->manager()->getRepository('wolf-gallery.item');
    }

    private function manager(): EntityManager
    {
        return $this->entityManager ??= \Wolf\Core\Plugin::getContainer()->get('wolf.entity.manager');
    }
}

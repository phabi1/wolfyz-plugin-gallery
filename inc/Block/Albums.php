<?php

namespace Wolf\Gallery\Block;

use stdClass;
use Wolf\Core\Entity\EntityManager;
use Wolf\Core\Entity\EntityRepositoryInterface;
use WP_REST_Request;
use WP_REST_Response;

class Albums
{
    private EntityRepositoryInterface $albumRepository;
    private EntityRepositoryInterface $itemRepository;

    public function __construct(EntityManager $entityManager)
    {
        $this->albumRepository = $entityManager->getRepository('wolf-gallery.album');
        $this->itemRepository = $entityManager->getRepository('wolf-gallery.item');
    }

    public function render($attributes)
    {
        $destination = esc_url_raw($attributes['albumPageUrl'] ?? '');
        if ($destination === '' && isset($_GET['wolf_album']) && is_scalar($_GET['wolf_album'])) {
            $album = $this->albumRepository->findById(absint($_GET['wolf_album']));
            return $this->renderDetails(
                $album,
                remove_query_arg('wolf_album'),
                $attributes
            );
        }

        $albums = $this->albumRepository->find([], [
            'limit' => max(1, min(100, (int) ($attributes['limit'] ?? 12))),
            'sort' => 'created_at',
            'order' => 'desc',
        ]);

        if (empty($albums)) {
            $body = '<p>' . esc_html__('Aucun album.', 'wolf-gallery') . '</p>';
        } else {
            $body = $this->renderList($albums, $attributes, $destination);
        }

        return '<div ' . \get_block_wrapper_attributes(['class' => $this->columnsClass($attributes)]) . '>' . $body . '</div>';
    }

    private function columnsClass(array $attributes): string
    {
        $columns = max(1, min(6, (int) ($attributes['columns'] ?? 3)));
        return 'wolf-gallery-columns-' . $columns;
    }

    private function renderDetails(stdClass $album, string $backUrl, array $attributes): string
    {
        $backLink = $backUrl !== ''
            ? '<a class="wolf-gallery-block-back" href="' . esc_url($backUrl) . '">' . esc_html__('Tous les albums', 'wolf-gallery') . '</a>'
            : '';

        $items = $this->itemRepository->find(['album_id' => ['eq' => $album->id]], [
            'limit' => 51,
            'offset' => 0,
            'sort' => 'sort_order',
            'order' => 'asc',
        ]);

        $content = $backLink . (($attributes['showTitle'] ?? true) ? '<h2>' . esc_html($album->title) . '</h2>' : '');
        if (($attributes['showDescription'] ?? true) && !empty($album->description)) {
            $content .= '<p>' . nl2br(esc_html($album->description)) . '</p>';
        }

        $hasMore = count($items) > 50;
        $items = array_slice($items, 0, 50);
        $media = '';
        foreach ($items as $item) {
            $media .= '<li class="wolf-gallery-block-card">' . $this->itemMarkup($item, $attributes) . '</li>';
        }

        if ($media === '') {
            $content .= '<p>' . esc_html__('Aucun item dans cet album.', 'wolf-gallery') . '</p>';
        } else {
            $gridAttributes = '';
            if ($hasMore) {
                $gridAttributes = ' data-load-url="' . esc_url(rest_url('wolf-gallery/v1/albums/' . (int) $album->id . '/items/batch')) . '"'
                    . ' data-offset="' . count($items) . '"'
                    . ' data-show-title="' . (($attributes['showTitle'] ?? true) ? '1' : '0') . '"'
                    . ' data-show-description="' . (($attributes['showDescription'] ?? true) ? '1' : '0') . '"';
                $media .= '<li class="wolf-gallery-block-load-more"><button type="button"'
                    . ' data-loading-label="' . esc_attr__('Chargement…', 'wolf-gallery') . '"'
                    . ' data-load-more-label="' . esc_attr__('Charger plus', 'wolf-gallery') . '"'
                    . ' data-error-label="' . esc_attr__('Erreur de chargement. Réessayer', 'wolf-gallery') . '">'
                    . esc_html__('Charger plus', 'wolf-gallery') . '</button></li>';
            }
            $content .= '<ul class="wolf-gallery-block-grid wolf-gallery-block-items"' . $gridAttributes . '>' . $media . '</ul>';
        }

        return '<div ' . get_block_wrapper_attributes(['class' => $this->columnsClass($attributes)]) . '>' . $content . '</div>';
    }

    public function loadItems(WP_REST_Request $request)
    {
        $albumId = absint($request->get_param('album_id'));
        $album = $this->albumRepository->findById($albumId);
        if (!$album) {
            return new \WP_Error('wolf_gallery_album_not_found', __('Album introuvable.', 'wolf-gallery'), ['status' => 404]);
        }

        $offset = absint($request->get_param('offset'));
        $items = $this->itemRepository->find(['album_id' => ['eq' => $albumId]], [
            'limit' => 51,
            'offset' => $offset,
            'sort' => 'sort_order',
            'order' => 'asc',
        ]);

        $hasMore = count($items) > 50;
        $items = array_slice($items, 0, 50);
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

    private function renderList(array $albums, array $attributes, string $destination)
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
        $body = '<ul class="wolf-gallery-block-grid">' . $content . '</ul>';
        return $body;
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
        $content = '<figure class="wolf-gallery-block-media">' . $media;
        if (($attributes['showTitle'] ?? true) || (($attributes['showDescription'] ?? true) && !empty($item->description))) {
            $content .= '<figcaption>';
            if ($attributes['showTitle'] ?? true) {
                $content .= '<h3>' . esc_html($item->title) . '</h3>';
            }
            if (($attributes['showDescription'] ?? true) && !empty($item->description)) {
                $content .= '<p>' . nl2br(esc_html($item->description)) . '</p>';
            }
            $content .= '</figcaption>';
        }
        return $content . '</figure>';
    }
}
<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require getenv('WOLF_GALLERY_WP_LOAD') ?: '/var/www/html/wp-load.php';

class BlockTestAlbumRepository extends \Wolf\Gallery\Entity\Repository\AlbumRepository
{
    public array $records = [];

    public function findById($id): \stdClass|null
    {
        return $this->records[$id] ?? null;
    }

    public function find($filters = [], $options = []): array
    {
        return array_slice(array_values($this->records), 0, $options['limit'] ?? 100);
    }
}

class BlockTestItemRepository extends \Wolf\Gallery\Entity\Repository\ItemRepository
{
    public array $records = [];
    public array $lastFilters = [];
    public array $lastOptions = [];

    public function findById($id): \stdClass|null
    {
        return $this->records[$id] ?? null;
    }

    public function find($filters = [], $options = []): array
    {
        $this->lastFilters = $filters;
        $this->lastOptions = $options;
        $records = array_filter($this->records, static fn ($item) => $item->album_id === $filters['album_id']['eq']);
        usort($records, static fn ($left, $right) => $left->sort_order <=> $right->sort_order);
        return array_slice($records, 0, $options['limit'] ?? null);
    }
}

class BlockTestEntityManager extends \Wolf\Core\Entity\EntityManager
{
    public BlockTestAlbumRepository $albums;
    public BlockTestItemRepository $items;

    public function __construct()
    {
        $this->albums = new BlockTestAlbumRepository();
        $this->items = new BlockTestItemRepository();
    }

    public function getRepository($entityName): \Wolf\Core\Entity\EntityRepositoryInterface
    {
        return $entityName === 'wolf-gallery.album' ? $this->albums : $this->items;
    }
}

$checks = 0;
function checkBlock($condition, $message)
{
    global $checks;
    $checks++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function renderGalleryBlock(string $name, array $attributes = []): string
{
    return do_blocks('<!-- wp:wolf-gallery/' . $name . ' ' . wp_json_encode((object) $attributes) . ' /-->');
}

$manager = new BlockTestEntityManager();
$renderer = new \Wolf\Gallery\Blocks($manager);
$callbacks = ['albums' => 'renderAlbums', 'album' => 'renderAlbum', 'item' => 'renderItem'];
$manifest = require WOLF_GALLERY_PLUGIN_DIR . 'build/blocks-manifest.php';
foreach ($callbacks as $name => $callback) {
    checkBlock(isset($manifest[$name]) && $manifest[$name]['name'] === 'wolf-gallery/' . $name, 'Compiled manifest entry: ' . $name);
    checkBlock(is_file(WOLF_GALLERY_PLUGIN_DIR . 'build/' . $name . '/block.json'), 'Compiled metadata: ' . $name);
    checkBlock(is_file(WOLF_GALLERY_PLUGIN_DIR . 'build/' . $name . '/render.php'), 'Compiled render file: ' . $name);
    $type = WP_Block_Type_Registry::get_instance()->get_registered('wolf-gallery/' . $name);
    checkBlock($type !== null && $type->api_version === 3, 'FSE API v3 registration: ' . $name);
    checkBlock(in_array('wide', $type->supports['align'], true), 'Wide alignment: ' . $name);
    checkBlock($type->supports['spacing']['padding'] === true, 'Global style spacing: ' . $name);
    if ($name !== 'albums') {
        checkBlock(strpos(renderGalleryBlock($name), 'introuvable') !== false, 'Manifest render callback: ' . $name);
    }
    $type->render_callback = [$renderer, $callback];
}

$manager->albums->records = [
    7 => (object) ['id' => 7, 'title' => 'Album <script>alert(1)</script>', 'description' => 'Album description', 'cover_url' => 'https://example.test/cover.jpg'],
    8 => (object) ['id' => 8, 'title' => 'Second album', 'description' => '', 'cover_url' => ''],
];
$manager->items->records = [
    11 => (object) ['id' => 11, 'album_id' => 7, 'title' => 'Photo <b>test</b>', 'description' => 'Item description', 'item_type' => 'photo', 'media_url' => 'https://example.test/photo.jpg', 'thumbnail_url' => '', 'sort_order' => 2],
    12 => (object) ['id' => 12, 'album_id' => 7, 'title' => 'Video', 'description' => '', 'item_type' => 'video', 'media_url' => 'https://example.test/video.mp4', 'thumbnail_url' => 'https://example.test/poster.jpg', 'sort_order' => 1],
    13 => (object) ['id' => 13, 'album_id' => 8, 'title' => 'Other album photo', 'description' => '', 'item_type' => 'photo', 'media_url' => 'https://example.test/other.jpg', 'thumbnail_url' => '', 'sort_order' => 0],
];

$html = renderGalleryBlock('albums', ['albumPageUrl' => 'https://example.test/album/', 'columns' => 4]);
checkBlock(substr_count($html, 'class="wolf-gallery-block-card"') === 2, 'Album list count');
checkBlock(strpos($html, 'wolf_album=7') !== false, 'Album destination link');
checkBlock(strpos($html, 'wolf-gallery-columns-4') !== false, 'Column selection');
checkBlock(strpos($html, '<script>') === false && strpos($html, '&lt;script&gt;') !== false, 'Album title escaping');
checkBlock(strpos($html, 'cover.jpg') !== false, 'Album cover');
$html = renderGalleryBlock('albums', ['limit' => 1, 'showTitle' => false, 'showDescription' => false]);
checkBlock(substr_count($html, 'class="wolf-gallery-block-card"') === 1, 'Album limit');
checkBlock(strpos($html, '<h3>') === false && strpos($html, 'Album description') === false, 'Album optional labels');

$previousRequestUri = $_SERVER['REQUEST_URI'] ?? null;
$previousAlbumQuery = $_GET['wolf_album'] ?? null;
$_SERVER['REQUEST_URI'] = '/galerie/?lang=fr';
$html = renderGalleryBlock('albums');
checkBlock(strpos($html, 'wolf_album=7') !== false && strpos($html, 'lang=fr') !== false, 'Open album on current page');
$_GET['wolf_album'] = '7';
$_SERVER['REQUEST_URI'] = '/galerie/?lang=fr&wolf_album=7';
$html = renderGalleryBlock('albums');
checkBlock(strpos($html, 'photo.jpg') !== false && strpos($html, '<video controls') !== false, 'Selected album media in albums block');
checkBlock(strpos($html, 'other.jpg') === false, 'Selected album excludes other album items');
checkBlock(strpos($html, 'href="/galerie/?lang=fr"') !== false && strpos($html, 'Tous les albums') !== false, 'Return link preserves other parameters');
checkBlock(strpos($html, 'wolf-gallery-block-load-more') === false, 'Small album has no load-more button');
for ($index = 100; $index < 205; $index++) {
    $manager->items->records[$index] = (object) ['id' => $index, 'album_id' => 7, 'title' => 'Extra ' . $index, 'description' => '', 'item_type' => 'photo', 'media_url' => 'https://example.test/extra-' . $index . '.jpg', 'thumbnail_url' => '', 'sort_order' => $index];
}
$html = renderGalleryBlock('albums', ['limit' => 1]);
checkBlock(substr_count($html, 'class="wolf-gallery-block-card"') === 50, 'First batch of fifty items');
checkBlock($manager->items->lastOptions['limit'] === 51 && $manager->items->lastOptions['offset'] === 0, 'Batch query looks one item ahead');
checkBlock(strpos($html, 'wolf-gallery-block-load-more') !== false && strpos($html, 'data-offset="50"') !== false, 'Load-more button for the next batch');
checkBlock(strpos($html, '/items/batch') !== false, 'Load-more endpoint');
checkBlock(strpos($html, 'extra-204.jpg') === false, 'Later items wait for load-more');
foreach (range(100, 204) as $index) {
    unset($manager->items->records[$index]);
}
$_GET['wolf_album'] = '999';
checkBlock(strpos(renderGalleryBlock('albums'), 'Album introuvable') !== false && strpos(renderGalleryBlock('albums'), 'Tous les albums') !== false, 'Missing selected album keeps return link');
$_GET['wolf_album'] = ['invalid'];
checkBlock(strpos(renderGalleryBlock('albums'), 'cover.jpg') !== false, 'Malformed selection shows list');
$_GET['wolf_album'] = '7';
$html = renderGalleryBlock('albums', ['albumPageUrl' => 'https://example.test/album/']);
checkBlock(strpos($html, 'cover.jpg') !== false && strpos($html, '<video controls') === false, 'Explicit destination preserves album list');
if ($previousAlbumQuery === null) {
    unset($_GET['wolf_album']);
} else {
    $_GET['wolf_album'] = $previousAlbumQuery;
}
if ($previousRequestUri === null) {
    unset($_SERVER['REQUEST_URI']);
} else {
    $_SERVER['REQUEST_URI'] = $previousRequestUri;
}

$html = renderGalleryBlock('album', ['albumId' => 7]);
checkBlock(strpos($html, '<video controls') !== false && strpos($html, 'poster.jpg') !== false, 'Native video and poster');
checkBlock(strpos($html, 'photo.jpg') !== false && strpos($html, 'Other album photo') === false, 'Album-scoped items');
checkBlock(strpos($html, 'video.mp4') < strpos($html, 'photo.jpg'), 'Item ordering');
checkBlock($manager->items->lastFilters === ['album_id' => ['eq' => 7]], 'Repository filter');
checkBlock($manager->items->lastOptions['sort'] === 'sort_order' && $manager->items->lastOptions['order'] === 'asc', 'Repository sort');
$html = renderGalleryBlock('album', ['albumId' => 7, 'limit' => 1]);
checkBlock(strpos($html, 'photo.jpg') === false, 'Album item limit');

$previousQuery = $_GET['wolf_album'] ?? null;
$_GET['wolf_album'] = '8';
checkBlock(strpos(renderGalleryBlock('album', ['albumId' => 7, 'useUrlAlbum' => true]), 'Other album photo') !== false, 'Album selected by URL');
checkBlock(strpos(renderGalleryBlock('album', ['albumId' => 7]), 'Other album photo') === false, 'URL ignored for fixed album');
$_GET['wolf_album'] = ['invalid'];
checkBlock(strpos(renderGalleryBlock('album', ['albumId' => 7, 'useUrlAlbum' => true]), 'photo.jpg') !== false, 'Malformed URL parameter');
if ($previousQuery === null) {
    unset($_GET['wolf_album']);
} else {
    $_GET['wolf_album'] = $previousQuery;
}

$html = renderGalleryBlock('item', ['albumId' => 7, 'itemId' => 11]);
checkBlock(strpos($html, 'photo.jpg') !== false && strpos($html, '&lt;b&gt;') !== false, 'Individual photo and escaping');
$html = renderGalleryBlock('item', ['albumId' => 7, 'itemId' => 11, 'showTitle' => false, 'showDescription' => false]);
checkBlock(strpos($html, '<figcaption>') === false, 'Individual item optional caption');
checkBlock(strpos(renderGalleryBlock('item', ['albumId' => 7, 'itemId' => 13]), 'other.jpg') === false, 'Cross-album item rejected');
checkBlock(strpos(renderGalleryBlock('item', ['albumId' => 7, 'itemId' => 999]), 'Item introuvable') !== false, 'Missing item');
checkBlock(strpos(renderGalleryBlock('album', ['albumId' => 999]), 'Album introuvable') !== false, 'Missing album');
$manager->albums->records = [];
checkBlock(strpos(renderGalleryBlock('albums'), 'Aucun album') !== false, 'Empty gallery');
checkBlock(strpos(renderGalleryBlock('item', ['albumId' => 7, 'itemId' => 11]), 'photo.jpg') === false, 'Deleted parent album');
echo "OK: $checks FSE registration and server-rendering checks.\n";
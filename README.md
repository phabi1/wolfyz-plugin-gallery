# Wolf Gallery

## Administration UI

The interface sources are [assets/admin.jsx](assets/admin.jsx),
[assets/components/album-list.jsx](assets/components/album-list.jsx) and
[assets/components/album-editor.jsx](assets/components/album-editor.jsx).

From this plugin directory, install dependencies and compile the interface:

```sh
npm ci
npm run build
```

Use `npm start` to rebuild automatically while editing the JSX sources.

WordPress loads the compiled `build/admin.jsx.js` bundle and its generated
`build/admin.jsx.asset.php` dependency manifest. Include both files when
deploying the plugin; Node.js is only needed for development and compilation.

## FSE Blocks

Three dynamic blocks are available in the Site Editor and post editor:

- **Wolf Gallery - Albums**: album grid, column/count settings, titles,
  descriptions and an optional destination page URL.
- **Wolf Gallery - Album**: selected album with ordered photos and videos.
- **Wolf Gallery - Item**: selected photo or video belonging to a selected album.

Blocks support wide/full alignment, theme text/background colors and spacing.
Content is rendered from the repositories on each request, so changing an album
does not require updating the page or template containing the block. Photos
link to their media, direct videos use native controls, and supported video
providers use WordPress oEmbed with discovery disabled and a one-day cache.

By default, clicking an album in **Albums** displays all of its items on the
same page, loading them in batches of 50 as you scroll. The **Tous les albums**
link returns to the grid and preserves other URL parameters. Selection uses
`?wolf_album=ID` and also works through direct links and browser history.

To link the album grid to a separate detail page instead, put the **Album** block on that page,
enable **Album depuis l'URL (wolf_album)** and enter the page URL in the
**Albums** block's **Page album (URL)** setting. Links pass `?wolf_album=ID`.
You can also select a fixed album without enabling URL selection.

Compile both the admin and block bundles with `npm run build`. Both `build` and
`start` use `--blocks-manifest`: block metadata and render files are copied from
`blocks/` to `build/`, and `build/blocks-manifest.php` is generated automatically.
WordPress registers the collection with
`wp_register_block_types_from_metadata_collection`, matching the Events plugin.

Deploy the entire `build/` directory (including `blocks-manifest.php`, each
block's metadata/render files and both JavaScript bundles with their dependency
manifests), plus `assets/blocks/style.css`. Restart an existing `npm start`
watcher after changing the build command.

Run the server-rendering checks:

```sh
docker compose -f ../../../../docker/docker-compose.yml exec -T wordpress \
	php /var/www/html/wp-content/plugins/wolf-gallery/test/blocks.php
```

## Media storage (files service)

Photos and videos are stored in the public `gallery` bucket of the Wolfzy
files service, under `albums/{album_id}/{random}-{filename}`, and served from
it (`https://<files>/gallery/albums/...`). The browser uploads them directly:
WordPress checks the name, type and size (`POST /albums/{id}/items/upload-url`)
and returns a URL presigned for 15 minutes that only accepts the expected
`Content-Type`; nothing goes through the PHP upload limits of the site. The ZIP
import stays on the WordPress side, which sends each extracted media to the
bucket. Media stored before in `wp-content/uploads/wolf-gallery` keep their
URLs.

Configuration, as `wp-config.php` constants (or environment variables of the
same names):

```php
define('WOLF_GALLERY_FILES_SERVER', 'https://files.example.com');   // public URL
define('WOLF_GALLERY_FILES_BUCKET', 'gallery');
define('WOLF_GALLERY_FILES_KEY_ID', 'FK...');
define('WOLF_GALLERY_FILES_SECRET', '...');
// Optional: URL WordPress itself uses (Docker: http://files)
define('WOLF_GALLERY_FILES_INTERNAL_SERVER', 'http://files');
// Optional: storage.max_object_size of the service (default 100 MiB)
define('WOLF_GALLERY_FILES_MAX_BYTES', 100 * 1024 * 1024);
```

On the files service: `bin/console bucket:create gallery --public` and
`bin/console key:create wordpress --bucket=gallery` (key id and secret go into
the constants). `http.cors_allowed_origins` must accept the site origin (the
browser sends `PUT` requests). Without configuration, uploads and imports
answer 503.

Deleting an item deletes its media (and its poster); deleting an album deletes
its items, their media and its cover. Saving an item whose photo was replaced
(or whose URL changed) deletes the previous media. A media still used by another item or as
an album cover is kept, external URLs (YouTube...) are left alone, and only
media of the album itself are touched (`albums/{album_id}/` or the former
`wolf-gallery/{album_id}/` folder). When the storage refuses a deletion, the
item is deleted anyway and the error is logged (`wolf-gallery: media not
deleted`).

The REST routes of albums and items are readable by everyone; creating,
updating and deleting require `manage_options`.

`inc/Files/Signer.php` is a copy of `App\Security\Signer` of the files
application: keep them identical.

## Multiple files

The "Plusieurs fichiers" tab of the item dialog (the default one) sends several
photos and videos one after another, each straight to the files service, then
creates its item, titled after the file name. One progress bar counts the
items done ("12 / 40"), another shows the bytes of the current file. A file
that is rejected (format, size) or fails is listed and the batch goes on;
"Arrêter" aborts the current upload and keeps the items already created.
Limits: 25 MiB per photo, the object size of the files service per video. The ZIP
import also shows the upload progress of the archive.

## ZIP Import

The item dialog accepts photo file uploads, video links or a ZIP containing
photos and videos, including files in subdirectories. Imported files are stored
in the `gallery` bucket of the files service and added to the current album;
they do not create WordPress media-library entries. Titles come from filenames.

Individual photos are uploaded to the same bucket and album prefix. Existing
photos can be kept or replaced while editing.
A newly uploaded photo is removed if saving its gallery item fails. Video links
must use HTTP or HTTPS.

Supported extensions: JPG, JPEG, PNG, GIF, WebP, AVIF, MP4, M4V, MOV, WebM and
OGV, subject to the site's allowed MIME types. Other files and macOS metadata
are skipped. Failed files are listed in the import report; successful files
remain imported.

Limits: 100 media, 500 ZIP entries, 25 MiB per media and 200 MiB of media in
total after decompression. Archives are limited to the WordPress/PHP upload
limit. The import controller validates the upload, ZIP filename extension and
archive size before calling the use case with only `album_id` and `file_path`.
The use case accepts a readable local ZIP path, independently of HTTP uploads.
Unsafe paths inside archives and encrypted media are
rejected. Importing requires both `manage_options` and `upload_files`.

Run the import checks in the running WordPress container:

```sh
docker compose -f ../../../../docker/docker-compose.yml exec -T wordpress \
	php /var/www/html/wp-content/plugins/wolf-gallery/test/import-controller.php
docker compose -f ../../../../docker/docker-compose.yml exec -T wordpress \
	php /var/www/html/wp-content/plugins/wolf-gallery/test/import-items.php
docker compose -f ../../../../docker/docker-compose.yml exec -T wordpress \
	php /var/www/html/wp-content/plugins/wolf-gallery/test/delete-items.php
```

These checks use temporary archives, simulated album persistence and an
in-memory files service (`test/FakeFilesClient.php`).
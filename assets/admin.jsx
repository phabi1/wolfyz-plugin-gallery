import { render, useEffect, useRef, useState } from '@wordpress/element';
import { Button, Notice } from '@wordpress/components';
import AlbumList from './components/album-list';
import AlbumEditor from './components/album-editor';
import { PHOTO_PATTERN, VIDEO_PATTERN, formatSize } from './components/upload-progress';

const api = window.WolfGalleryApi;
const pageUrl = new URL(window.location.href);
const isAlbumPage = pageUrl.searchParams.get('page') === 'wolf_gallery_album' || pageUrl.searchParams.has('album_id');
const initialAlbumId = pageUrl.searchParams.get('album_id');

function albumUrl(albumId) {
    const url = new URL(pageUrl);
    if (albumId) {
        url.searchParams.set('page', 'wolf_gallery_album');
        url.searchParams.set('album_id', albumId);
    } else {
        url.searchParams.set('page', 'wolf_gallery');
        url.searchParams.delete('album_id');
    }
    return url.toString();
}

function emptyAlbumForm() {
    return { id: null, title: '', slug: '', description: '', cover_url: '' };
}

function emptyItemForm(albumId) {
    return {
        id: null,
        album_id: albumId,
        item_type: 'photo',
        title: '',
        description: '',
        media_url: '',
        thumbnail_url: '',
        sort_order: 0,
    };
}

function App() {
    const [albums, setAlbums] = useState([]);
    const [selectedAlbumId, setSelectedAlbumId] = useState(initialAlbumId === 'new' ? '' : initialAlbumId || '');
    const [items, setItems] = useState([]);
    const [albumForm, setAlbumForm] = useState(emptyAlbumForm());
    const [albumDetails, setAlbumDetails] = useState(emptyAlbumForm());
    const [albumDialogOpen, setAlbumDialogOpen] = useState(!selectedAlbumId);
    const [itemForm, setItemForm] = useState(emptyItemForm(0));
    const [photoFile, setPhotoFile] = useState(null);
    const [itemDialogOpen, setItemDialogOpen] = useState(false);
    const [importFile, setImportFile] = useState(null);
    const [importingItems, setImportingItems] = useState(false);
    const [importResult, setImportResult] = useState(null);
    const [importProgress, setImportProgress] = useState(null);
    const [batchFiles, setBatchFiles] = useState([]);
    const [batch, setBatch] = useState(null);
    const batchStop = useRef(null);
    const [loadingAlbums, setLoadingAlbums] = useState(true);
    const [loadingItems, setLoadingItems] = useState(false);
    const [savingAlbum, setSavingAlbum] = useState(false);
    const [savingItem, setSavingItem] = useState(false);
    const [notice, setNotice] = useState(null);
    const [albumPage, setAlbumPage] = useState(1);
    const [albumTotal, setAlbumTotal] = useState(0);
    const [albumPageSize, setAlbumPageSize] = useState(10);
    const [itemPage, setItemPage] = useState(1);
    const [itemTotal, setItemTotal] = useState(0);
    const [itemPageSize, setItemPageSize] = useState(10);
    const [loadingAlbum, setLoadingAlbum] = useState(isAlbumPage && !!selectedAlbumId);
    const [albumLoadFailed, setAlbumLoadFailed] = useState(false);
    const [deletingAlbumId, setDeletingAlbumId] = useState(null);
    const [deletingItemId, setDeletingItemId] = useState(null);

    useEffect(function () {
        if (!isAlbumPage) {
            loadAlbums();
        }
    }, [albumPage]);

    useEffect(function () {
        if (!isAlbumPage || !selectedAlbumId) {
            return;
        }
        let active = true;
        setLoadingAlbum(true);
        api.getAlbum(selectedAlbumId)
            .then(function (album) {
                if (active) {
                    editAlbum(album);
                }
            })
            .catch(function (error) {
                if (active) {
                    setAlbumLoadFailed(true);
                    handleError(error);
                }
            })
            .finally(function () {
                if (active) {
                    setLoadingAlbum(false);
                }
            });
        return function () {
            active = false;
        };
    }, [selectedAlbumId]);

    useEffect(function () {
        if (!selectedAlbumId || loadingAlbum || albumLoadFailed) {
            setItems([]);
            return;
        }
        loadItems(selectedAlbumId);
        setItemForm(emptyItemForm(Number(selectedAlbumId)));
    }, [selectedAlbumId, itemPage, loadingAlbum, albumLoadFailed]);

    function loadAlbums() {
        setLoadingAlbums(true);
        return api.listAlbums(albumPage)
            .then(function (data) {
                setAlbums(data.items || []);
                setAlbumTotal(Number(data.total) || 0);
                setAlbumPageSize(Number(data.size) || 10);
                if (!(data.items || []).length && albumPage > 1) {
                    setAlbumPage(albumPage - 1);
                }
            })
            .catch(handleError)
            .finally(function () {
                setLoadingAlbums(false);
            });
    }

    function loadItems(albumId) {
        setLoadingItems(true);
        return api.listItems(albumId, itemPage)
            .then(function (data) {
                setItems(data.items || []);
                setItemTotal(Number(data.total) || 0);
                setItemPageSize(Number(data.size) || 10);
                if (!(data.items || []).length && itemPage > 1) {
                    setItemPage(itemPage - 1);
                }
            })
            .catch(handleError)
            .finally(function () {
                setLoadingItems(false);
            });
    }

    function handleError(error) {
        const message = (error && error.message) || (error && error.data && error.data.message) || 'Une erreur est survenue.';
        setNotice({ status: 'error', message: message });
    }

    function resetAlbumForm() {
        setAlbumForm(albumDetails);
        setAlbumDialogOpen(false);
        setNotice(null);
    }

    function openAlbumDialog() {
        setAlbumForm(albumDetails);
        setNotice(null);
        setAlbumDialogOpen(true);
    }

    function resetItemForm() {
        setPhotoFile(null);
        setItemForm(emptyItemForm(Number(selectedAlbumId) || 0));
    }

    function changeItemType(itemType) {
        setPhotoFile(null);
        setItemForm({ ...itemForm, item_type: itemType, media_url: '', thumbnail_url: '' });
    }

    function openItemDialog() {
        resetItemForm();
        setImportFile(null);
        setImportResult(null);
        setImportProgress(null);
        setBatchFiles([]);
        setBatch(null);
        setNotice(null);
        setItemDialogOpen(true);
    }

    function closeItemDialog() {
        if (savingItem || importingItems || (batch && batch.running)) {
            return;
        }
        resetItemForm();
        setItemDialogOpen(false);
        setNotice(null);
    }

    function submitImport() {
        if (importingItems || !selectedAlbumId) {
            return;
        }
        if (!importFile || !/\.zip$/i.test(importFile.name)) {
            setNotice({ status: 'error', message: 'Selectionnez un fichier ZIP.' });
            return;
        }
        const maxBytes = window.WolfGalleryAdmin.zipMaxBytes;
        if (importFile.size > maxBytes) {
            setNotice({ status: 'error', message: 'Le ZIP depasse la taille maximale autorisee (' + Math.floor(maxBytes / 1024 / 1024) + ' Mo).' });
            return;
        }
        setImportingItems(true);
        setImportResult(null);
        setNotice(null);
        setImportProgress({ name: importFile.name, loaded: 0, total: importFile.size, processing: false });
        api.importItems(selectedAlbumId, importFile, {
            onProgress: function (loaded, total, finished) {
                setImportProgress({ name: importFile.name, loaded: loaded, total: total || importFile.size, processing: !!finished });
            },
        })
            .then(function (result) {
                setImportResult(result);
                setImportFile(null);
                if (itemPage !== 1) {
                    setItemPage(1);
                    return;
                }
                return loadItems(selectedAlbumId);
            })
            .catch(handleError)
            .finally(function () {
                setImportingItems(false);
                setImportProgress(null);
            });
    }

    function stopBatch() {
        if (batchStop.current) {
            batchStop.current.abort();
        }
        setBatch(function (current) {
            return current ? { ...current, stopping: true } : current;
        });
    }

    // Sends the selected files one after another: upload with byte progress,
    // then item creation. A failure is listed and the batch goes on; stopping
    // aborts the current upload and keeps the items already created.
    async function submitBatch() {
        if (!selectedAlbumId || !batchFiles.length || (batch && batch.running)) {
            return;
        }
        const config = window.WolfGalleryAdmin;
        const albumId = selectedAlbumId;
        const stop = new AbortController();
        batchStop.current = stop;
        const progress = { total: batchFiles.length, done: 0, created: 0, failed: [], current: null, running: true, stopped: false, stopping: false };
        const publish = function () {
            setBatch(function (current) {
                return { ...progress, stopping: !!(current && current.stopping) };
            });
        };
        setNotice(null);
        publish();

        for (let index = 0; index < batchFiles.length; index++) {
            if (stop.signal.aborted) {
                break;
            }
            const file = batchFiles[index];
            const isPhoto = PHOTO_PATTERN.test(file.name);
            const isVideo = VIDEO_PATTERN.test(file.name);
            const maxBytes = isPhoto ? config.photoMaxBytes : config.videoMaxBytes;
            if (!isPhoto && !isVideo) {
                progress.failed.push({ file: file.name, message: 'Format non pris en charge (photos JPG, PNG, GIF, WebP, AVIF ou vidéos MP4, MOV, WebM, OGV).' });
                progress.done++;
                publish();
                continue;
            }
            if (file.size > maxBytes) {
                progress.failed.push({ file: file.name, message: 'Fichier trop volumineux (' + formatSize(maxBytes) + ' maximum).' });
                progress.done++;
                publish();
                continue;
            }

            progress.current = { name: file.name, loaded: 0, total: file.size, processing: false };
            publish();
            let media = null;
            try {
                media = await api.uploadPhoto(albumId, file, {
                    signal: stop.signal,
                    onProgress: function (loaded, total, finished) {
                        progress.current = { name: file.name, loaded: finished ? file.size : loaded, total: total && !finished ? total : file.size, processing: !!finished };
                        publish();
                    },
                });
                await api.createItem(albumId, {
                    item_type: media.item_type || (isPhoto ? 'photo' : 'video'),
                    title: file.name.replace(/\.[^.]+$/, '').replace(/[-_]+/g, ' ').trim() || file.name,
                    description: '',
                    media_url: media.media_url,
                    thumbnail_url: media.thumbnail_url || '',
                    sort_order: itemTotal + index,
                });
                progress.created++;
                progress.done++;
            } catch (error) {
                if (stop.signal.aborted && !media) {
                    break;
                }
                progress.failed.push({ file: file.name, message: (error && error.message) || 'Échec de l’envoi.' });
                progress.done++;
                if (media && media.media_url) {
                    await api.deletePhoto(albumId, media.media_url).catch(function () {});
                }
            }
            progress.current = null;
            publish();
        }

        batchStop.current = null;
        progress.current = null;
        progress.running = false;
        progress.stopped = stop.signal.aborted;
        setBatch({ ...progress });
        setBatchFiles([]);
        if (progress.created) {
            if (itemPage !== 1) {
                setItemPage(1);
            } else {
                loadItems(albumId);
            }
        }
    }

    function submitAlbum() {
        if (!albumForm.title) {
            setNotice({ status: 'error', message: 'Le titre de l\'album est obligatoire.' });
            return;
        }
        const editing = !!albumForm.id;
        const data = {
            title: albumForm.title,
            slug: albumForm.slug,
            description: albumForm.description,
            cover_url: albumForm.cover_url,
        };
        setSavingAlbum(true);
        const saving = editing ? api.updateAlbum(albumForm.id, data) : api.createAlbum(data);
        saving
            .then(function (savedAlbum) {
                if (!editing) {
                    window.location.assign(albumUrl(savedAlbum.id));
                    return;
                }
                setNotice({ status: 'success', message: editing ? 'Album modifie.' : 'Album cree.' });
                editAlbum(savedAlbum);
                setAlbumDialogOpen(false);
            })
            .catch(handleError)
            .finally(function () {
                setSavingAlbum(false);
            });
    }

    function submitItem() {
        if (savingItem || importingItems) {
            return;
        }
        if (!selectedAlbumId) {
            setNotice({ status: 'error', message: 'Selectionnez un album avant d\'ajouter un item.' });
            return;
        }
        if (!itemForm.title) {
            setNotice({ status: 'error', message: 'Le titre est obligatoire.' });
            return;
        }
        const isPhoto = itemForm.item_type === 'photo';
        if (isPhoto && !photoFile && !itemForm.media_url) {
            setNotice({ status: 'error', message: 'Selectionnez une photo.' });
            return;
        }
        if (!isPhoto && !/^https?:\/\//i.test(itemForm.media_url)) {
            setNotice({ status: 'error', message: 'Le lien de la video doit etre une URL HTTP ou HTTPS.' });
            return;
        }
        if (isPhoto && photoFile && !/\.(jpe?g|png|gif|webp|avif)$/i.test(photoFile.name)) {
            setNotice({ status: 'error', message: 'Selectionnez une image JPG, PNG, GIF, WebP ou AVIF.' });
            return;
        }
        if (isPhoto && photoFile && photoFile.size > window.WolfGalleryAdmin.photoMaxBytes) {
            setNotice({ status: 'error', message: 'La photo depasse la taille maximale autorisee.' });
            return;
        }
        const editing = !!itemForm.id;
        const data = {
            item_type: itemForm.item_type,
            title: itemForm.title,
            description: itemForm.description,
            media_url: itemForm.media_url,
            thumbnail_url: itemForm.thumbnail_url,
            sort_order: Number(itemForm.sort_order) || 0,
        };
        let uploadedPhoto = null;
        setSavingItem(true);
        setNotice(null);
        Promise.resolve()
            .then(function () {
                return isPhoto && photoFile ? api.uploadPhoto(selectedAlbumId, photoFile) : null;
            })
            .then(function (media) {
                if (media) {
                    uploadedPhoto = media;
                    if (!media.media_url) {
                        throw new Error('Le fichier televerse n\'est pas une photo valide.');
                    }
                    data.media_url = media.media_url;
                    data.thumbnail_url = media.thumbnail_url || media.media_url;
                }
                return editing ? api.updateItem(selectedAlbumId, itemForm.id, data) : api.createItem(selectedAlbumId, data);
            })
            .then(function () {
                setNotice({ status: 'success', message: editing ? 'Item modifie.' : 'Item cree.' });
                resetItemForm();
                setItemDialogOpen(false);
                if (itemPage !== 1) {
                    setItemPage(1);
                    return;
                }
                return loadItems(selectedAlbumId);
            })
            .catch(async function (error) {
                if (uploadedPhoto && uploadedPhoto.media_url) {
                    try {
                        await api.deletePhoto(selectedAlbumId, uploadedPhoto.media_url);
                    } catch (cleanupError) {
                        handleError({ message: (error.message || 'Echec de la sauvegarde.') + ' La photo televersee n\'a pas pu etre supprimee du stockage.' });
                        return;
                    }
                }
                handleError(error);
            })
            .finally(function () {
                setSavingItem(false);
            });
    }

    function editAlbum(album) {
        const details = {
            id: album.id,
            title: album.title || '',
            slug: album.slug || '',
            description: album.description || '',
            cover_url: album.cover_url || '',
        };
        setAlbumForm(details);
        setAlbumDetails(details);
        setSelectedAlbumId(String(album.id));
    }

    function deleteAlbum(albumId) {
        if (!window.confirm('Supprimer cet album et tous ses items ?')) {
            return;
        }
        setDeletingAlbumId(albumId);
        api.deleteAlbum(albumId)
            .then(function () {
                setNotice({ status: 'success', message: 'Album supprime.' });
                return loadAlbums();
            })
            .catch(handleError)
            .finally(function () {
                setDeletingAlbumId(null);
            });
    }

    function editItem(item) {
        setPhotoFile(null);
        setNotice(null);
        setImportResult(null);
        setItemDialogOpen(true);
        setItemForm({
            id: item.id,
            album_id: item.album_id,
            item_type: item.item_type || 'photo',
            title: item.title || '',
            description: item.description || '',
            media_url: item.media_url || '',
            thumbnail_url: item.thumbnail_url || '',
            sort_order: Number(item.sort_order) || 0,
        });
    }

    function deleteItem(itemId) {
        if (!window.confirm('Supprimer cet item ?')) {
            return;
        }
        setDeletingItemId(itemId);
        api.deleteItem(selectedAlbumId, itemId)
            .then(function () {
                setNotice({ status: 'success', message: 'Item supprime.' });
                if (String(itemForm.id) === String(itemId)) {
                    resetItemForm();
                }
                return loadItems(selectedAlbumId);
            })
            .catch(handleError)
            .finally(function () {
                setDeletingItemId(null);
            });
    }

    function pagination(page, total, size, onChange, loading) {
        const pageCount = Math.max(1, Math.ceil(total / size));
        if (pageCount === 1) {
            return null;
        }
        return (
            <nav className="wolf-gallery-pagination" aria-label="Pagination">
                <Button icon="arrow-left-alt2" label="Page precedente" disabled={loading || page <= 1} onClick={() => onChange(page - 1)} />
                <span>Page {page} / {pageCount}</span>
                <Button icon="arrow-right-alt2" label="Page suivante" disabled={loading || page >= pageCount} onClick={() => onChange(page + 1)} />
            </nav>
        );
    }

    const noticeElement = notice ? (
        <Notice status={notice.status} isDismissible onRemove={() => setNotice(null)}>{notice.message}</Notice>
    ) : null;

    if (!isAlbumPage) {
        return (
            <AlbumList
                albums={albums}
                loading={loadingAlbums}
                deletingAlbumId={deletingAlbumId}
                albumUrl={albumUrl}
                onDelete={deleteAlbum}
                notice={noticeElement}
                pagination={pagination(albumPage, albumTotal, albumPageSize, setAlbumPage, loadingAlbums)}
            />
        );
    }

    return (
        <AlbumEditor
            selectedAlbumId={selectedAlbumId}
            albumForm={albumForm}
            albumDetails={albumDetails}
            albumDialogOpen={albumDialogOpen}
            openAlbumDialog={openAlbumDialog}
            itemForm={itemForm}
            photoFile={photoFile}
            setPhotoFile={setPhotoFile}
            photoMaxBytes={window.WolfGalleryAdmin.photoMaxBytes}
            changeItemType={changeItemType}
            itemDialogOpen={itemDialogOpen}
            openItemDialog={openItemDialog}
            closeItemDialog={closeItemDialog}
            importFile={importFile}
            importMaxBytes={window.WolfGalleryAdmin.zipMaxBytes}
            setImportFile={setImportFile}
            importingItems={importingItems}
            importResult={importResult}
            importProgress={importProgress}
            batchFiles={batchFiles}
            setBatchFiles={setBatchFiles}
            batch={batch}
            submitBatch={submitBatch}
            stopBatch={stopBatch}
            videoMaxBytes={window.WolfGalleryAdmin.videoMaxBytes}
            submitImport={submitImport}
            items={items}
            loadingAlbum={loadingAlbum}
            loadingItems={loadingItems}
            albumLoadFailed={albumLoadFailed}
            savingAlbum={savingAlbum}
            savingItem={savingItem}
            deletingItemId={deletingItemId}
            albumUrl={albumUrl}
            setAlbumForm={setAlbumForm}
            setItemForm={setItemForm}
            submitAlbum={submitAlbum}
            resetAlbumForm={resetAlbumForm}
            submitItem={submitItem}
            editItem={editItem}
            deleteItem={deleteItem}
            notice={noticeElement}
            pagination={pagination(itemPage, itemTotal, itemPageSize, setItemPage, loadingItems)}
        />
    );
}

const mountNode = document.getElementById('wolf-gallery-admin-root');
if (mountNode) {
    render(<App />, mountNode);
}
import { useEffect, useState } from '@wordpress/element';
import {
    Button,
    CardBody,
    CardHeader,
    Flex,
    FlexItem,
    Modal,
    Notice,
    SelectControl,
    Spinner,
    TextControl,
    TextareaControl,
    TabPanel,
} from '@wordpress/components';
import { BatchUpload, FileProgress } from './upload-progress';

export default function AlbumEditor({
    selectedAlbumId,
    albumForm,
    albumDetails,
    albumDialogOpen,
    openAlbumDialog,
    itemForm,
    photoFile,
    setPhotoFile,
    photoMaxBytes,
    changeItemType,
    itemDialogOpen,
    openItemDialog,
    closeItemDialog,
    importFile,
    importMaxBytes,
    setImportFile,
    importingItems,
    importResult,
    importProgress,
    batchFiles,
    setBatchFiles,
    batch,
    submitBatch,
    stopBatch,
    videoMaxBytes,
    submitImport,
    items,
    loadingAlbum,
    loadingItems,
    albumLoadFailed,
    savingAlbum,
    savingItem,
    deletingItemId,
    albumUrl,
    setAlbumForm,
    setItemForm,
    submitAlbum,
    resetAlbumForm,
    submitItem,
    editItem,
    deleteItem,
    notice,
    pagination,
}) {
    const [photoPreview, setPhotoPreview] = useState('');
    useEffect(() => {
        if (!photoFile) {
            setPhotoPreview('');
            return;
        }
        const url = URL.createObjectURL(photoFile);
        setPhotoPreview(url);
        return () => URL.revokeObjectURL(url);
    }, [photoFile]);
    const batchRunning = !!(batch && batch.running);
    const busy = savingItem || importingItems || batchRunning;

    return (
        <div className="wolf-gallery-admin">
            <Button icon="arrow-left-alt2" href={albumUrl()}>Tous les albums</Button>
            <div className="wolf-gallery-heading">
                <h2>{albumDetails.id ? albumDetails.title : 'Nouvel album'}</h2>
                <Button
                    variant="secondary"
                    icon={albumDetails.id ? 'edit' : 'plus-alt2'}
                    disabled={loadingAlbum || albumLoadFailed || savingAlbum}
                    onClick={openAlbumDialog}
                >
                    {albumDetails.id ? 'Modifier les informations' : 'Creer un album'}
                </Button>
            </div>
            {!albumDialogOpen && !itemDialogOpen ? notice : null}
            {loadingAlbum ? <Spinner /> : null}
            {albumDialogOpen && !loadingAlbum && !albumLoadFailed ? (
                <Modal
                    title={albumForm.id ? 'Modifier les informations de l\'album' : 'Nouvel album'}
                    onRequestClose={savingAlbum ? () => {} : resetAlbumForm}
                    isDismissible={!savingAlbum}
                    shouldCloseOnEsc={!savingAlbum}
                    shouldCloseOnClickOutside={!savingAlbum}
                    size="medium"
                >
                    {notice}
                    <form onSubmit={(event) => { event.preventDefault(); submitAlbum(); }}>
                        <fieldset disabled={savingAlbum} className="wolf-gallery-fields">
                                <TextControl
                                    label="Titre"
                                    value={albumForm.title}
                                    onChange={(title) => setAlbumForm({ ...albumForm, title })}
                                />
                                <TextControl
                                    label="Slug"
                                    value={albumForm.slug}
                                    onChange={(slug) => setAlbumForm({ ...albumForm, slug })}
                                />
                                <TextControl
                                    label="URL image de couverture"
                                    value={albumForm.cover_url}
                                    onChange={(cover_url) => setAlbumForm({ ...albumForm, cover_url })}
                                />
                                <TextareaControl
                                    label="Description"
                                    value={albumForm.description}
                                    onChange={(description) => setAlbumForm({ ...albumForm, description })}
                                />
                                <Flex gap={2}>
                                    <FlexItem>
                                        <Button type="submit" variant="primary" icon="saved" disabled={savingAlbum} isBusy={savingAlbum}>
                                            {albumForm.id ? 'Enregistrer' : 'Creer'}
                                        </Button>
                                    </FlexItem>
                                    <FlexItem>
                                        <Button variant="secondary" onClick={resetAlbumForm}>Annuler</Button>
                                    </FlexItem>
                                </Flex>
                        </fieldset>
                    </form>
                </Modal>
            ) : null}
            {selectedAlbumId && !loadingAlbum && !albumLoadFailed ? (
                <fieldset className="wolf-gallery-fields" disabled={savingItem || importingItems}>
                    <section className="wolf-gallery-section">
                        <CardHeader>
                            <strong>Items de l'album</strong>
                            <Button variant="primary" icon="plus-alt2" onClick={openItemDialog}>Ajouter des items</Button>
                        </CardHeader>
                        <CardBody>
                            {loadingItems ? <Spinner /> : (
                                <div className="wolf-gallery-items">
                                    {items.length === 0 ? <p>Aucun item pour cet album.</p> : items.map((item) => (
                                        <article key={item.id} className="wolf-gallery-item">
                                            <CardBody>
                                                {item.thumbnail_url || item.item_type === 'photo' ? (
                                                    <img src={item.thumbnail_url || item.media_url} alt="" className="wolf-gallery-thumbnail" loading="lazy" />
                                                ) : null}
                                                <a href={item.media_url} target="_blank" rel="noopener noreferrer">{item.title}</a>
                                                <p>{item.item_type === 'video' ? 'Video' : 'Photo'}</p>
                                                <Flex gap={2}>
                                                    <FlexItem>
                                                        <Button variant="secondary" icon="edit" size="small" onClick={() => editItem(item)}>Modifier</Button>
                                                    </FlexItem>
                                                    <FlexItem>
                                                        <Button
                                                            isDestructive
                                                            icon="trash"
                                                            disabled={deletingItemId !== null}
                                                            isBusy={deletingItemId === item.id}
                                                            size="small"
                                                            onClick={() => deleteItem(item.id)}
                                                        >
                                                            Supprimer
                                                        </Button>
                                                    </FlexItem>
                                                </Flex>
                                            </CardBody>
                                        </article>
                                    ))}
                                </div>
                            )}
                            {pagination}
                        </CardBody>
                    </section>
                </fieldset>
            ) : null}
            {itemDialogOpen && selectedAlbumId ? (
                <Modal
                    title={itemForm.id ? 'Modifier un item' : 'Ajouter des items'}
                    onRequestClose={closeItemDialog}
                    isDismissible={!busy}
                    shouldCloseOnEsc={!busy}
                    shouldCloseOnClickOutside={!busy}
                    size="medium"
                >
                    {notice}
                    <fieldset className="wolf-gallery-fields" disabled={savingItem || importingItems}>
                        <TabPanel initialTabName={itemForm.id ? 'manual' : 'batch'} tabs={itemForm.id ? [{ name: 'manual', title: 'Item' }] : [
                            { name: 'batch', title: 'Plusieurs fichiers', disabled: importingItems || savingItem },
                            { name: 'manual', title: 'Photo ou video', disabled: batchRunning || importingItems },
                            { name: 'zip', title: 'Import ZIP', disabled: batchRunning || savingItem },
                        ]}>
                            {(tab) => tab.name === 'batch' ? (
                                <BatchUpload
                                    files={batchFiles}
                                    setFiles={setBatchFiles}
                                    batch={batch}
                                    photoMaxBytes={photoMaxBytes}
                                    videoMaxBytes={videoMaxBytes}
                                    onStart={submitBatch}
                                    onStop={stopBatch}
                                    onClose={closeItemDialog}
                                />
                            ) : tab.name === 'zip' ? (
                                <form onSubmit={(event) => { event.preventDefault(); submitImport(); }}>
                                    <label htmlFor="wolf-gallery-archive">Archive ZIP ({Math.floor(importMaxBytes / 1024 / 1024)} Mo maximum)</label>
                                    <input
                                        key={importResult ? 'imported' : 'select'}
                                        id="wolf-gallery-archive"
                                        className="wolf-gallery-zip-upload"
                                        type="file"
                                        accept=".zip,application/zip"
                                        onChange={(event) => setImportFile(event.target.files[0] || null)}
                                    />
                                    {importProgress ? <div role="status" aria-live="polite"><FileProgress {...importProgress} /></div> : null}
                                    {importResult ? (
                                        <div role="status">
                                            <Notice status={importResult.errors.length || importResult.skipped || !importResult.imported ? 'warning' : 'success'} isDismissible={false}>
                                                {importResult.imported} item(s) importe(s), {importResult.skipped} fichier(s) ignore(s), {importResult.errors.length} echec(s).
                                            </Notice>
                                            {importResult.errors.length ? <ul>{importResult.errors.map((error, index) => (
                                                <li key={index}>{error.file} : {error.message}</li>
                                            ))}</ul> : null}
                                        </div>
                                    ) : null}
                                    <Flex gap={2}>
                                        <Button type="submit" variant="primary" icon="upload" isBusy={importingItems} disabled={!importFile || importingItems}>
                                            Importer
                                        </Button>
                                        <Button variant="secondary" onClick={closeItemDialog}>Fermer</Button>
                                    </Flex>
                                </form>
                            ) : (
                            <form onSubmit={(event) => { event.preventDefault(); submitItem(); }}>
                            <SelectControl
                                label="Type"
                                value={itemForm.item_type}
                                options={[
                                    { label: 'Photo', value: 'photo' },
                                    { label: 'Video', value: 'video' },
                                ]}
                                onChange={changeItemType}
                            />
                            <TextControl
                                label="Titre"
                                value={itemForm.title}
                                onChange={(title) => setItemForm({ ...itemForm, title })}
                            />
                            {itemForm.item_type === 'photo' ? (
                                <>
                                    <label htmlFor="wolf-gallery-photo">
                                        {itemForm.media_url ? 'Remplacer la photo' : 'Photo'} ({Math.floor(photoMaxBytes / 1024 / 1024)} Mo maximum)
                                    </label>
                                    <input
                                        id="wolf-gallery-photo"
                                        className="wolf-gallery-photo-upload"
                                        type="file"
                                        accept="image/jpeg,image/png,image/gif,image/webp,image/avif"
                                        onChange={(event) => setPhotoFile(event.target.files[0] || null)}
                                    />
                                    {photoPreview || itemForm.media_url ? (
                                        <img src={photoPreview || itemForm.media_url} alt="Apercu de la photo" className="wolf-gallery-thumbnail" />
                                    ) : null}
                                </>
                            ) : (
                                <>
                                    <TextControl
                                        label="Lien de la video"
                                        type="url"
                                        value={itemForm.media_url}
                                        onChange={(media_url) => setItemForm({ ...itemForm, media_url })}
                                    />
                                    <TextControl
                                        label="URL miniature"
                                        type="url"
                                        value={itemForm.thumbnail_url}
                                        onChange={(thumbnail_url) => setItemForm({ ...itemForm, thumbnail_url })}
                                    />
                                </>
                            )}
                            <TextControl
                                label="Ordre"
                                type="number"
                                value={String(itemForm.sort_order)}
                                onChange={(value) => setItemForm({ ...itemForm, sort_order: Number(value) || 0 })}
                            />
                            <TextareaControl
                                label="Description"
                                value={itemForm.description}
                                onChange={(description) => setItemForm({ ...itemForm, description })}
                            />
                            <Flex gap={2}>
                                <FlexItem>
                                    <Button type="submit" variant="primary" icon="saved" disabled={savingItem || loadingItems} isBusy={savingItem}>
                                        {itemForm.id ? 'Enregistrer' : 'Creer'}
                                    </Button>
                                </FlexItem>
                                <FlexItem>
                                    <Button variant="secondary" onClick={closeItemDialog}>Annuler</Button>
                                </FlexItem>
                            </Flex>
                            </form>
                            )}
                        </TabPanel>
                    </fieldset>
                </Modal>
            ) : null}
        </div>
    );
}
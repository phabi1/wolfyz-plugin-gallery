import { Button, Spinner } from '@wordpress/components';

export default function AlbumList({
    albums,
    loading,
    deletingAlbumId,
    albumUrl,
    onDelete,
    notice,
    pagination,
}) {
    return (
        <div className="wolf-gallery-admin">
            <div className="wolf-gallery-heading">
                <h2>Albums</h2>
                <Button variant="primary" icon="plus-alt2" href={albumUrl('new')}>
                    Nouvel album
                </Button>
            </div>
            {notice}
            {loading ? <Spinner /> : albums.length === 0 ? (
                <p>Aucun album pour le moment.</p>
            ) : (
                <ul className="wolf-gallery-albums">
                    {albums.map((album) => (
                        <li key={album.id} className="wolf-gallery-album">
                            <a className="wolf-gallery-album-link" href={albumUrl(album.id)}>
                                <div className="wolf-gallery-album-cover">
                                    {album.cover_url ? (
                                        <img src={album.cover_url} alt="" className="wolf-gallery-cover" loading="lazy" />
                                    ) : (
                                        <span className="dashicons dashicons-format-gallery" aria-hidden="true" />
                                    )}
                                </div>
                                <h3>{album.title}</h3>
                            </a>
                            <p className="wolf-gallery-description">{album.description || ''}</p>
                            <div className="wolf-gallery-actions">
                                <Button icon="edit" label={'Modifier ' + album.title} href={albumUrl(album.id)} />
                                <Button
                                    icon="trash"
                                    label={'Supprimer ' + album.title}
                                    isDestructive
                                    disabled={deletingAlbumId !== null}
                                    isBusy={deletingAlbumId === album.id}
                                    onClick={() => onDelete(album.id)}
                                />
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            {pagination}
        </div>
    );
}
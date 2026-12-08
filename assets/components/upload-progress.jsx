import { Button, Flex, Notice } from '@wordpress/components';

export const PHOTO_PATTERN = /\.(jpe?g|png|gif|webp|avif)$/i;
export const VIDEO_PATTERN = /\.(mp4|m4v|mov|webm|ogv)$/i;

export function formatSize(bytes) {
    const megabytes = bytes / 1024 / 1024;
    if (megabytes < 0.1) {
        return Math.max(1, Math.round(bytes / 1024)) + ' Ko';
    }
    return megabytes.toLocaleString('fr-FR', { maximumFractionDigits: 1 }) + ' Mo';
}

export function ProgressBar({ label, value, max, detail, indeterminate }) {
    const percent = max > 0 ? Math.min(100, Math.round((value / max) * 100)) : 0;
    return (
        <div className="wolf-gallery-progress">
            <div className="wolf-gallery-progress-label">
                <span>{label}</span>
                <span>{detail !== undefined ? detail : percent + ' %'}</span>
            </div>
            <div
                className={'wolf-gallery-progress-track' + (indeterminate ? ' is-indeterminate' : '')}
                role="progressbar"
                aria-label={label}
                aria-valuemin={0}
                aria-valuemax={100}
                aria-valuenow={indeterminate ? undefined : percent}
            >
                <div className="wolf-gallery-progress-fill" style={{ width: indeterminate ? undefined : percent + '%' }} />
            </div>
        </div>
    );
}

export function FileProgress({ name, loaded, total, processing }) {
    if (processing) {
        return <ProgressBar label={name} detail="Traitement…" indeterminate />;
    }
    return (
        <ProgressBar
            label={name}
            value={loaded}
            max={total}
            detail={formatSize(loaded) + ' / ' + formatSize(total) + ' (' + (total > 0 ? Math.min(100, Math.round((loaded / total) * 100)) : 0) + ' %)'}
        />
    );
}

export function BatchUpload({ files, setFiles, batch, photoMaxBytes, videoMaxBytes, onStart, onStop, onClose }) {
    const running = !!(batch && batch.running);
    const totalSize = files.reduce((sum, file) => sum + file.size, 0);

    return (
        <form onSubmit={(event) => { event.preventDefault(); onStart(); }}>
            <label htmlFor="wolf-gallery-batch">
                Photos ({formatSize(photoMaxBytes)} maximum) et vidéos ({formatSize(videoMaxBytes)} maximum)
            </label>
            <input
                key={batch && !running ? 'done' : 'select'}
                id="wolf-gallery-batch"
                className="wolf-gallery-batch-upload"
                type="file"
                multiple
                disabled={running}
                accept="image/jpeg,image/png,image/gif,image/webp,image/avif,video/mp4,video/quicktime,video/webm,video/ogg,.m4v,.mov,.ogv"
                onChange={(event) => setFiles(Array.from(event.target.files || []))}
            />
            {files.length && !batch ? (
                <p className="wolf-gallery-batch-summary">{files.length} fichier(s) sélectionné(s), {formatSize(totalSize)} au total.</p>
            ) : null}
            {batch ? (
                <div className="wolf-gallery-batch" role="status" aria-live="polite">
                    <ProgressBar
                        label="Items envoyés"
                        value={batch.done}
                        max={batch.total}
                        detail={batch.done + ' / ' + batch.total}
                    />
                    {batch.current ? <FileProgress {...batch.current} /> : null}
                    {!running ? (
                        <Notice status={batch.failed.length || batch.stopped ? 'warning' : 'success'} isDismissible={false}>
                            {batch.stopped ? 'Envoi arrêté. ' : ''}
                            {batch.created} item(s) ajouté(s), {batch.failed.length} échec(s)
                            {batch.stopped && batch.total > batch.done ? ', ' + (batch.total - batch.done) + ' non envoyé(s)' : ''}.
                        </Notice>
                    ) : null}
                    {batch.failed.length ? (
                        <ul className="wolf-gallery-batch-errors">
                            {batch.failed.map((error, index) => (
                                <li key={index}><strong>{error.file}</strong> : {error.message}</li>
                            ))}
                        </ul>
                    ) : null}
                </div>
            ) : null}
            <Flex gap={2} justify="flex-start">
                {running ? (
                    <Button variant="secondary" isDestructive icon="dismiss" onClick={onStop} disabled={batch.stopping}>
                        Arrêter
                    </Button>
                ) : (
                    <>
                        <Button type="submit" variant="primary" icon="upload" disabled={!files.length}>
                            Envoyer {files.length ? files.length + ' fichier(s)' : ''}
                        </Button>
                        <Button variant="secondary" onClick={onClose}>Fermer</Button>
                    </>
                )}
            </Flex>
        </form>
    );
}

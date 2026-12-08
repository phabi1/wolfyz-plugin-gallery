( function ( wp ) {
	const apiFetch = wp.apiFetch;
	const config = window.WolfGalleryAdmin || {};
	const apiBase = config.restBase || '/wp-json/wolf-gallery/v1';

	if ( config.nonce ) {
		apiFetch.use( apiFetch.createNonceMiddleware( config.nonce ) );
	}

	function request( path, options ) {
		return apiFetch(
			Object.assign( { url: apiBase + path }, options || {} )
		);
	}

	// apiFetch is fetch-based and can't report upload progress: uploads go
	// through XMLHttpRequest, with the same nonce and error shape.
	function send( method, url, body, headers, options ) {
		const { onProgress, signal } = options || {};
		return new Promise( ( resolve, reject ) => {
			const xhr = new window.XMLHttpRequest();
			xhr.open( method, url );
			xhr.setRequestHeader( 'Accept', 'application/json' );
			Object.keys( headers ).forEach( ( name ) =>
				xhr.setRequestHeader( name, headers[ name ] )
			);
			if ( onProgress ) {
				xhr.upload.onprogress = ( event ) => {
					onProgress(
						event.loaded,
						event.lengthComputable ? event.total : 0
					);
				};
				xhr.upload.onload = () => onProgress( 1, 1, true );
			}
			xhr.onload = () => {
				let data = null;
				try {
					data = JSON.parse( xhr.responseText );
				} catch {}
				if ( xhr.status >= 200 && xhr.status < 300 && data ) {
					resolve( data );
					return;
				}
				// WordPress errors carry "message", the files service "error.message"
				const message =
					data &&
					( data.message || ( data.error && data.error.message ) );
				reject(
					message
						? {
								code: data.code || 'wolf_gallery_upload_failed',
								message,
							}
						: {
								code: 'wolf_gallery_upload_failed',
								message:
									xhr.status === 413
										? 'Fichier trop volumineux pour le serveur.'
										: 'Erreur serveur (' +
											xhr.status +
											').',
							}
				);
			};
			xhr.onerror = () =>
				reject( {
					code: 'wolf_gallery_network',
					message: 'Erreur réseau pendant l’envoi.',
				} );
			xhr.onabort = () =>
				reject( {
					code: 'wolf_gallery_aborted',
					message: 'Envoi annulé.',
				} );
			if ( signal ) {
				if ( signal.aborted ) {
					xhr.abort();
					return;
				}
				signal.addEventListener( 'abort', () => xhr.abort() );
			}
			xhr.send( body );
		} );
	}

	function upload( path, body, options ) {
		return send(
			'POST',
			apiBase + path,
			body,
			config.nonce ? { 'X-WP-Nonce': config.nonce } : {},
			options
		);
	}

	window.WolfGalleryApi = {
		listAlbums( page ) {
			return request( '/albums?page=' + ( page || 1 ), {
				method: 'GET',
			} );
		},
		getAlbum( albumId ) {
			return request( '/albums/' + albumId, { method: 'GET' } );
		},
		createAlbum( data ) {
			return request( '/albums', { method: 'POST', data } );
		},
		updateAlbum( albumId, data ) {
			return request( '/albums/' + albumId, {
				method: 'PUT',
				data,
			} );
		},
		deleteAlbum( albumId ) {
			return request( '/albums/' + albumId, { method: 'DELETE' } );
		},
		listItems( albumId, page ) {
			return request(
				'/albums/' +
					albumId +
					'/items?page=' +
					( page || 1 ) +
					'&filters=' +
					encodeURIComponent( 'album_id:eq:' + albumId ),
				{ method: 'GET' }
			);
		},
		createItem( albumId, data ) {
			return request( '/albums/' + albumId + '/items', {
				method: 'POST',
				data: Object.assign( {}, data, {
					album_id: Number( albumId ),
				} ),
			} );
		},
		// The file goes straight from the browser to the files service, with
		// a URL presigned by WordPress for this album and content type.
		uploadPhoto( albumId, file, options ) {
			return request( '/albums/' + albumId + '/items/upload-url', {
				method: 'POST',
				data: { filename: file.name, size: file.size },
			} ).then( ( target ) => {
				if ( options && options.signal && options.signal.aborted ) {
					throw {
						code: 'wolf_gallery_aborted',
						message: 'Envoi annulé.',
					};
				}
				return send(
					'PUT',
					target.upload_url,
					file,
					{ 'Content-Type': target.content_type },
					options
				).then( () => ( {
					media_url: target.media_url,
					thumbnail_url: target.thumbnail_url,
					item_type: target.item_type,
				} ) );
			} );
		},
		deletePhoto( albumId, mediaUrl ) {
			return request( '/albums/' + albumId + '/items/upload', {
				method: 'DELETE',
				data: { media_url: mediaUrl },
			} );
		},
		importItems( albumId, file, options ) {
			const body = new FormData();
			body.append( 'archive', file );
			return upload(
				'/albums/' + albumId + '/items/import',
				body,
				options
			);
		},
		updateItem( albumId, itemId, data ) {
			return request( '/albums/' + albumId + '/items/' + itemId, {
				method: 'PUT',
				data,
			} );
		},
		deleteItem( albumId, itemId ) {
			return request( '/albums/' + albumId + '/items/' + itemId, {
				method: 'DELETE',
			} );
		},
	};
} )( window.wp );

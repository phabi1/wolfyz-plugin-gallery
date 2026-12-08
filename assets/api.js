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
	function upload( path, body, options ) {
		const { onProgress, signal } = options || {};
		return new Promise( ( resolve, reject ) => {
			const xhr = new window.XMLHttpRequest();
			xhr.open( 'POST', apiBase + path );
			xhr.setRequestHeader( 'Accept', 'application/json' );
			if ( config.nonce ) {
				xhr.setRequestHeader( 'X-WP-Nonce', config.nonce );
			}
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
				reject(
					data && data.message
						? data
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
		uploadPhoto( albumId, file, options ) {
			const body = new FormData();
			body.append( 'file', file );
			return upload(
				'/albums/' + albumId + '/items/upload',
				body,
				options
			);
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

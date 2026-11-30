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
		uploadPhoto( albumId, file ) {
			const body = new FormData();
			body.append( 'file', file );
			return request( '/albums/' + albumId + '/items/upload', {
				method: 'POST',
				body,
			} );
		},
		deletePhoto( albumId, mediaUrl ) {
			return request( '/albums/' + albumId + '/items/upload', {
				method: 'DELETE',
				data: { media_url: mediaUrl },
			} );
		},
		importItems( albumId, file ) {
			const body = new FormData();
			body.append( 'archive', file );
			return request( '/albums/' + albumId + '/items/import', {
				method: 'POST',
				body,
			} );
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

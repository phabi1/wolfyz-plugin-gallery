document
	.querySelectorAll( '.wolf-gallery-block-items[data-load-url]' )
	.forEach( ( grid ) => {
		// The albums and album blocks share this script: bind each grid once.
		if ( grid.dataset.wolfGalleryBound ) {
			return;
		}
		grid.dataset.wolfGalleryBound = '1';
		const loadButton = grid.querySelector(
			'.wolf-gallery-block-load-more button'
		);
		if ( ! loadButton ) {
			return;
		}

		let loading = false;
		let observer;
		const loadNextBatch = async () => {
			if ( loading || loadButton.disabled ) {
				return;
			}

			loading = true;
			loadButton.disabled = true;
			loadButton.textContent = loadButton.dataset.loadingLabel;

			try {
				const url = new URL( grid.dataset.loadUrl );
				url.searchParams.set( 'offset', grid.dataset.offset );
				url.searchParams.set( 'show_title', grid.dataset.showTitle );
				url.searchParams.set(
					'show_description',
					grid.dataset.showDescription
				);
				const response = await fetch( url, {
					credentials: 'same-origin',
				} );
				if ( ! response.ok ) {
					throw new Error(
						`Gallery items request failed: ${ response.status }`
					);
				}

				const result = await response.json();
				if (
					typeof result.html !== 'string' ||
					typeof result.has_more !== 'boolean' ||
					! Number.isInteger( result.next_offset )
				) {
					throw new Error( 'Gallery items response is invalid.' );
				}

				const template = document.createElement( 'template' );
				template.innerHTML = result.html;
				const loadMore = loadButton.closest(
					'.wolf-gallery-block-load-more'
				);
				grid.insertBefore( template.content, loadMore );
				grid.dataset.offset = String( result.next_offset );

				if ( ! result.has_more ) {
					observer?.unobserve( loadButton );
					loadMore.remove();
				} else {
					loadButton.disabled = false;
					loadButton.textContent = loadButton.dataset.loadMoreLabel;
				}
			} catch {
				loadButton.disabled = false;
				loadButton.textContent = loadButton.dataset.errorLabel;
			} finally {
				loading = false;
			}
		};

		loadButton.addEventListener( 'click', loadNextBatch );

		if ( 'IntersectionObserver' in window ) {
			observer = new window.IntersectionObserver(
				( entries ) => {
					if ( entries.some( ( entry ) => entry.isIntersecting ) ) {
						loadNextBatch();
					}
				},
				{ rootMargin: '300px' }
			);
			observer.observe( loadButton );
		}
	} );

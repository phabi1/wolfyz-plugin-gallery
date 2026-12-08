import { __ } from '@wordpress/i18n';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, RangeControl, ToggleControl } from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';
import { EntitySelect, useAlbums } from '../shared/editor';

export default function Edit( { attributes, setAttributes } ) {
	const { albumId, useUrlAlbum, limit, columns, showTitle, showDescription } =
		attributes;
	const albums = useAlbums();
	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Album', 'wolf-gallery' ) }>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Album depuis l’URL (wolf_album)',
							'wolf-gallery'
						) }
						help={ __(
							'Affiche l’album ouvert depuis un bloc Albums ; l’album choisi ci-dessous sert par défaut.',
							'wolf-gallery'
						) }
						checked={ useUrlAlbum }
						onChange={ ( value ) =>
							setAttributes( { useUrlAlbum: value } )
						}
					/>
					<EntitySelect
						label={
							useUrlAlbum
								? __( 'Album par défaut', 'wolf-gallery' )
								: __( 'Album', 'wolf-gallery' )
						}
						value={ albumId }
						entities={ albums.items }
						loading={ albums.loading }
						onChange={ ( value ) =>
							setAttributes( { albumId: value } )
						}
					/>
				</PanelBody>
				<PanelBody title={ __( 'Affichage', 'wolf-gallery' ) }>
					<RangeControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Colonnes', 'wolf-gallery' ) }
						value={ columns }
						min={ 1 }
						max={ 6 }
						onChange={ ( value ) =>
							setAttributes( { columns: value || 3 } )
						}
					/>
					<RangeControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Nombre d’items (0 = tous)',
							'wolf-gallery'
						) }
						value={ limit }
						min={ 0 }
						max={ 100 }
						onChange={ ( value ) =>
							setAttributes( { limit: value || 0 } )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Afficher les titres', 'wolf-gallery' ) }
						checked={ showTitle }
						onChange={ ( value ) =>
							setAttributes( { showTitle: value } )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Afficher les descriptions',
							'wolf-gallery'
						) }
						checked={ showDescription }
						onChange={ ( value ) =>
							setAttributes( { showDescription: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<div { ...useBlockProps() }>
				<ServerSideRender
					block="wolf-gallery/album"
					attributes={ attributes }
				/>
			</div>
		</>
	);
}

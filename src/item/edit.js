import { __ } from '@wordpress/i18n';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, ToggleControl } from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';
import { EntitySelect, useAlbums, useItems } from '../shared/editor';

export default function Edit( { attributes, setAttributes } ) {
	const { albumId, itemId, showTitle, showDescription } = attributes;
	const albums = useAlbums();
	const items = useItems( albumId );
	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Item', 'wolf-gallery' ) }>
					<EntitySelect
						label={ __( 'Album', 'wolf-gallery' ) }
						value={ albumId }
						entities={ albums.items }
						loading={ albums.loading }
						onChange={ ( value ) =>
							setAttributes( { albumId: value, itemId: 0 } )
						}
					/>
					{ albumId ? (
						<EntitySelect
							label={ __( 'Photo ou vidéo', 'wolf-gallery' ) }
							value={ itemId }
							entities={ items.items }
							loading={ items.loading }
							onChange={ ( value ) =>
								setAttributes( { itemId: value } )
							}
						/>
					) : null }
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Afficher le titre', 'wolf-gallery' ) }
						checked={ showTitle }
						onChange={ ( value ) =>
							setAttributes( { showTitle: value } )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Afficher la description',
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
					block="wolf-gallery/item"
					attributes={ attributes }
				/>
			</div>
		</>
	);
}

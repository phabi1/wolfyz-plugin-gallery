import { __ } from '@wordpress/i18n';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	PanelBody,
	RangeControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';

export default function Edit( { attributes, setAttributes } ) {
	const { columns, limit, showTitle, showDescription, albumPageUrl } =
		attributes;
	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Réglages', 'wolf-gallery' ) }>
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
						label={ __( 'Nombre d’albums', 'wolf-gallery' ) }
						value={ limit }
						min={ 1 }
						max={ 100 }
						onChange={ ( value ) =>
							setAttributes( { limit: value || 12 } )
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
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="url"
						label={ __( 'Page de l’album', 'wolf-gallery' ) }
						help={ __(
							'Vide : l’album s’ouvre sur cette page. Sinon, page contenant un bloc Album en mode « Album depuis l’URL ».',
							'wolf-gallery'
						) }
						value={ albumPageUrl }
						onChange={ ( value ) =>
							setAttributes( { albumPageUrl: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<div { ...useBlockProps() }>
				<ServerSideRender
					block="wolf-gallery/albums"
					attributes={ attributes }
				/>
			</div>
		</>
	);
}

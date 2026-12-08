import apiFetch from '@wordpress/api-fetch';
import { useEffect, useState } from '@wordpress/element';
import { SelectControl, Spinner } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

function useList( path ) {
	const [ state, setState ] = useState( { items: [], loading: !! path } );
	useEffect( () => {
		if ( ! path ) {
			setState( { items: [], loading: false } );
			return;
		}
		let active = true;
		setState( ( current ) => ( { ...current, loading: true } ) );
		apiFetch( { path } )
			.then(
				( data ) =>
					active &&
					setState( { items: data.items || [], loading: false } )
			)
			.catch( () => active && setState( { items: [], loading: false } ) );
		return () => {
			active = false;
		};
	}, [ path ] );
	return state;
}

export function useAlbums() {
	return useList( '/wolf-gallery/v1/albums?size=100' );
}

export function useItems( albumId ) {
	return useList(
		albumId
			? `/wolf-gallery/v1/albums/${ albumId }/items?size=100&filters=${ encodeURIComponent( `album_id:eq:${ albumId }` ) }`
			: null
	);
}

export function EntitySelect( {
	label,
	value,
	entities,
	loading,
	onChange,
	placeholder,
	help,
} ) {
	if ( loading ) {
		return <Spinner />;
	}
	return (
		<SelectControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={ label }
			help={ help }
			value={ String( value || 0 ) }
			options={ [
				{
					label: placeholder || __( '— Choisir —', 'wolf-gallery' ),
					value: '0',
				},
				...entities.map( ( entity ) => ( {
					label: entity.title || `#${ entity.id }`,
					value: String( entity.id ),
				} ) ),
			] }
			onChange={ ( selected ) => onChange( Number( selected ) || 0 ) }
		/>
	);
}

/**
 * Goo Forms — editor block: pick a form; the server renders it on the site.
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { Placeholder, SelectControl, Spinner } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';

function Edit( { attributes, setAttributes } ) {
	const [ forms, setForms ] = useState( null );
	useEffect( () => {
		apiFetch( { path: '/goo-forms/v1/forms' } )
			.then( setForms )
			.catch( () => setForms( [] ) );
	}, [] );
	return (
		<div { ...useBlockProps() }>
			<Placeholder icon="feedback" label="Goo Forms">
				{ forms === null ? (
					<Spinner />
				) : (
					<SelectControl
						__nextHasNoMarginBottom
						value={ String( attributes.formId || 0 ) }
						options={ [
							{ value: '0', label: '—' },
							...forms.map( ( f ) => ( {
								value: String( f.id ),
								label: `${ f.title } (#${ f.id })`,
							} ) ),
						] }
						onChange={ ( v ) =>
							setAttributes( {
								formId: parseInt( v, 10 ) || 0,
							} )
						}
					/>
				) }
			</Placeholder>
		</div>
	);
}

registerBlockType( 'goo-forms/form', {
	edit: Edit,
	save: () => null,
} );

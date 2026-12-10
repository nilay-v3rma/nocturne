/**
 * "Details" panel and publishing checklist for festival content.
 * Plain JavaScript on purpose: no build step is needed.
 */
( function ( wp ) {
	'use strict';

	const { createElement: el, Fragment, useEffect, useState } = wp.element;
	const { dispatch, select: read, useSelect } = wp.data;
	const { useEntityProp, useEntityRecords } = wp.coreData;
	const { decodeEntities } = wp.htmlEntities;
	const { __ } = wp.i18n;
	const {
		CheckboxControl, SearchControl, SelectControl, Spinner,
		TextControl, TextareaControl, ToggleControl,
	} = wp.components;
	const { PluginDocumentSettingPanel, PluginPrePublishPanel } = wp.editor;
	const fields = window.nocturneFields;

	function FilmPicker( { label, value, onChange } ) {
		const [ search, setSearch ] = useState( '' );
		const { records, isResolving } = useEntityRecords( 'postType', 'nct_film', {
			per_page: -1, orderby: 'title', order: 'asc', status: 'publish', _fields: 'id,title',
		} );
		const matches = ( records || [] ).filter( ( film ) =>
			decodeEntities( film.title.rendered ).toLowerCase().includes( search.toLowerCase() )
		);
		const toggle = ( id, on ) => onChange( on ? [ ...value, id ] : value.filter( ( v ) => v !== id ) );

		return el( 'fieldset', null,
			el( 'legend', { style: { marginBottom: 8 } }, label ),
			el( SearchControl, {
				label: __( 'Search films', 'nocturne-core' ), value: search, onChange: setSearch,
			} ),
			isResolving && el( Spinner ),
			el( 'div', { style: { display: 'grid', gap: 8, maxHeight: 220, overflowY: 'auto', padding: 4 } },
				matches.map( ( film ) => el( CheckboxControl, {
					key: film.id,
					label: decodeEntities( film.title.rendered ),
					checked: value.includes( film.id ),
					onChange: ( on ) => toggle( film.id, on ),
				} ) )
			)
		);
	}

	function LinkList( { value, ...props } ) {
		// Keep the raw text so blank lines survive while typing.
		const [ text, setText ] = useState( value.join( '\n' ) );
		return el( TextareaControl, {
			...props,
			value: text,
			onChange: ( next ) => {
				setText( next );
				props.onChange( next.split( '\n' ).map( ( s ) => s.trim() ).filter( Boolean ) );
			},
		} );
	}

	function Field( { field, value, onChange } ) {
		const label = field.required
			? field.label + ' ' + __( '(required)', 'nocturne-core' )
			: field.label;
		const props = { label, help: field.help, onChange };

		switch ( field.type ) {
			case 'toggle':
				return el( ToggleControl, { ...props, checked: !! value } );
			case 'select':
				return el( SelectControl, {
					...props, value,
					options: Object.entries( field.options ).map( ( [ v, l ] ) => ( { value: v, label: l } ) ),
				} );
			case 'number':
				return el( TextControl, {
					...props, type: 'number', min: 1, max: field.max, value: value || '',
					onChange: ( v ) => onChange( parseInt( v, 10 ) || 0 ),
				} );
			case 'datetime':
				return el( TextControl, { ...props, type: 'datetime-local', value: value || '' } );
			case 'trailer':
				return el( TextControl, { ...props, type: 'url', value: value || '' } );
			case 'films':
				return el( FilmPicker, { ...props, value: value || [] } );
			case 'links':
				return el( LinkList, { ...props, value: value || [] } );
			default:
				return el( TextControl, { ...props, value: value || '' } );
		}
	}

	function Checklist( { meta, postType } ) {
		const { imageId, altMissing } = useSelect( ( select ) => {
			const id = select( 'core/editor' ).getEditedPostAttribute( 'featured_media' );
			const media = id ? select( 'core' ).getEntityRecord( 'postType', 'attachment', id ) : null;
			return { imageId: id, altMissing: !! media && ! media.alt_text };
		}, [] );

		const todo = Object.entries( fields )
			.filter( ( [ key, f ] ) => f.required && ( ! meta[ key ] || meta[ key ].length === 0 ) )
			.map( ( [ , f ] ) => f.label );
		if ( ! imageId && postType !== 'nct_screening' ) {
			todo.push( __( 'Add a featured image', 'nocturne-core' ) );
		}
		if ( altMissing ) {
			todo.push( __( 'Describe the featured image (alt text in the Media Library)', 'nocturne-core' ) );
		}
		if ( ! todo.length ) {
			return null;
		}
		return el( PluginPrePublishPanel, {
			title: __( 'Before you publish', 'nocturne-core' ), initialOpen: true,
		}, el( 'ul', { style: { listStyle: 'disc', paddingLeft: 20 } },
			todo.map( ( item ) => el( 'li', { key: item }, item ) )
		) );
	}

	// WordPress hides the reason for a rejected publish behind "Show details". Show it directly.
	function RejectionNotice() {
		const { error, generic } = useSelect( ( select ) => {
			const editor = select( 'core/editor' );
			return {
				error: select( 'core' ).getLastEntitySaveError( 'postType', editor.getCurrentPostType(), editor.getCurrentPostId() ),
				generic: select( 'core/notices' ).getNotices().some( ( n ) => n.id === 'editor-save' && n.status === 'error' ),
			};
		}, [] );
		const reason = error && error.code === 'nocturne_incomplete' ? error.message : '';

		useEffect( () => {
			const notices = dispatch( 'core/notices' );
			if ( ! reason ) {
				notices.removeNotice( 'nocturne-incomplete' );
				return;
			}
			if ( generic ) {
				notices.removeNotice( 'editor-save' );
				notices.createErrorNotice(
					__( 'Not published yet.', 'nocturne-core' ) + ' ' + reason,
					{ id: 'nocturne-incomplete' }
				);
			}
		}, [ reason, generic ] );
		return null;
	}

	wp.plugins.registerPlugin( 'nocturne-details', {
		render() {
			const postType = useSelect( ( s ) => s( 'core/editor' ).getCurrentPostType(), [] );
			const [ meta, setMeta ] = useEntityProp( 'postType', postType, 'meta' );
			// WordPress starts plugin panels collapsed, which hides required fields.
			useEffect( () => {
				const panel = 'nocturne-details/nocturne-details';
				if ( ! read( 'core/editor' ).isEditorPanelOpened( panel ) ) {
					dispatch( 'core/editor' ).toggleEditorPanelOpened( panel );
				}
			}, [] );
			if ( ! meta ) {
				return null;
			}
			return el( Fragment, null,
				el( PluginDocumentSettingPanel, {
					name: 'nocturne-details', title: __( 'Details', 'nocturne-core' ), initialOpen: true,
				}, el( 'div', { style: { display: 'grid', gap: 16 } }, Object.entries( fields ).map( ( [ key, field ] ) => el( Field, {
					key, field,
					value: meta[ key ],
					onChange: ( value ) => setMeta( { ...meta, [ key ]: value } ),
				} ) ) ) ),
				el( Checklist, { meta, postType } ),
				el( RejectionNotice )
			);
		},
	} );
} )( window.wp );

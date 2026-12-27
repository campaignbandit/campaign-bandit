/**
 * The option list of a Choice field (S4): a row per option with its label, which opens to
 * a description, an image and "Chosen by default". Rows can be added, removed and moved.
 */
import apiFetch from '@wordpress/api-fetch';
import { MediaUpload, MediaUploadCheck } from '@wordpress/block-editor';
import {
	Button,
	TextareaControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useInstanceId } from '@wordpress/compose';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	MAX_DESCRIPTION,
	imageOf,
	insertOptions,
	linesOf,
	moveOption,
	readOption,
	removeOption,
	updateOption,
} from './options';

/** The image types a campaign copies to its sites (decision 0002). */
const IMAGE_TYPES = [
	'image/jpeg',
	'image/png',
	'image/gif',
	'image/webp',
	'image/avif',
];

/** The controls of a row that can take focus. */
const CONTROLS = {
	input: '.cbandit-option-row__label input',
	up: '.cbandit-option-row__up',
	down: '.cbandit-option-row__down',
};

/**
 * An option's image: the picture with Replace and Remove, or a button to choose one.
 *
 * @param {Object}                          props          Props.
 * @param {Object|null}                     props.image    Stored image.
 * @param {(image: Object|undefined)=>void} props.onChange Called with the image, or nothing to remove it.
 */
function OptionImage( { image, onChange } ) {
	const [ failed, setFailed ] = useState( false );
	// The answer may arrive after the row was closed, moved or removed.
	const mounted = useRef( false );
	useEffect( () => {
		mounted.current = true;
		return () => {
			mounted.current = false;
		};
	}, [] );
	const choose = async ( media ) => {
		// Select, with nothing selected, closes the library and changes nothing.
		if ( ! media?.id ) {
			return;
		}
		setFailed( false );
		let picked = null;
		try {
			picked = imageOf(
				await apiFetch( {
					path: `/wp/v2/media/${ media.id }?_fields=id,source_url,media_details`,
				} )
			);
		} catch {
			// Said below, as for an image without a size.
		}
		if ( ! mounted.current ) {
			return;
		}
		if ( picked ) {
			onChange( picked );
		}
		setFailed( ! picked );
	};
	return (
		<MediaUploadCheck>
			<div
				className="cbandit-option-image"
				role="group"
				aria-label={ __( 'Image', 'campaign-bandit' ) }
			>
				{ image && <img src={ image.url } alt="" /> }
				<MediaUpload
					allowedTypes={ IMAGE_TYPES }
					value={ image?.id }
					onSelect={ choose }
					render={ ( { open } ) => (
						<Button
							variant="secondary"
							size="compact"
							onClick={ open }
						>
							{ image
								? __( 'Replace', 'campaign-bandit' )
								: __( 'Choose image', 'campaign-bandit' ) }
						</Button>
					) }
				/>
				{ image && (
					<Button
						variant="tertiary"
						size="compact"
						onClick={ () => onChange( undefined ) }
					>
						{ __( 'Remove', 'campaign-bandit' ) }
					</Button>
				) }
			</div>
			{ failed && (
				<p className="cbandit-note cbandit-note--warning" role="alert">
					{ __(
						'That image could not be read. Choose another one.',
						'campaign-bandit'
					) }
				</p>
			) }
		</MediaUploadCheck>
	);
}

/**
 * The list.
 *
 * @param {Object}                 props          Props.
 * @param {Array<string|Object>}   props.options  Stored options.
 * @param {boolean}                props.multiple Whether visitors can choose several.
 * @param {boolean}                props.dropdown Whether the field shows as a dropdown.
 * @param {(options: Array)=>void} props.onChange Called with the options to store.
 */
export function OptionList( { options, multiple, dropdown, onChange } ) {
	const id = useInstanceId( OptionList, 'cbandit-options' );
	const list = useRef();
	const [ open, setOpen ] = useState( -1 );
	// What takes focus after a change: a row, and a control in it.
	const [ focus, setFocus ] = useState( null );
	// The options as they are now, for a change that finishes later.
	const latest = useRef( options );
	latest.current = options;
	// The row whose label was just added or edited, so that leaving it empty takes it
	// away again. A row nobody touched stays, whatever it holds.
	const edited = useRef( -1 );

	useEffect( () => {
		if ( focus ) {
			list.current
				?.querySelectorAll( CONTROLS[ focus.control ] )
				[ focus.row ]?.focus();
			setFocus( null );
		}
	}, [ focus ] );

	const update = ( index, changes ) =>
		onChange( updateOption( latest.current, index, changes, multiple ) );
	const add = ( index, labels ) => {
		onChange( insertOptions( latest.current, index, labels ) );
		setOpen( -1 );
		setFocus( { row: index + labels.length, control: 'input' } );
		edited.current = index + labels.length;
	};
	const move = ( from, to ) => {
		if ( to < 0 || to >= latest.current.length ) {
			return;
		}
		onChange( moveOption( latest.current, from, to ) );
		setOpen( open === from ? to : -1 );
		setFocus( { row: to, control: to < from ? 'up' : 'down' } );
	};
	const remove = ( index ) => {
		onChange( removeOption( latest.current, index ) );
		setOpen( -1 );
	};

	return (
		<fieldset className="cbandit-option-list" ref={ list }>
			<legend className="cbandit-section-title">
				{ __( 'Options', 'campaign-bandit' ) }
			</legend>
			{ options.map( ( raw, index ) => {
				const option = readOption( raw );
				const name =
					option.label ||
					/* translators: %d: the option's place in the list. */
					sprintf( __( 'Option %d', 'campaign-bandit' ), index + 1 );
				const isOpen = open === index;
				const panel = `${ id }-${ index }`;
				return (
					<div
						key={ index }
						className="cbandit-option-row"
						onBlur={ ( event ) => {
							if (
								event.currentTarget.contains(
									event.relatedTarget
								)
							) {
								return;
							}
							if ( edited.current === index && raw === '' ) {
								remove( index );
							}
							if ( edited.current === index ) {
								edited.current = -1;
							}
						} }
					>
						<div className="cbandit-option-row__head">
							<TextControl
								className="cbandit-option-row__label"
								label={ sprintf(
									/* translators: %d: the option's place in the list. */
									__(
										'Label of option %d',
										'campaign-bandit'
									),
									index + 1
								) }
								hideLabelFromVision
								id={ `${ id }-${ index }-label` }
								value={ option.label }
								onChange={ ( label ) => {
									edited.current = index;
									update( index, { label } );
								} }
								onKeyDown={ ( event ) => {
									if (
										event.key === 'Enter' &&
										! event.nativeEvent.isComposing
									) {
										event.preventDefault();
										if ( option.label ) {
											add( index, [ '' ] );
										}
									}
								} }
								onPaste={ ( event ) => {
									const lines = linesOf(
										event.clipboardData.getData( 'text' )
									);
									if ( lines.length > 1 ) {
										event.preventDefault();
										add( index, lines );
									}
								} }
								__nextHasNoMarginBottom
								__next40pxDefaultSize
							/>
							<Button
								size="small"
								className="cbandit-option-row__up"
								icon="arrow-up-alt2"
								disabled={ index === 0 }
								accessibleWhenDisabled
								label={ sprintf(
									/* translators: %s: option label. */
									__( 'Move up: %s', 'campaign-bandit' ),
									name
								) }
								onClick={ () => move( index, index - 1 ) }
							/>
							<Button
								size="small"
								className="cbandit-option-row__down"
								icon="arrow-down-alt2"
								disabled={ index === options.length - 1 }
								accessibleWhenDisabled
								label={ sprintf(
									/* translators: %s: option label. */
									__( 'Move down: %s', 'campaign-bandit' ),
									name
								) }
								onClick={ () => move( index, index + 1 ) }
							/>
							<Button
								size="small"
								icon="admin-generic"
								aria-expanded={ isOpen }
								aria-controls={ isOpen ? panel : undefined }
								label={ sprintf(
									/* translators: %s: option label. */
									__( 'Settings: %s', 'campaign-bandit' ),
									name
								) }
								onClick={ () => setOpen( isOpen ? -1 : index ) }
							/>
							<Button
								size="small"
								icon="no-alt"
								className="cbandit-remove"
								label={ sprintf(
									/* translators: %s: option label. */
									__( 'Remove: %s', 'campaign-bandit' ),
									name
								) }
								onClick={ () => {
									remove( index );
									setFocus( {
										row: Math.max( 0, index - 1 ),
										control: 'input',
									} );
								} }
							/>
						</div>
						{ isOpen && (
							<div
								id={ panel }
								className="cbandit-option-row__more"
							>
								{ ! dropdown && (
									<>
										<TextareaControl
											label={ __(
												'Description',
												'campaign-bandit'
											) }
											rows={ 2 }
											maxLength={ MAX_DESCRIPTION }
											value={ option.description }
											onChange={ ( description ) =>
												update( index, { description } )
											}
											__nextHasNoMarginBottom
										/>
										<OptionImage
											image={ option.image }
											onChange={ ( image ) =>
												update( index, { image } )
											}
										/>
									</>
								) }
								<ToggleControl
									label={ __(
										'Chosen by default',
										'campaign-bandit'
									) }
									checked={ option.chosen }
									onChange={ ( chosen ) =>
										update( index, { default: chosen } )
									}
									__nextHasNoMarginBottom
								/>
							</div>
						) }
					</div>
				);
			} ) }
			<Button
				variant="link"
				className="cbandit-add"
				onClick={ () => add( options.length - 1, [ '' ] ) }
			>
				{ __( 'Add option', 'campaign-bandit' ) }
			</Button>
			{ dropdown && (
				<p className="cbandit-note">
					{ __( 'A dropdown shows labels only.', 'campaign-bandit' ) }
				</p>
			) }
		</fieldset>
	);
}

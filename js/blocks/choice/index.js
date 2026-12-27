/**
 * Choice field (FR-23): radio buttons, checkboxes when several can be chosen, or a
 * dropdown for a single choice from a long list.
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import {
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { FieldSettings } from '../field-edit';
import metadata from './block.json';
import { OptionList } from './option-list';
import { chosenOptions, readOption } from './options';

/**
 * What an option says beside its box: its label, with its description below.
 *
 * @param {Object} props        Props.
 * @param {Object} props.option Option, as readOption() gives it.
 */
function OptionBody( { option } ) {
	const label = (
		<span className="cbandit-option__text">{ option.label }</span>
	);
	if ( ! option.image && ! option.description ) {
		return label;
	}
	return (
		<span className="cbandit-option__body">
			{ label }
			{ option.description && (
				<span className="cbandit-option__description">
					{ option.description }
				</span>
			) }
		</span>
	);
}

function Edit( props ) {
	const { attributes, setAttributes } = props;
	const options = attributes.options || [];
	const multiple = Boolean( attributes.multiple );
	const chosen = chosenOptions( options, multiple );
	// As on the page: an option without a label is not shown.
	const shown = options
		.map( ( option, i ) => ( {
			...readOption( option ),
			i,
			checked: chosen.includes( i ),
		} ) )
		.filter( ( option ) => option.label );
	const first = shown.find( ( option ) => option.checked );
	const dropdown = ! attributes.multiple && attributes.display === 'dropdown';
	const chips = attributes.display === 'chips';
	const blockProps = useBlockProps( {
		className: dropdown
			? 'cbandit-field cbandit-field--dropdown'
			: 'cbandit-field cbandit-field--choice' +
				( chips ? ' cbandit-field--chips' : '' ),
	} );
	const required = attributes.required && (
		<span className="cbandit-required">
			{ ' ' }
			{ __( '(required)', 'campaign-bandit' ) }
		</span>
	);
	return (
		<>
			<FieldSettings { ...props } placeholder={ false }>
				<OptionList
					options={ options }
					multiple={ multiple }
					dropdown={ dropdown }
					onChange={ ( next ) => setAttributes( { options: next } ) }
				/>
				<ToggleControl
					label={ __(
						'Visitors can choose several',
						'campaign-bandit'
					) }
					checked={ multiple }
					onChange={ ( several ) =>
						setAttributes( { multiple: several } )
					}
					__nextHasNoMarginBottom
				/>
				<SelectControl
					label={ __( 'Show as', 'campaign-bandit' ) }
					value={
						attributes.multiple && attributes.display === 'dropdown'
							? 'options'
							: attributes.display || 'options'
					}
					options={ [
						{
							value: 'options',
							label: __( 'Options', 'campaign-bandit' ),
						},
						{
							value: 'chips',
							label: __(
								'Chips (buttons in a row)',
								'campaign-bandit'
							),
						},
						...( attributes.multiple
							? []
							: [
									{
										value: 'dropdown',
										label: __(
											'Dropdown',
											'campaign-bandit'
										),
									},
								] ),
					] }
					onChange={ ( display ) => setAttributes( { display } ) }
					__nextHasNoMarginBottom
					__next40pxDefaultSize
				/>
				{ dropdown && (
					<TextControl
						label={ __( 'First entry', 'campaign-bandit' ) }
						help={ __(
							'Shown until the visitor picks. Leave empty for "Choose…".',
							'campaign-bandit'
						) }
						value={ attributes.placeholder }
						onChange={ ( placeholder ) =>
							setAttributes( { placeholder } )
						}
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
				) }
			</FieldSettings>
			{ dropdown ? (
				<div { ...blockProps }>
					<div className="cbandit-preview">
						{ attributes.label }
						{ required }
						<select disabled aria-label={ attributes.label }>
							<option>
								{ first?.label ||
									attributes.placeholder ||
									__( 'Choose…', 'campaign-bandit' ) }
							</option>
						</select>
					</div>
				</div>
			) : (
				<fieldset { ...blockProps }>
					<legend>
						{ attributes.label }
						{ required }
					</legend>
					<div
						className={
							'cbandit-options' +
							( shown.some( ( option ) => option.image )
								? ' cbandit-options--images'
								: '' )
						}
					>
						{ shown.map( ( option ) => (
							<span
								key={ option.i }
								className={
									'cbandit-option' +
									( chips ? ' cbandit-chip' : '' ) +
									( option.image || option.description
										? ' cbandit-option--more'
										: '' ) +
									( option.image
										? ' cbandit-option--card'
										: '' )
								}
							>
								{ option.image && (
									<img
										className="cbandit-option__image"
										src={ option.image.url }
										width={
											option.image.width || undefined
										}
										height={
											option.image.height || undefined
										}
										alt=""
									/>
								) }
								<input
									type={
										attributes.multiple
											? 'checkbox'
											: 'radio'
									}
									aria-label={ option.label }
									checked={ option.checked }
									readOnly
									disabled
								/>{ ' ' }
								<OptionBody option={ option } />
							</span>
						) ) }
					</div>
				</fieldset>
			) }
		</>
	);
}

registerBlockType( metadata.name, { edit: Edit, save: () => null } );

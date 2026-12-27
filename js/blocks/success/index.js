/**
 * Success screen: what visitors see after the form is sent. On the site it is hidden
 * until then, and replaces the blocks beside it (the runtime swaps them). A "Closes
 * the campaign" button inside it closes without counting as a dismissal. Its text can show
 * the visitor's own answers with field tokens (BR-89).
 */
import { registerBlockType } from '@wordpress/blocks';
import {
	InnerBlocks,
	InspectorControls,
	store as blockEditorStore,
	useBlockProps,
} from '@wordpress/block-editor';
import { PanelBody } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import metadata from './block.json';
import { tokenRows } from './token-rows';

const TEMPLATE = [
	[
		'core/heading',
		{ level: 2, content: __( 'Thank you!', 'campaign-bandit' ) },
	],
	[
		'core/paragraph',
		{
			content: __(
				'We’ve got your details and will be in touch soon.',
				'campaign-bandit'
			),
		},
	],
	[
		'core/buttons',
		{},
		[
			[
				'core/button',
				{
					text: __( 'Close', 'campaign-bandit' ),
					url: '#',
					className: 'is-style-cbandit-dismiss',
				},
			],
		],
	],
];

/**
 * The form's field tokens, to copy into the text (S4). On every tier.
 *
 * The editor's reader of the form and its copy field are taken from the editor's own
 * bundle when this renders: importing them here would run that bundle's filters twice.
 */
function AnswersInText() {
	const blocks = useSelect(
		( select ) => select( blockEditorStore ).getBlocks(),
		[]
	);
	const { formFields, CopyField } = window.campaignBandit?.editor || {};
	const rows =
		formFields && CopyField ? tokenRows( formFields( blocks ) ) : [];
	return (
		<PanelBody title={ __( 'Answers in the text', 'campaign-bandit' ) }>
			<div className="cbandit-tokens">
				<p className="cbandit-note">
					{ rows.length
						? __(
								'Paste one into any text on this screen. Visitors read their own answer in its place.',
								'campaign-bandit'
							)
						: __(
								'The campaign’s form has no field whose answer can be shown here.',
								'campaign-bandit'
							) }
				</p>
				{ rows.map( ( { key, label, token } ) => (
					<CopyField key={ key } label={ label } value={ token } />
				) ) }
			</div>
		</PanelBody>
	);
}

function Edit() {
	return (
		<div { ...useBlockProps( { className: 'cbandit-after' } ) }>
			<InspectorControls>
				<AnswersInText />
			</InspectorControls>
			<p className="cbandit-after__label">
				{ __(
					'Success screen · shown after the form is sent, in place of the blocks beside it',
					'campaign-bandit'
				) }
			</p>
			<InnerBlocks template={ TEMPLATE } />
		</div>
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
	save: () => <InnerBlocks.Content />,
} );

/**
 * Campaign editor sidebar (FR-25, S4): campaign settings and Campaign Bandit's
 * Publish flow. Settings are stored as JSON in the `_campaignbandit_settings` meta;
 * the server normalises them (CampaignSettings).
 */
import { applyFilters } from '@wordpress/hooks';
import { registerPlugin } from '@wordpress/plugins';
import {
	PluginDocumentSettingPanel,
	store as editorStore,
} from '@wordpress/editor';
import { useEntityProp } from '@wordpress/core-data';
import { dispatch, select, useDispatch, useSelect } from '@wordpress/data';
import { store as noticesStore } from '@wordpress/notices';
import {
	createPortal,
	useCallback,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	RadioControl,
	SelectControl,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';
import { summarise } from './summary';
import { useHeaderSlot } from './header-slot';
import { Stage } from './stage';
import { AppearancePanel, PatternDefaults } from './appearance';
import { ConditionBuilder } from './conditions';
import './button-actions';
import { readRules, ruleAttributes } from './answer-condition';
import { conditionPlace, formFields } from './form-fields';
import {
	CopyField,
	Field,
	HelpTip,
	InlineNumber,
	OptionsMenu,
	RemoveButton,
	Section,
	Segmented,
	planBadge,
	useOptional,
} from './ui';
import './editor.css';

const POST_TYPE = 'cbandit_campaign';
const config = window.campaignBanditEditor || {};

/**
 * Read and write the campaign settings stored in post meta.
 *
 * @return {[Object, (patch: Object) => void, string]} Settings, an updater that merges a patch, and the campaign ID.
 */
function useSettings() {
	const [ meta, setMeta ] = useEntityProp( 'postType', POST_TYPE, 'meta' );
	const [ uid ] = useEntityProp( 'postType', POST_TYPE, 'campaign_uid' );
	let settings = {};
	try {
		settings = JSON.parse( meta?._campaignbandit_settings || '{}' ) || {};
	} catch {
		settings = {};
	}
	const update = ( patch ) =>
		setMeta( {
			...meta,
			_campaignbandit_settings: JSON.stringify( {
				...settings,
				...patch,
			} ),
		} );
	return [ settings, update, uid || '' ];
}

/**
 * The campaign's publish status from the server, refreshed after each save.
 *
 * @param {string} uid Campaign ID.
 * @return {[Object|null, () => void]} Status and a refresh function.
 */
function usePublishStatus( uid ) {
	const [ status, setStatus ] = useState( null );
	const isSaving = useSelect(
		( sel ) => sel( editorStore ).isSavingPost(),
		[]
	);
	const latest = useRef( 0 );
	const refresh = useCallback( () => {
		if ( ! uid ) {
			return;
		}
		// Requests can finish out of order (a save and a publish overlap): keep only the newest.
		const request = ++latest.current;
		apiFetch( {
			path: `/${ config.namespace }/campaigns/${ uid }/status`,
		} )
			.then(
				( result ) => request === latest.current && setStatus( result )
			)
			.catch( () => request === latest.current && setStatus( null ) );
	}, [ uid ] );

	useEffect( () => {
		if ( ! isSaving ) {
			refresh();
		}
	}, [ isSaving, refresh ] );
	return [ status, refresh ];
}

/**
 * Pre-publish checks. They come from the last save; the trigger check follows the
 * sidebar right away, so choosing a trigger clears it before the next save (FR-31, FR-32).
 *
 * @param {Object|null} status   Publish status.
 * @param {Object}      settings Campaign settings.
 * @return {Object[]} Checks.
 */
function publishChecks( status, settings ) {
	const hasTrigger =
		settings.format === 'inline' ||
		// Any trigger at all, including one this editor has no row for. A delay of
		// nought is a trigger; an empty event name and a switch that is off are not.
		Object.values( settings.triggers || {} ).some(
			( value ) =>
				value !== null &&
				value !== undefined &&
				value !== false &&
				value !== ''
		);
	const checks = ( status?.checks || [] ).filter(
		( c ) => c.id !== 'no_trigger' || ! hasTrigger
	);
	if (
		status &&
		! hasTrigger &&
		! checks.some( ( c ) => c.id === 'no_trigger' )
	) {
		checks.unshift( {
			id: 'no_trigger',
			severity: 'error',
			message: __(
				'Choose a trigger, such as on click or after a delay.',
				'campaign-bandit'
			),
		} );
	}
	return checks;
}

const PUBLISH_PANEL = 'campaign-bandit/campaign-bandit-publish';

/**
 * Review & publish in the top bar, beside Save draft (S4). On a hub it saves and
 * opens the Publish screen, where sites are chosen (S5); on a single site it opens
 * the Publish panel, which holds the checks and the Publish button. With check
 * errors it shows their count and stays usable: Publish itself is what blocks.
 */
function ReviewPublish() {
	const [ settings, , uid ] = useSettings();
	const [ status ] = usePublishStatus( uid );
	const [ busy, setBusy ] = useState( false );
	const { savePost } = useDispatch( editorStore );
	const slot = useHeaderSlot();
	if ( ! slot || ! status ) {
		return null;
	}
	// An Editor writes drafts but never publishes, so they ask instead (S4, BR-70).
	if ( ! status.can_publish ) {
		return createPortal( <RequestPublish uid={ uid } />, slot );
	}
	const errors = publishChecks( status, settings ).filter(
		( c ) => c.severity === 'error'
	);

	const review = async () => {
		if ( config.publishScreen ) {
			setBusy( true );
			try {
				await savePost();
			} finally {
				setBusy( false );
			}
			window.location.href =
				config.publishScreen + encodeURIComponent( uid );
			return;
		}
		dispatch( 'core/edit-post' )?.openGeneralSidebar?.(
			'edit-post/document'
		);
		if ( ! select( editorStore ).isEditorPanelOpened( PUBLISH_PANEL ) ) {
			dispatch( editorStore ).toggleEditorPanelOpened( PUBLISH_PANEL );
		}
		// Once the sidebar has drawn the panel, bring it into view and focus Publish.
		window.setTimeout( () => {
			const panel = document.querySelector( '.cbandit-publish-actions' );
			if ( panel ) {
				panel.scrollIntoView( { block: 'nearest' } );
				panel.querySelector( 'button' )?.focus();
			}
		}, 150 );
	};

	const label = __( 'Review & publish', 'campaign-bandit' );
	const count = errors.length
		? sprintf(
				/* translators: %d: number of checks with errors. */
				__( '%d to fix', 'campaign-bandit' ),
				errors.length
			)
		: '';
	return createPortal(
		<Button
			variant="primary"
			className="cbandit-review-publish"
			isBusy={ busy }
			disabled={ busy || ! uid }
			accessibleWhenDisabled
			onClick={ review }
			aria-label={ count ? `${ label } (${ count })` : undefined }
			__next40pxDefaultSize={ false }
			size="compact"
		>
			{ label }
			{ count && (
				<span className="cbandit-review-publish__count">{ count }</span>
			) }
		</Button>,
		slot
	);
}

/**
 * "Request publish" in place of Review & publish, for someone who may not publish
 * (S4, BR-70). Asks the people who can, and says so once it has.
 *
 * @param {Object} props     Props.
 * @param {string} props.uid Campaign ID.
 * @return {Element} Button.
 */
function RequestPublish( { uid } ) {
	const [ busy, setBusy ] = useState( false );
	const [ sent, setSent ] = useState( false );
	const { savePost } = useDispatch( editorStore );
	const { createNotice } = useDispatch( noticesStore );

	const ask = async () => {
		setBusy( true );
		try {
			await savePost();
			const result = await apiFetch( {
				path: `/${ config.namespace }/campaigns/${ uid }/request-publish`,
				method: 'POST',
			} );
			setSent( true );
			createNotice(
				'success',
				result?.notified
					? sprintf(
							/* translators: %d: how many people were emailed. */
							__(
								'Asked %d person who can publish to take a look.',
								'campaign-bandit'
							),
							result.notified
						)
					: __(
							'Your request is on the record, but nobody on this site can publish yet.',
							'campaign-bandit'
						),
				{ type: 'snackbar' }
			);
		} catch ( error ) {
			createNotice(
				'error',
				error?.message ||
					__( 'The request could not be sent.', 'campaign-bandit' ),
				{ type: 'snackbar' }
			);
		} finally {
			setBusy( false );
		}
	};

	return (
		<Button
			variant="primary"
			className="cbandit-review-publish"
			isBusy={ busy }
			disabled={ busy || sent || ! uid }
			accessibleWhenDisabled
			onClick={ ask }
			__next40pxDefaultSize={ false }
			size="compact"
		>
			{ sent
				? __( 'Publish requested', 'campaign-bandit' )
				: __( 'Request publish', 'campaign-bandit' ) }
		</Button>
	);
}

/**
 * Publish panel: status, pre-publish checks, Publish, switch off and on (S4).
 */
function PublishPanel() {
	const [ settings, , uid ] = useSettings();
	const [ status, refresh ] = usePublishStatus( uid );
	const [ busy, setBusy ] = useState( false );
	const { savePost } = useDispatch( editorStore );
	const { createSuccessNotice, createErrorNotice } =
		useDispatch( noticesStore );
	const isDirty = useSelect(
		( sel ) => sel( editorStore ).isEditedPostDirty(),
		[]
	);

	const act = async ( action ) => {
		setBusy( true );
		try {
			if ( action === 'publish' ) {
				await savePost();
			}
			// On a hub, publishing means choosing sites: open the Publish screen (FR-41).
			if ( action === 'publish' && config.publishScreen ) {
				window.location.href =
					config.publishScreen + encodeURIComponent( uid );
				return;
			}
			const result = await apiFetch( {
				path: `/${ config.namespace }/campaigns/${ uid }/${ action }`,
				method: 'POST',
			} );
			createSuccessNotice(
				action === 'publish'
					? sprintf(
							/* translators: %d: version number. */
							__(
								'Published as version %d. It is live on this site.',
								'campaign-bandit'
							),
							result.version
						)
					: __( 'Campaign updated.', 'campaign-bandit' ),
				{ type: 'snackbar' }
			);
		} catch ( error ) {
			createErrorNotice( error.message, { type: 'snackbar' } );
		} finally {
			setBusy( false );
			refresh();
		}
	};

	const checks = publishChecks( status, settings );
	const errors = checks.filter( ( c ) => c.severity === 'error' );
	const live = status?.live;
	const t = settings.triggers || {};

	// What the draft holds that the live version does not (FR-32).
	const names = {
		content: __( 'design', 'campaign-bandit' ),
		form: __( 'form fields', 'campaign-bandit' ),
		rules: __( 'rules', 'campaign-bandit' ),
	};
	const waiting = ( status?.draft_changes || [] )
		.map( ( kind ) => names[ kind ] || kind )
		.join( ', ' );

	let state = {
		label: __( 'Draft', 'campaign-bandit' ),
		tone: 'neutral',
		detail: __( 'Not published yet', 'campaign-bandit' ),
	};
	if ( live ) {
		state = {
			label:
				live.state === 'live'
					? sprintf(
							/* translators: %d: live version number. */
							__( 'Live · v%d', 'campaign-bandit' ),
							live.version
						)
					: sprintf(
							/* translators: %d: version number. */
							__( 'Switched off · v%d', 'campaign-bandit' ),
							live.version
						),
			tone: live.state === 'live' ? 'good' : 'attention',
			// "Changes publish as v2" reads the same whether or not anything is
			// waiting, so it cannot say that what is on screen is not what visitors
			// get. When something is waiting, say so and say what.
			detail: waiting
				? sprintf(
						/* translators: 1: what is not live, such as "rules, design". 2: the live version number. */
						__(
							'Not live yet: %1$s. Visitors see v%2$d.',
							'campaign-bandit'
						),
						waiting,
						live.version
					)
				: sprintf(
						/* translators: %d: next version number. */
						__( 'Changes publish as v%d', 'campaign-bandit' ),
						( status.latest_version || 0 ) + 1
					),
		};
	}

	return (
		<PluginDocumentSettingPanel
			name="campaign-bandit-publish"
			title={ __( 'Publish', 'campaign-bandit' ) }
			initialOpen
		>
			<div className="cbandit-panel">
				{ uid ? (
					<div className="cbandit-publish-state">
						<span
							className={ `cbandit-state cbandit-state--${ state.tone }` }
						>
							{ state.label }
						</span>
						<span className="cbandit-note">{ state.detail }</span>
					</div>
				) : (
					<p className="cbandit-note">
						{ __( 'Save the draft to start.', 'campaign-bandit' ) }
					</p>
				) }

				{ checks.length > 0 && (
					<div>
						<p className="cbandit-rule-label">
							{ __( 'Before you publish', 'campaign-bandit' ) }
						</p>
						<ul className="cbandit-checks">
							{ checks.map( ( check ) => (
								<li
									key={ check.id }
									className={ `cbandit-checks__item cbandit-checks__item--${ check.severity }` }
								>
									{ check.message }
								</li>
							) ) }
						</ul>
					</div>
				) }

				{ status && ! status.can_publish && (
					<p className="cbandit-note">
						{ __(
							'A Manager or Administrator publishes campaigns.',
							'campaign-bandit'
						) }
					</p>
				) }

				{ status?.can_publish && (
					<div className="cbandit-publish-actions">
						<Button
							variant="primary"
							className="cbandit-wide"
							isBusy={ busy }
							disabled={ busy || errors.length > 0 || ! uid }
							accessibleWhenDisabled
							onClick={ () => act( 'publish' ) }
							__next40pxDefaultSize
						>
							{ /* eslint-disable-next-line no-nested-ternary */ }
							{ config.publishScreen
								? __( 'Publish to sites…', 'campaign-bandit' )
								: live
									? __(
											'Publish new version',
											'campaign-bandit'
										)
									: __( 'Publish', 'campaign-bandit' ) }
						</Button>
						{ status?.latest_version > 0 && config.detailScreen && (
							<a
								className="cbandit-note"
								href={
									config.detailScreen +
									encodeURIComponent( uid )
								}
							>
								{ __(
									'Sites, versions and activity',
									'campaign-bandit'
								) }
							</a>
						) }
						{ live && ! config.publishScreen && (
							<Button
								variant="secondary"
								className="cbandit-wide cbandit-quiet"
								disabled={ busy }
								onClick={ () =>
									act(
										live.state === 'live'
											? 'switch-off'
											: 'switch-on'
									)
								}
								__next40pxDefaultSize
							>
								{ live.state === 'live'
									? __( 'Switch off', 'campaign-bandit' )
									: __( 'Switch on', 'campaign-bandit' ) }
							</Button>
						) }
						{ isDirty && errors.length === 0 && (
							<p className="cbandit-note">
								{ __(
									'Unsaved changes are saved when you publish.',
									'campaign-bandit'
								) }
							</p>
						) }
					</div>
				) }

				{ uid &&
					settings.format !== 'inline' &&
					( t.click || t.hover ) && (
						<CopyField
							label={ __( 'Trigger class', 'campaign-bandit' ) }
							help={ __(
								'Add this class to any button or link that should open the campaign.',
								'campaign-bandit'
							) }
							value={ `cbandit-open-${ uid.toLowerCase() }` }
						/>
					) }
				{ uid && settings.format === 'inline' && (
					<CopyField
						label={ __( 'Shortcode', 'campaign-bandit' ) }
						help={ __(
							'Or place it with the Campaign Bandit Inline block.',
							'campaign-bandit'
						) }
						value={ `[campaign_bandit id="${ uid }"]` }
					/>
				) }
			</div>
		</PluginDocumentSettingPanel>
	);
}

/**
 * The ways a campaign opens (BR-15 to BR-17): how to tell one is set, the value
 * that adds it and the value that removes it.
 */
const FREE_TRIGGERS = [
	{
		id: 'click',
		title: () => __( 'On click', 'campaign-bandit' ),
		isSet: ( t ) => Boolean( t.click ),
		on: { click: true },
		off: { click: false },
	},
	{
		id: 'delay',
		title: () => __( 'After a delay', 'campaign-bandit' ),
		isSet: ( t ) =>
			t.delay_seconds !== null && t.delay_seconds !== undefined,
		on: { delay_seconds: 5 },
		off: { delay_seconds: null },
	},
];

/**
 * The triggers this install offers (decision 0037).
 *
 * Click and a delay are this plugin's own, and the only two it has a row for. Anything
 * added through this filter is a whole trigger: its title, how to tell it is set, the
 * values that add and remove it, and a `row( triggers, setTrigger )` that draws it.
 *
 * @return {Array<Object>} Triggers, with any that were added.
 */
const allTriggers = () =>
	applyFilters( 'campaignbandit.editor.triggers', FREE_TRIGGERS );

/**
 * Campaign panel: the summary card, then format, triggers, goal and offer.
 * Always shown: every campaign needs these (S4).
 */
function CampaignPanel() {
	const [ s, update ] = useSettings();
	// Asked for when the panel draws, not when this file loads: whatever adds a
	// trigger may register after this bundle has run.
	const TRIGGERS = allTriggers();
	const t = s.triggers || {};
	const setTrigger = ( patch ) => update( { triggers: { ...t, ...patch } } );
	const triggers = useOptional(
		TRIGGERS.map( ( trigger ) => ( {
			id: trigger.id,
			isSet: trigger.isSet( t ),
			reset: () => setTrigger( trigger.off ),
		} ) )
	);
	// A campaign can carry a trigger this editor has no row for: a hub published it, or
	// whatever added it has gone. It still opens that way, so it still counts, and it is
	// said in words rather than drawn (decision 0055). Saving keeps it: every change
	// here is a patch over the triggers as they are.
	const known = TRIGGERS.flatMap( ( tr ) => Object.keys( tr.on ) );
	const others = Object.keys( t ).some(
		( key ) => ! known.includes( key ) && Boolean( t[ key ] )
	);
	const hasTrigger =
		s.format === 'inline' ||
		others ||
		TRIGGERS.some( ( tr ) => tr.isSet( t ) );
	const available = TRIGGERS.filter( ( tr ) => ! triggers.shown( tr.id ) );

	/**
	 * The body of an added trigger's row.
	 *
	 * @param {string} id Trigger ID.
	 * @return {Object} Row content.
	 */
	const triggerRow = ( id ) => {
		switch ( id ) {
			case 'click':
				return (
					<>
						<span>{ __( 'On click', 'campaign-bandit' ) }</span>
						<HelpTip
							text={ __(
								'Any element with the trigger class, the data-cbandit-open attribute, or a #cbandit- link opens it. Find the class in the Publish panel.',
								'campaign-bandit'
							) }
						/>
					</>
				);
			case 'delay':
				return (
					<>
						<span>{ __( 'After', 'campaign-bandit' ) }</span>
						<InlineNumber
							label={ __( 'Seconds', 'campaign-bandit' ) }
							value={ t.delay_seconds }
							min={ 0 }
							max={ 3600 }
							onChange={ ( delay ) =>
								setTrigger( { delay_seconds: delay } )
							}
						/>
						<span>{ __( 'seconds', 'campaign-bandit' ) }</span>
					</>
				);
			default: {
				// A trigger this file does not know brings its own row with it.
				const added = TRIGGERS.find( ( tr ) => tr.id === id );
				return added && added.row ? added.row( t, setTrigger ) : null;
			}
		}
	};

	// Modal and inline are this plugin's formats. A format added through this filter
	// brings its own controls (decision 0037).
	const formats = applyFilters( 'campaignbandit.editor.formats', [
		{ value: 'modal', label: __( 'Modal', 'campaign-bandit' ) },
		{ value: 'inline', label: __( 'Inline', 'campaign-bandit' ) },
	] );

	return (
		<PluginDocumentSettingPanel
			name="campaign-bandit-campaign"
			title={ __( 'Campaign', 'campaign-bandit' ) }
		>
			<div className="cbandit-panel">
				<p className="cbandit-summary" aria-live="polite">
					{ summarise( s ) }
				</p>

				<Section
					title={ __( 'Format', 'campaign-bandit' ) }
					help={ __(
						'Modal: centred over the page. Inline: placed in content with the block or shortcode.',
						'campaign-bandit'
					) }
				>
					<Segmented
						label={ __( 'Format', 'campaign-bandit' ) }
						value={ s.format || 'modal' }
						options={ formats }
						onChange={ ( format ) => update( { format } ) }
					/>
					{ /* A format added to the list above brings its own controls here
					   (decision 0037). Modal and inline need none. */ }
					{ applyFilters(
						'campaignbandit.editor.formatControls',
						null,
						s,
						update
					) }
				</Section>

				{ s.format !== 'inline' && (
					<Section
						title={ __( 'Triggers', 'campaign-bandit' ) }
						badge={
							hasTrigger
								? undefined
								: __( 'Required', 'campaign-bandit' )
						}
						tone="required"
						help={ __(
							'Add one or more. Whichever happens first opens the campaign.',
							'campaign-bandit'
						) }
					>
						{ TRIGGERS.filter( ( tr ) =>
							triggers.shown( tr.id )
						).map( ( tr ) => (
							<div className="cbandit-item" key={ tr.id }>
								{ triggerRow( tr.id ) }
								<RemoveButton
									label={ sprintf(
										/* translators: %s: trigger, such as "On click". */
										__( 'Remove “%s”', 'campaign-bandit' ),
										tr.title()
									) }
									onClick={ () => triggers.remove( tr.id ) }
								/>
							</div>
						) ) }
						{ others && (
							<p className="cbandit-note">
								{ __(
									'This campaign also opens in a way that was set outside this editor. It is kept as it is.',
									'campaign-bandit'
								) }
							</p>
						) }
						{ available.length > 0 && (
							<SelectControl
								label={ __(
									'Add a trigger',
									'campaign-bandit'
								) }
								hideLabelFromVision
								value=""
								options={ [
									{
										value: '',
										label: hasTrigger
											? __(
													'Add another trigger…',
													'campaign-bandit'
												)
											: __(
													'Select a trigger…',
													'campaign-bandit'
												),
									},
									...available.map( ( tr ) => ( {
										value: tr.id,
										label: tr.title(),
									} ) ),
								] }
								onChange={ ( id ) => {
									const tr = TRIGGERS.find(
										( x ) => x.id === id
									);
									if ( tr ) {
										setTrigger( tr.on );
										triggers.add( tr.id );
									}
								} }
								__nextHasNoMarginBottom
								__next40pxDefaultSize
							/>
						) }
					</Section>
				) }

				<Section
					title={ __( 'Goal', 'campaign-bandit' ) }
					help={ __(
						'What counts as a conversion. Form: a form in the campaign is submitted. Button: a button marked "Counts as the goal" is clicked or tapped, including Call and Text us buttons.',
						'campaign-bandit'
					) }
				>
					<Segmented
						label={ __( 'Goal', 'campaign-bandit' ) }
						value={ s.goal || 'form' }
						options={ [
							{
								value: 'form',
								label: __(
									'Form submitted',
									'campaign-bandit'
								),
							},
							{
								value: 'button',
								label: __(
									'Button clicked',
									'campaign-bandit'
								),
							},
						] }
						onChange={ ( goal ) => update( { goal } ) }
					/>
				</Section>

				<Field
					label={ __( 'Offer', 'campaign-bandit' ) }
					help={ __(
						'What it offers, such as “Free quote”. Campaigns with the same offer can hide each other after a sign-up.',
						'campaign-bandit'
					) }
				>
					{ ( id ) => (
						<TextControl
							id={ id }
							label={ __( 'Offer', 'campaign-bandit' ) }
							hideLabelFromVision
							placeholder={ __(
								'Free quote',
								'campaign-bandit'
							) }
							value={ s.offer || '' }
							maxLength={ 60 }
							onChange={ ( offer ) => update( { offer } ) }
							__nextHasNoMarginBottom
							__next40pxDefaultSize
						/>
					) }
				</Field>
			</div>
		</PluginDocumentSettingPanel>
	);
}

/**
 * Display conditions: rule sets, then the default page exclusions (BR-01, BR-06).
 */
function AudiencePanel() {
	const [ s, update ] = useSettings();
	const r = s.rules || {};
	const setRules = ( patch ) => update( { rules: { ...r, ...patch } } );

	return (
		<PluginDocumentSettingPanel
			name="campaign-bandit-audience"
			title={ __( 'Display conditions', 'campaign-bandit' ) }
		>
			<div className="cbandit-panel">
				<Section
					title={ __( 'Rules', 'campaign-bandit' ) }
					help={ __(
						'Pages, URLs, devices and more. With no rules, the campaign can show to everyone, on every page.',
						'campaign-bandit'
					) }
				>
					<ConditionBuilder
						condition={ s.condition }
						onChange={ ( condition ) => update( { condition } ) }
					/>
				</Section>

				<Section
					title={ __( 'Page exclusions', 'campaign-bandit' ) }
					help={ __(
						'The site’s default exclusions. The cart and checkout are added when WooCommerce is running. Turn off only if this campaign belongs on those pages.',
						'campaign-bandit'
					) }
				>
					<ToggleControl
						label={ __(
							'Never on the login and admin pages',
							'campaign-bandit'
						) }
						checked={ r.default_excludes !== false }
						onChange={ ( on ) =>
							setRules( { default_excludes: on } )
						}
						__nextHasNoMarginBottom
					/>
				</Section>
			</div>
		</PluginDocumentSettingPanel>
	);
}

/**
 * Notifications (FR-56): who is emailed when this campaign brings in a lead.
 */
function NotificationsPanel() {
	const [ s, update ] = useSettings();
	const notify = s.notify || {};
	const mode = notify.mode || 'site';
	const [ text, setText ] = useState( ( notify.to || [] ).join( '\n' ) );
	const setTo = ( value ) => {
		setText( value );
		update( {
			notify: {
				mode,
				to: value.split( /[\s,;]+/ ).filter( Boolean ),
			},
		} );
	};

	return (
		<PluginDocumentSettingPanel
			name="campaign-bandit-notifications"
			title={ __( 'Notifications', 'campaign-bandit' ) }
		>
			<div className="cbandit-panel">
				<RadioControl
					label={ __( 'Email new leads to', 'campaign-bandit' ) }
					selected={ mode }
					options={ [
						{
							label: __(
								'The addresses in Settings',
								'campaign-bandit'
							),
							value: 'site',
						},
						{
							label: __( 'These addresses', 'campaign-bandit' ),
							value: 'custom',
						},
						{
							label: __( "Don't send", 'campaign-bandit' ),
							value: 'off',
						},
					] }
					onChange={ ( value ) =>
						update( { notify: { ...notify, mode: value } } )
					}
				/>
				{ mode === 'custom' && (
					<TextareaControl
						label={ __( 'Addresses', 'campaign-bandit' ) }
						help={ __(
							'One per line, up to 10.',
							'campaign-bandit'
						) }
						value={ text }
						onChange={ setTo }
						rows={ 3 }
						__nextHasNoMarginBottom
					/>
				) }
				<p className="cbandit-note">
					{ __(
						'Applies from the next published version. On a hub, a site can have its own addresses on its Site page.',
						'campaign-bandit'
					) }
				</p>
			</div>
		</PluginDocumentSettingPanel>
	);
}

function CanvasStage() {
	const [ settings, update ] = useSettings();
	return (
		<>
			<Stage settings={ settings } />
			<PatternDefaults
				settings={ settings }
				update={ update }
				patterns={ config.patterns || {} }
			/>
		</>
	);
}

/**
 * Appearance: width, backdrop, edges.
 */
function Appearance() {
	const [ settings, update ] = useSettings();
	return <AppearancePanel settings={ settings } update={ update } />;
}

/**
 * Show the panels only in the campaign editor.
 */
function CampaignSidebar() {
	const postType = useSelect(
		( sel ) => sel( editorStore ).getCurrentPostType(),
		[]
	);
	if ( postType !== POST_TYPE ) {
		return null;
	}
	return (
		<>
			<CanvasStage />
			<ReviewPublish />
			<PublishPanel />
			<CampaignPanel />
			<Appearance />
			<AudiencePanel />
			<NotificationsPanel />
			{ /* Where the add-on mounts its own panels: schedules, frequency and
			   priority, destinations, copy variables (decision 0037). Each is a
			   component it registers through this filter, in the order it gives. */ }
			{ applyFilters( 'campaignbandit.editor.panels', [] ).map(
				( Panel, i ) => (
					<Panel key={ i } />
				)
			) }
		</>
	);
}

/**
 * What the add-on's editor builds on (decision 0037).
 *
 * The two plugins ship separately, so the add-on cannot import from this one: it reads
 * these off the page instead. Deliberately nothing but references -- the helpers this
 * file already uses and the settings hook -- so that merging the plugins back together
 * means replacing a destructure with the import it had before, and deleting this.
 *
 * Renaming anything here breaks an installed add-on. Add rather than rename.
 */
window.campaignBandit = window.campaignBandit || {};
window.campaignBandit.editor = {
	useSettings,
	useHeaderSlot,
	Section,
	Segmented,
	Field,
	HelpTip,
	InlineNumber,
	OptionsMenu,
	RemoveButton,
	CopyField,
	useOptional,
	planBadge,
	ConditionBuilder,
	formFields,
	conditionPlace,
	readRules,
	ruleAttributes,
};

registerPlugin( 'campaign-bandit', { render: CampaignSidebar } );

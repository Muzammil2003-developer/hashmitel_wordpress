import {
	Button,
	CheckboxControl,
	ColorIndicator,
	ColorPicker,
	Dropdown,
	Modal,
	Notice,
	RangeControl,
	SelectControl,
	TabPanel,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import { __experimentalTextTransformControl as TextTransformControl } from '@wordpress/block-editor';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	chevronLeft,
	chevronRight,
	Icon,
	listView,
	pin,
	plus,
	styles,
	update,
	upload,
} from '@wordpress/icons';
import ContentOptions from './ContentOptions';
import DisplayConditionPicker from './DisplayConditionPicker';
import ExtrasOptions from './ExtrasOptions';
import OptionWell from './components/OptionWell';
import {
	getContentType,
	subscribeContentTypes,
} from './content-types/registry';
import HelpTooltip from './HelpTooltip';
import LabelIcon, { getLabelIcon } from './LabelIcon';
import ScheduleControls from './ScheduleControls';
import {
	canApplyPreset,
	createPresetExport,
	createPresetItems,
	getPresetOptions,
	getPresetRequiredFeatures,
	getPresetsForPicker,
	getPresetText,
} from './presets';
import { createEditorSwiper } from './swiper';
import {
	hydrateConfiguration,
	serializeConfiguration,
} from './store/configuration';
import { getUpsellUrl } from './urls';

const EDITOR_TABS = [ 'content', 'design', 'animation', 'placement', 'extras' ];

/**
 * Reads the panel a link asked the editor to open.
 *
 * The Tickers list links to `#placement` from its Placement column, so the
 * hash chooses the starting tab. Anything else starts on Content.
 *
 * @return {string} Tab name.
 */
function getInitialTabName() {
	const requested = window.location.hash.replace( '#', '' );

	return EDITOR_TABS.includes( requested ) ? requested : 'content';
}

export default function EditorApp( { config } ) {
	const proActive =
		config.proActive === true ||
		config.proAvailable === true ||
		Object.values( config.proFeatures || {} ).some(
			( available ) => available === true
		);
	const gradientsAvailable = config.proFeatures?.backgroundGradients === true;
	const tickerId = config.tickerId || 0;
	// A brand-new ticker screen holds a WordPress auto-draft: it has an ID, but
	// the ticker itself is not saved yet, so it has no shortcode, block, or
	// widget placement until the first save. The server reports the post status
	// so this editor can tell a saved ticker from an unsaved one.
	const [ tickerSaved, setTickerSaved ] = useState(
		tickerId > 0 &&
			Boolean( config.tickerStatus ) &&
			config.tickerStatus !== 'auto-draft'
	);

	// A draft autosave promotes the auto-draft without reloading this screen, so
	// learn about that save in place rather than waiting for the next page load.
	useEffect( () => {
		if ( tickerSaved || ! tickerId ) {
			return undefined;
		}
		const jquery = window.jQuery;
		if ( ! jquery ) {
			return undefined;
		}
		const handleAfterAutosave = ( event, response ) => {
			if ( response?.success ) {
				setTickerSaved( true );
			}
		};
		const $document = jquery( document );
		$document.on( 'after-autosave', handleAfterAutosave );
		return () => $document.off( 'after-autosave', handleAfterAutosave );
	}, [ tickerSaved, tickerId ] );
	const [ , setRegistryVersion ] = useState( 0 );
	useEffect( () => {
		const refresh = () => setRegistryVersion( ( version ) => version + 1 );
		const unsubscribe = subscribeContentTypes( refresh );
		refresh();
		return unsubscribe;
	}, [] );
	const initialState = useRef( null );
	if ( ! initialState.current ) {
		initialState.current = hydrateConfiguration(
			config.configuration || config.configurationDefaults || {},
			config.configurationDefaults || {},
			config.componentDefaults || {}
		);
	}
	const [ options, setOptions ] = useState( initialState.current.options );
	const [ newsletterProviders, setNewsletterProviders ] = useState(
		config.newsletter?.providers || {}
	);
	const [ items, setItems ] = useState( initialState.current.items );
	const [ presetsOpen, setPresetsOpen ] = useState( false );
	const [ saveError, setSaveError ] = useState(
		config.configurationError || ''
	);
	const [ previewMarkup, setPreviewMarkup ] = useState( '' );
	const [ previewLoading, setPreviewLoading ] = useState( false );
	const [ previewError, setPreviewError ] = useState( '' );
	const labelIcons = Object.entries( config.labelIcons || {} ).map(
		( [ id, icon ] ) => ( { id, ...icon } )
	);

	useEffect( () => {
		if ( ! config.previewPath || ! config.tickerId ) {
			setPreviewMarkup( '' );
			return undefined;
		}
		let active = true;
		const timeout = window.setTimeout( () => {
			setPreviewLoading( true );
			setPreviewError( '' );
			apiFetch( {
				path: config.previewPath,
				method: 'POST',
				data: {
					configuration: serializeConfiguration(
						options,
						items,
						config.configuration || {},
						config.configurationDefaults || {}
					),
				},
			} )
				.then( ( response ) => {
					if ( active ) {
						setPreviewMarkup( response.markup || '' );
					}
				} )
				.catch( ( error ) => {
					if ( active ) {
						setPreviewError(
							error.message ||
								__(
									'Preview could not be loaded.',
									'ember-news-ticker'
								)
						);
					}
				} )
				.finally( () => {
					if ( active ) {
						setPreviewLoading( false );
					}
				} );
		}, 300 );
		return () => {
			active = false;
			window.clearTimeout( timeout );
		};
	}, [ options, items, config ] );

	useEffect( () => {
		const form = document.getElementById( 'post' );
		if ( ! form ) {
			return undefined;
		}
		const payload = document.getElementById(
			'tickerpress-configuration-payload'
		);

		const handleSubmit = ( event ) => {
			if ( config.configurationError ) {
				event.preventDefault();
				event.stopImmediatePropagation();
				setSaveError( config.configurationError );
				return;
			}
			if ( ! payload ) {
				event.preventDefault();
				event.stopImmediatePropagation();
				setSaveError(
					__(
						'Ticker options could not be attached to this save. Reload the editor and try again.',
						'ember-news-ticker'
					)
				);
				return;
			}

			try {
				window.tinymce?.triggerSave();
				const savedItems = items.map( ( item ) => {
					if ( item.type !== 'wysiwyg' ) {
						return item;
					}
					const editorId = `tickerpress-wysiwyg-${ item.id }`;
					const editor = window.tinymce?.get( editorId );
					const textarea = document.getElementById( editorId );
					const content = editor
						? editor.getContent()
						: textarea?.value;
					return typeof content === 'string'
						? { ...item, text: content.replace( /\u00a0/g, ' ' ) }
						: item;
				} );
				payload.value = JSON.stringify(
					serializeConfiguration(
						options,
						savedItems,
						config.configuration || {},
						config.configurationDefaults || {}
					)
				);
				setSaveError( '' );
			} catch {
				event.preventDefault();
				event.stopImmediatePropagation();
				setSaveError(
					__(
						'Ticker options could not be prepared for saving. Your post was not published.',
						'ember-news-ticker'
					)
				);
			}
		};

		form.addEventListener( 'submit', handleSubmit, true );
		return () => form.removeEventListener( 'submit', handleSubmit, true );
	}, [ options, items, config ] );

	const updateOption = ( key ) => ( value ) => {
		setOptions( ( current ) => ( { ...current, [ key ]: value } ) );
	};
	const applyPreset = ( preset ) => {
		if ( ! canApplyPreset( preset, config.proFeatures || {} ) ) {
			return;
		}

		// eslint-disable-next-line no-alert -- Preset replacement requires explicit confirmation.
		const confirmed = window.confirm(
			__(
				'Applying this preset will replace the current content, design, and animation settings. Continue?',
				'ember-news-ticker'
			)
		);

		if ( ! confirmed ) {
			return;
		}

		setItems( createPresetItems( preset ) );
		setOptions( ( current ) => ( {
			...current,
			textTransform: config.configurationDefaults.design.textTransform,
			labelTextTransform:
				config.configurationDefaults.design.labelTextTransform,
			...( gradientsAvailable && {
				backgroundGradientEnabled: false,
				labelGradientEnabled: false,
			} ),
			...getPresetOptions( preset ),
		} ) );
		setPresetsOpen( false );
	};
	const exportPreset = () => {
		const contents = JSON.stringify(
			createPresetExport( options, items ),
			null,
			'\t'
		);
		const url = window.URL.createObjectURL(
			new window.Blob( [ contents ], { type: 'application/json' } )
		);
		const link = document.createElement( 'a' );
		link.href = url;
		link.download = 'tickerpress-preset.json';
		link.click();
		window.URL.revokeObjectURL( url );
	};

	return (
		<div className="tickerpress-editor">
			{ saveError && (
				<Notice status="error" isDismissible={ false }>
					{ saveError }
				</Notice>
			) }
			<div className="tickerpress-editor__preset-actions">
				<Button
					variant="link"
					className="tickerpress-editor__presets-button"
					icon={ upload }
					onClick={ () => setPresetsOpen( true ) }
				>
					{ __( 'Choose a preset', 'ember-news-ticker' ) }
				</Button>
			</div>
			<Preview
				markup={ previewMarkup }
				loading={ previewLoading }
				error={ previewError }
			/>

			<div className="tickerpress-editor__options">
				<TabPanel
					className="tickerpress-editor__tabs"
					activeClass="is-active"
					initialTabName={ getInitialTabName() }
					tabs={ [
						{
							name: 'content',
							title: (
								<>
									<Icon icon={ listView } />
									{ __( 'Content', 'ember-news-ticker' ) }
								</>
							),
						},
						{
							name: 'design',
							title: (
								<>
									<Icon icon={ styles } />
									{ __( 'Design', 'ember-news-ticker' ) }
								</>
							),
						},
						{
							name: 'animation',
							title: (
								<>
									<Icon icon={ update } />
									{ __( 'Animation', 'ember-news-ticker' ) }
								</>
							),
						},
						{
							name: 'placement',
							title: (
								<>
									<Icon icon={ pin } />
									{ __( 'Placement', 'ember-news-ticker' ) }
								</>
							),
						},
						{
							name: 'extras',
							title: (
								<>
									<Icon icon={ plus } />
									{ __( 'Extras', 'ember-news-ticker' ) }
								</>
							),
						},
					] }
				>
					{ ( tab ) => (
						<div className="tickerpress-editor__tab-content">
							{ tab.name === 'content' && (
								<ContentOptions
									items={ items }
									setItems={ setItems }
									options={ options }
									updateOption={ updateOption }
									labelIcons={ labelIcons }
									proAvailable={
										config.proAvailable === true
									}
									proActive={ proActive }
									proFeatures={ config.proFeatures || {} }
									componentDefaults={
										config.componentDefaults || {}
									}
									tickerId={ tickerId }
								/>
							) }
							{ tab.name === 'design' && (
								<DesignOptions
									options={ options }
									updateOption={ updateOption }
									items={ items }
									gradientsAvailable={ gradientsAvailable }
									proActive={ proActive }
								/>
							) }
							{ tab.name === 'animation' && (
								<AnimationOptions
									options={ options }
									updateOption={ updateOption }
									animationOptions={ config.animationOptions }
								/>
							) }
							{ tab.name === 'placement' && (
								<PlacementOptions
									options={ options }
									updateOption={ updateOption }
									proAvailable={
										config.proAvailable === true
									}
									proFeatures={ config.proFeatures || {} }
									siteTimezone={ config.siteTimezone }
									proActive={ proActive }
									tickerId={ tickerSaved ? tickerId : 0 }
								/>
							) }
							{ tab.name === 'extras' && (
								<ExtrasOptions
									extras={ options.extras }
									onChange={ updateOption( 'extras' ) }
									types={ config.extraTypes || {} }
									newsletter={ config.newsletter || {} }
									providers={ newsletterProviders }
									onProvidersChange={ setNewsletterProviders }
									proActive={ proActive }
									siteTimezone={ config.siteTimezone }
								/>
							) }
						</div>
					) }
				</TabPanel>
			</div>

			{ presetsOpen && (
				<Modal
					className="tickerpress-presets-modal tickerpress-add-content-modal"
					title={ __( 'Presets', 'ember-news-ticker' ) }
					onRequestClose={ () => setPresetsOpen( false ) }
				>
					<p>
						{ __(
							'Applying a preset replaces the current content, design, and animation settings. Placement settings remain unchanged.',
							'ember-news-ticker'
						) }
					</p>
					<div className="tickerpress-presets-modal__actions">
						<Button variant="secondary" onClick={ exportPreset }>
							{ __( 'Export preset JSON', 'ember-news-ticker' ) }
						</Button>
					</div>
					<div className="tickerpress-preset-grid">
						{ getPresetsForPicker( proActive ).map( ( preset ) => {
							const isPro =
								getPresetRequiredFeatures( preset ).length > 0;
							const available = canApplyPreset(
								preset,
								config.proFeatures || {}
							);

							return (
								<div
									className="tickerpress-preset-card"
									key={ preset.id }
								>
									<div className="tickerpress-preset-card__preview">
										<div
											className="tickerpress-preset-card__ticker"
											aria-hidden="true"
											style={ {
												background:
													preset.settings.design
														.backgroundColor,
												color: preset.settings.design
													.textColor,
												borderRadius: `${ preset.settings.design.borderRadius }px`,
												'--tickerpress-preview-label-background':
													preset.settings.design
														.labelBackgroundColor,
											} }
										>
											<span
												className={ `tickerpress-preset-card__label tickerpress-editor__preview-label is-shape-${ preset.settings.content.labelShape }` }
												style={ {
													background:
														preset.settings.design
															.labelBackgroundColor,
													color: preset.settings
														.design.labelTextColor,
												} }
											>
												{
													preset.settings.content
														.label
												}
											</span>
											<span>
												{ getPresetText(
													preset,
													'description'
												) }
											</span>
										</div>
										<div className="tickerpress-preset-card__actions">
											{ available && (
												<Button
													variant="primary"
													onClick={ () =>
														applyPreset( preset )
													}
												>
													{ __(
														'Apply preset',
														'ember-news-ticker'
													) }
												</Button>
											) }
											{ ! available && proActive && (
												<Button
													variant="primary"
													disabled
												>
													{ __(
														'Unavailable',
														'ember-news-ticker'
													) }
												</Button>
											) }
											{ ! available && ! proActive && (
												<Button
													variant="primary"
													href={ getUpsellUrl( {
														content: `preset-${ preset.id }`,
													} ) }
													target="_blank"
													rel="noopener noreferrer"
												>
													{ __(
														'Buy now',
														'ember-news-ticker'
													) }
												</Button>
											) }
										</div>
									</div>
									<div className="tickerpress-preset-card__content">
										<h3>
											{ getPresetText( preset, 'name' ) }
											{ isPro &&
												! proActive &&
												! available && (
													<span className="tickerpress-content-type-label__pro">
														{ __(
															'Pro',
															'ember-news-ticker'
														) }
													</span>
												) }
										</h3>
									</div>
								</div>
							);
						} ) }
					</div>
				</Modal>
			) }
		</div>
	);
}

function Preview( { markup, loading, error } ) {
	const previewHtml = useMemo( () => ( { __html: markup } ), [ markup ] );

	return (
		<section
			className="tickerpress-editor__preview"
			aria-label={ __( 'Ticker preview', 'ember-news-ticker' ) }
		>
			<div className="tickerpress-editor__preview-canvas">
				{ loading && (
					<p>{ __( 'Updating preview…', 'ember-news-ticker' ) }</p>
				) }
				{ error && <p role="alert">{ error }</p> }
				{ markup && (
					<div
						data-tickerpress-preview=""
						dangerouslySetInnerHTML={ previewHtml }
					/>
				) }
				{ ! markup && ! loading && ! error && (
					<p>
						{ __(
							'Add and enable content to preview your ticker.',
							'ember-news-ticker'
						) }
					</p>
				) }
			</div>
		</section>
	);
}

// eslint-disable-next-line no-unused-vars -- Kept temporarily for the editor-only fallback while server preview settles.
function LocalPreview( { options, items, labelIcons } ) {
	const swiperElement = useRef( null );
	const swiperInstance = useRef( null );
	const marqueeElement = useRef( null );
	const marqueeSequence = useRef( null );
	const [ marqueeSize, setMarqueeSize ] = useState( {
		width: 0,
		repetitions: 2,
	} );
	const [ isPreviewFocused, setIsPreviewFocused ] = useState( false );
	const visibleItems = items.filter( ( item ) => {
		if ( ! item.enabled ) {
			return false;
		}

		const isPreviewable = getContentType( item.type )?.isPreviewable;
		return typeof isPreviewable === 'function'
			? isPreviewable( item )
			: Boolean( item.text?.trim() );
	} );
	const labelIcon = getLabelIcon( labelIcons, options.labelIcon );
	const isContinuous = options.animation === 'continuous';
	const supportsNavigation = [ 'slide', 'fade' ].includes(
		options.animation
	);
	const itemSignature = visibleItems
		.map(
			( item ) =>
				`${ item.id }:${ item.imageUrl || '' }:${ item.heading || '' }:${ item.text }`
		)
		.join( '|' );
	const previewStyle = {
		'--tickerpress-preview-background': options.backgroundColor,
		'--tickerpress-preview-color': options.textColor,
		'--tickerpress-preview-link-color': options.linkColor,
		'--tickerpress-preview-link-hover-color': options.linkHoverColor,
		'--tickerpress-preview-separator-color': options.separatorColor,
		'--tickerpress-preview-label-background': options.labelBackgroundColor,
		'--tickerpress-preview-label-color': options.labelTextColor,
		'--tickerpress-preview-navigation-background':
			options.navigationBackgroundColor,
		'--tickerpress-preview-navigation-color': options.navigationColor,
		'--tickerpress-preview-navigation-space':
			supportsNavigation && options.navigationEnabled ? '96px' : '0px',
		'--tickerpress-preview-font-size': `var(--tickerpress-preview-font-size-${ options.fontSize })`,
		'--tickerpress-preview-label-font-size': `var(--tickerpress-preview-font-size-${ options.labelFontSize })`,
		'--tickerpress-preview-heading-font-size': `var(--tickerpress-preview-font-size-${ options.headingFontSize })`,
		'--tickerpress-preview-min-height': `${ options.minHeight }px`,
		'--tickerpress-preview-border-radius': `${ options.borderRadius }px`,
		'--tickerpress-preview-item-gap': `var(--tickerpress-preview-item-gap-${ options.itemGap })`,
		'--tickerpress-preview-scroll-distance': `${ marqueeSize.width }px`,
		'--tickerpress-preview-scroll-duration': `${
			marqueeSize.width / Math.max( 1, Number( options.scrollSpeed ) )
		}s`,
	};

	useEffect( () => {
		const viewport = marqueeElement.current;
		const sequence = marqueeSequence.current;

		if ( ! isContinuous || ! viewport || ! sequence ) {
			return undefined;
		}

		const measure = () => {
			const width = sequence.getBoundingClientRect().width;
			const repetitions =
				width > 0
					? Math.max(
							2,
							Math.ceil( viewport.clientWidth / width ) + 1
						)
					: 2;

			setMarqueeSize( ( current ) =>
				current.width === width && current.repetitions === repetitions
					? current
					: { width, repetitions }
			);
		};
		const observer = new window.ResizeObserver( measure );
		observer.observe( viewport );
		observer.observe( sequence );
		measure();

		return () => observer.disconnect();
	}, [ isContinuous, itemSignature, visibleItems.length ] );

	useEffect( () => {
		if (
			isContinuous ||
			! swiperElement.current ||
			visibleItems.length < 2
		) {
			return undefined;
		}

		const swiper = createEditorSwiper( swiperElement.current, {
			slidesPerView: 1,
			loop: true,
			speed: options.transitionDuration,
			effect: options.animation === 'fade' ? 'fade' : 'slide',
			fadeEffect: { crossFade: true },
			autoplay: {
				delay: options.timePerItem * 1000,
				disableOnInteraction: false,
				pauseOnMouseEnter: options.pauseOnHover,
			},
			allowTouchMove: false,
		} );

		swiperInstance.current = swiper;

		return () => {
			swiper.destroy( true, true );
			swiperInstance.current = null;
		};
	}, [
		isContinuous,
		itemSignature,
		options.animation,
		options.pauseOnHover,
		options.timePerItem,
		options.transitionDuration,
		visibleItems.length,
	] );

	const pauseOnFocus = () => {
		setIsPreviewFocused( true );

		if ( swiperInstance.current?.autoplay?.running ) {
			swiperInstance.current.autoplay.pause();
		}
	};
	const resumeAfterFocus = ( event ) => {
		if ( event.currentTarget.contains( event.relatedTarget ) ) {
			return;
		}

		setIsPreviewFocused( false );

		if ( swiperInstance.current?.autoplay?.running ) {
			swiperInstance.current.autoplay.resume();
		}
	};

	return (
		<section
			className="tickerpress-editor__preview"
			aria-label={ __( 'Ticker preview', 'ember-news-ticker' ) }
		>
			<div className="tickerpress-editor__preview-canvas">
				<div
					className={ `tickerpress-editor__preview-ticker is-${ options.direction }` }
					style={ previewStyle }
				>
					{ options.showLabel && (
						<div className="tickerpress-editor__preview-label-wrap">
							<div
								className={ `tickerpress-editor__preview-label is-shape-${ options.labelShape }` }
							>
								<LabelIcon
									icon={ labelIcon }
									className="tickerpress-editor__preview-label-icon"
									size={ 16 }
								/>
								<span>
									{ options.label ||
										__( 'Latest', 'ember-news-ticker' ) }
								</span>
							</div>
							<span
								className="tickerpress-editor__preview-label-fog"
								aria-hidden="true"
							/>
						</div>
					) }
					{ ! visibleItems.length && (
						<div className="tickerpress-editor__preview-items">
							{ __(
								'Add and enable content to preview your ticker.',
								'ember-news-ticker'
							) }
						</div>
					) }
					{ visibleItems.length > 0 && isContinuous && (
						<div
							ref={ marqueeElement }
							className={ `tickerpress-editor__preview-marquee${
								options.pauseOnHover ? ' has-hover-pause' : ''
							}${ isPreviewFocused ? ' is-focus-paused' : '' }` }
							onFocusCapture={ pauseOnFocus }
							onBlurCapture={ resumeAfterFocus }
						>
							<div className="tickerpress-editor__preview-marquee-track">
								{ Array.from(
									{ length: marqueeSize.repetitions },
									( _, index ) => (
										<div
											key={ index }
											ref={
												index === 0
													? marqueeSequence
													: undefined
											}
											className="tickerpress-editor__preview-marquee-sequence"
											aria-hidden={
												index > 0 ? true : undefined
											}
										>
											{ visibleItems.map( ( item ) => (
												<PreviewItem
													key={ item.id }
													item={ item }
													separator={ getSeparator(
														options.separator
													) }
												/>
											) ) }
										</div>
									)
								) }
							</div>
						</div>
					) }
					{ visibleItems.length > 0 && ! isContinuous && (
						<div
							ref={ swiperElement }
							className={ `tickerpress-editor__preview-swiper swiper is-${ options.animation }` }
							dir={
								options.direction === 'right' ? 'rtl' : 'ltr'
							}
							onFocusCapture={ pauseOnFocus }
							onBlurCapture={ resumeAfterFocus }
						>
							<div className="swiper-wrapper">
								{ visibleItems.map( ( item ) => (
									<div
										key={ item.id }
										className="swiper-slide"
									>
										<PreviewItem item={ item } />
									</div>
								) ) }
							</div>
						</div>
					) }
					{ supportsNavigation && options.navigationEnabled && (
						<div
							className={ `tickerpress-editor__preview-navigation is-${ options.navigationStyle }` }
						>
							<button
								type="button"
								className="tickerpress-editor__preview-navigation-button"
								aria-label={ __(
									'Previous item',
									'ember-news-ticker'
								) }
								onClick={ () =>
									swiperInstance.current?.slidePrev()
								}
							>
								<Icon icon={ chevronLeft } size={ 24 } />
							</button>
							<button
								type="button"
								className="tickerpress-editor__preview-navigation-button"
								aria-label={ __( 'Next item', 'ember-news-ticker' ) }
								onClick={ () =>
									swiperInstance.current?.slideNext()
								}
							>
								<Icon icon={ chevronRight } size={ 24 } />
							</button>
						</div>
					) }
				</div>
			</div>
		</section>
	);
}

function PreviewItem( { item, separator } ) {
	const PreviewComponent = getContentType( item.type )?.Preview;
	if ( PreviewComponent ) {
		return <PreviewComponent item={ item } separator={ separator } />;
	}

	const content =
		item.type === 'html' || item.type === 'shortcode'
			? __( 'Source preview pending', 'ember-news-ticker' )
			: item.text;
	const renderLink = ( children ) => (
		<a
			href="#tickerpress-preview"
			className="tickerpress-editor__preview-link"
			onClick={ ( event ) => event.preventDefault() }
		>
			{ children }
		</a>
	);

	return (
		<span className="tickerpress-editor__preview-item">
			{ item.linkMode === 'whole' ? renderLink( content ) : content }
			{ item.linkMode === 'label' &&
				renderLink(
					item.linkLabel || __( 'Learn more', 'ember-news-ticker' )
				) }
			{ separator && (
				<span
					className="tickerpress-editor__preview-separator"
					aria-hidden="true"
				>
					{ separator }
				</span>
			) }
		</span>
	);
}

function LetterCaseControl( { label, value, onChange } ) {
	if ( TextTransformControl ) {
		return (
			<div role="group" aria-label={ label }>
				<TextTransformControl
					value={ value }
					onChange={ ( nextValue ) =>
						onChange( nextValue ?? 'none' )
					}
				/>
			</div>
		);
	}

	return (
		<SelectControl
			label={ label }
			value={ value }
			onChange={ onChange }
			options={ [
				{ label: __( 'None', 'ember-news-ticker' ), value: 'none' },
				{
					label: __( 'Uppercase', 'ember-news-ticker' ),
					value: 'uppercase',
				},
				{
					label: __( 'Lowercase', 'ember-news-ticker' ),
					value: 'lowercase',
				},
				{
					label: __( 'Capitalize', 'ember-news-ticker' ),
					value: 'capitalize',
				},
			] }
		/>
	);
}

function DesignOptions( {
	options,
	updateOption,
	items,
	gradientsAvailable,
	proActive,
} ) {
	const supportsNavigation = [ 'slide', 'fade' ].includes(
		options.animation
	);
	const showNavigationColors =
		supportsNavigation && options.navigationEnabled;
	const showButtonColors = options.extras.some(
		( extra ) =>
			extra.enabled && [ 'button', 'email-signup' ].includes( extra.type )
	);
	const buttonBackground =
		options.buttonBackgroundColor || options.labelBackgroundColor;
	const buttonText = options.buttonTextColor || options.labelTextColor;
	const buttonHoverResetLabel = __( 'Use normal color', 'ember-news-ticker' );
	const hasActiveHeadings = items.some(
		( item ) =>
			item.enabled &&
			getContentType( item.type )?.hasHeadingFontSize === true
	);
	const fontSizes = [
		{ label: __( 'Small', 'ember-news-ticker' ), value: 'small' },
		{ label: __( 'Medium', 'ember-news-ticker' ), value: 'medium' },
		{ label: __( 'Large', 'ember-news-ticker' ), value: 'large' },
		{ label: __( 'Extra large', 'ember-news-ticker' ), value: 'xlarge' },
	];
	const textFontSizes = [
		...fontSizes,
		{ label: __( 'Huge', 'ember-news-ticker' ), value: 'huge' },
	];

	return (
		<>
			<OptionWell title={ __( 'Elements', 'ember-news-ticker' ) }>
				<SelectControl
					label={ __( 'Item separator', 'ember-news-ticker' ) }
					value={ options.separator }
					options={ [
						{
							label: __( 'Dot', 'ember-news-ticker' ),
							value: 'dot',
						},
						{
							label: __( 'Vertical line', 'ember-news-ticker' ),
							value: 'line',
						},
						{
							label: __( 'None', 'ember-news-ticker' ),
							value: 'none',
						},
					] }
					onChange={ updateOption( 'separator' ) }
				/>
				{ supportsNavigation && (
					<>
						<ToggleControl
							label={ __( 'Show navigation', 'ember-news-ticker' ) }
							checked={ options.navigationEnabled }
							onChange={ updateOption( 'navigationEnabled' ) }
						/>
						{ options.navigationEnabled && (
							<SelectControl
								label={ __( 'Navigation', 'ember-news-ticker' ) }
								value={ options.navigationStyle }
								options={ [
									{
										label: __( 'Normal', 'ember-news-ticker' ),
										value: 'normal',
									},
									{
										label: __( 'Circle', 'ember-news-ticker' ),
										value: 'circle',
									},
									{
										label: __( 'Square', 'ember-news-ticker' ),
										value: 'square',
									},
								] }
								onChange={ updateOption( 'navigationStyle' ) }
							/>
						) }
					</>
				) }
			</OptionWell>
			<OptionWell title={ __( 'Colors', 'ember-news-ticker' ) }>
				<div className="tickerpress-editor__color-grid">
					<ColorField
						label={ __( 'Bar background', 'ember-news-ticker' ) }
						value={ options.backgroundColor }
						onChange={ updateOption( 'backgroundColor' ) }
					/>
					<ColorField
						label={ __( 'Text', 'ember-news-ticker' ) }
						value={ options.textColor }
						onChange={ updateOption( 'textColor' ) }
					/>
					<ColorField
						label={ __( 'Link', 'ember-news-ticker' ) }
						value={ options.linkColor }
						onChange={ updateOption( 'linkColor' ) }
					/>
					<ColorField
						label={ __( 'Link hover', 'ember-news-ticker' ) }
						value={ options.linkHoverColor }
						onChange={ updateOption( 'linkHoverColor' ) }
					/>
					<ColorField
						label={ __( 'Separator color', 'ember-news-ticker' ) }
						value={ options.separatorColor }
						onChange={ updateOption( 'separatorColor' ) }
					/>
					{ options.showLabel && (
						<>
							<hr className="tickerpress-editor__color-divider" />
							<ColorField
								label={ __(
									'Label background',
									'ember-news-ticker'
								) }
								value={ options.labelBackgroundColor }
								onChange={ updateOption(
									'labelBackgroundColor'
								) }
							/>
							<ColorField
								label={ __( 'Label text', 'ember-news-ticker' ) }
								value={ options.labelTextColor }
								onChange={ updateOption( 'labelTextColor' ) }
							/>
						</>
					) }
					{ showNavigationColors && (
						<>
							<hr className="tickerpress-editor__color-divider" />
							<ColorField
								label={ __(
									'Navigation background',
									'ember-news-ticker'
								) }
								value={ options.navigationBackgroundColor }
								onChange={ updateOption(
									'navigationBackgroundColor'
								) }
							/>
							<ColorField
								label={ __( 'Navigation icon', 'ember-news-ticker' ) }
								value={ options.navigationColor }
								onChange={ updateOption( 'navigationColor' ) }
							/>
						</>
					) }
					{ showButtonColors && (
						<>
							<hr className="tickerpress-editor__color-divider" />
							<ColorField
								label={ __(
									'Button background',
									'ember-news-ticker'
								) }
								value={ options.buttonBackgroundColor }
								fallback={ options.labelBackgroundColor }
								onChange={ updateOption(
									'buttonBackgroundColor'
								) }
							/>
							<ColorField
								label={ __(
									'Button text',
									'ember-news-ticker'
								) }
								value={ options.buttonTextColor }
								fallback={ options.labelTextColor }
								onChange={ updateOption( 'buttonTextColor' ) }
							/>
							<ColorField
								label={ __(
									'Button hover background',
									'ember-news-ticker'
								) }
								value={ options.buttonHoverBackgroundColor }
								fallback={ buttonBackground }
								resetLabel={ buttonHoverResetLabel }
								onChange={ updateOption(
									'buttonHoverBackgroundColor'
								) }
							/>
							<ColorField
								label={ __(
									'Button hover text',
									'ember-news-ticker'
								) }
								value={ options.buttonHoverTextColor }
								fallback={ buttonText }
								resetLabel={ buttonHoverResetLabel }
								onChange={ updateOption(
									'buttonHoverTextColor'
								) }
							/>
						</>
					) }
				</div>
				<hr className="tickerpress-editor__color-divider" />
				<div className="tickerpress-editor__section-heading">
					<h3 className="tickerpress-editor__section-title">
						{ __( 'Background gradients', 'ember-news-ticker' ) }
						{ ! gradientsAvailable && ! proActive && (
							<span className="tickerpress-content-type-label__pro">
								{ __( 'Pro', 'ember-news-ticker' ) }
							</span>
						) }
					</h3>
				</div>
				<GradientFields
					title={ __( 'Bar gradient', 'ember-news-ticker' ) }
					prefix="backgroundGradient"
					options={ options }
					updateOption={ updateOption }
					available={ gradientsAvailable }
				/>
				{ options.showLabel && (
					<GradientFields
						title={ __( 'Label gradient', 'ember-news-ticker' ) }
						prefix="labelGradient"
						options={ options }
						updateOption={ updateOption }
						available={ gradientsAvailable }
					/>
				) }
				{ ! gradientsAvailable && ! proActive && (
					<div>
						<Button
							variant="secondary"
							href={ getUpsellUrl( {
								content: 'background-gradients',
							} ) }
							target="_blank"
							rel="noopener noreferrer"
						>
							{ __( 'Upgrade to Pro', 'ember-news-ticker' ) }
						</Button>
					</div>
				) }
			</OptionWell>

			<OptionWell title={ __( 'Typography', 'ember-news-ticker' ) }>
				<div className="tickerpress-editor__control-grid">
					<SelectControl
						label={ __( 'Content font size', 'ember-news-ticker' ) }
						value={ options.fontSize }
						options={ textFontSizes }
						onChange={ updateOption( 'fontSize' ) }
					/>
					<LetterCaseControl
						label={ __(
							'Content letter case',
							'ember-news-ticker'
						) }
						value={ options.textTransform }
						onChange={ updateOption( 'textTransform' ) }
					/>
					{ options.showLabel && (
						<>
							<SelectControl
								label={ __(
									'Label font size',
									'ember-news-ticker'
								) }
								value={ options.labelFontSize }
								options={ textFontSizes }
								onChange={ updateOption( 'labelFontSize' ) }
							/>
							<LetterCaseControl
								label={ __(
									'Label letter case',
									'ember-news-ticker'
								) }
								value={ options.labelTextTransform }
								onChange={ updateOption(
									'labelTextTransform'
								) }
							/>
						</>
					) }
					{ hasActiveHeadings && (
						<SelectControl
							label={ __(
								'Headings font size',
								'ember-news-ticker'
							) }
							value={ options.headingFontSize }
							options={ fontSizes }
							onChange={ updateOption( 'headingFontSize' ) }
						/>
					) }
				</div>
			</OptionWell>

			<OptionWell title={ __( 'Layout', 'ember-news-ticker' ) }>
				<div className="tickerpress-editor__control-grid">
					<RangeControl
						label={ __( 'Minimum height', 'ember-news-ticker' ) }
						value={ options.minHeight }
						min={ 32 }
						max={ 96 }
						step={ 4 }
						onChange={ updateOption( 'minHeight' ) }
					/>
					<RangeControl
						label={ __( 'Border radius', 'ember-news-ticker' ) }
						value={ options.borderRadius }
						min={ 0 }
						max={ 48 }
						step={ 1 }
						onChange={ updateOption( 'borderRadius' ) }
					/>
					<SelectControl
						label={ __( 'Item gap', 'ember-news-ticker' ) }
						value={ options.itemGap }
						options={ [
							{
								label: __( 'Small', 'ember-news-ticker' ),
								value: 'small',
							},
							{
								label: __( 'Medium', 'ember-news-ticker' ),
								value: 'medium',
							},
							{
								label: __( 'Large', 'ember-news-ticker' ),
								value: 'large',
							},
							{
								label: __( 'Extra large', 'ember-news-ticker' ),
								value: 'xlarge',
							},
						] }
						onChange={ updateOption( 'itemGap' ) }
					/>
				</div>
			</OptionWell>
		</>
	);
}

function AnimationOptions( { options, updateOption, animationOptions } ) {
	const choices = Array.isArray( animationOptions )
		? animationOptions
		: [
				{
					value: 'continuous',
					label: __( 'Continuous scroll', 'ember-news-ticker' ),
				},
				{ value: 'slide', label: __( 'Slide', 'ember-news-ticker' ) },
				{ value: 'fade', label: __( 'Fade', 'ember-news-ticker' ) },
			];
	const selectedListed = choices.some(
		( option ) => option.value === options.animation
	);
	return (
		<>
			<OptionWell title={ __( 'Movement', 'ember-news-ticker' ) }>
				<div className="tickerpress-editor__control-grid">
					<SelectControl
						label={ __( 'Animation type', 'ember-news-ticker' ) }
						value={ options.animation }
						options={
							selectedListed
								? choices
								: [
										{
											value: options.animation,
											label: __(
												'Saved animation unavailable',
												'ember-news-ticker'
											),
											disabled: true,
										},
										...choices,
									]
						}
						onChange={ updateOption( 'animation' ) }
					/>
					{ options.animation !== 'fade' && (
						<SelectControl
							label={ __( 'Direction', 'ember-news-ticker' ) }
							value={ options.direction }
							options={ [
								{
									label: __( 'Right to left', 'ember-news-ticker' ),
									value: 'left',
								},
								{
									label: __( 'Left to right', 'ember-news-ticker' ),
									value: 'right',
								},
							] }
							onChange={ updateOption( 'direction' ) }
						/>
					) }
				</div>
				<ToggleControl
					label={ __( 'Pause on hover', 'ember-news-ticker' ) }
					checked={ options.pauseOnHover }
					onChange={ updateOption( 'pauseOnHover' ) }
				/>
			</OptionWell>

			<OptionWell title={ __( 'Timing', 'ember-news-ticker' ) }>
				<div className="tickerpress-editor__control-grid">
					{ options.animation === 'continuous' ? (
						<RangeControl
							label={ __(
								'Scroll speed (pixels per second)',
								'ember-news-ticker'
							) }
							value={ options.scrollSpeed }
							min={ 10 }
							max={ 120 }
							onChange={ updateOption( 'scrollSpeed' ) }
						/>
					) : (
						<>
							<RangeControl
								label={ __(
									'Time per item (seconds)',
									'ember-news-ticker'
								) }
								value={ options.timePerItem }
								min={ 1 }
								max={ 15 }
								onChange={ updateOption( 'timePerItem' ) }
							/>
							<RangeControl
								label={ __(
									'Transition duration (ms)',
									'ember-news-ticker'
								) }
								value={ options.transitionDuration }
								min={ 100 }
								max={ 2000 }
								step={ 100 }
								onChange={ updateOption(
									'transitionDuration'
								) }
							/>
						</>
					) }
				</div>
			</OptionWell>
		</>
	);
}

function PlacementOptions( {
	options,
	updateOption,
	proAvailable = false,
	proActive = false,
	proFeatures = {},
	siteTimezone,
	tickerId = 0,
} ) {
	const scheduleAvailable = proAvailable || proFeatures.schedule === true;
	const deviceTargetingAvailable =
		proAvailable || proFeatures.deviceTargeting === true;
	const selectorAvailable = proFeatures.selectorPlacement === true;
	const selectorUnlocked = selectorAvailable || proActive;
	const deviceTargets = options.deviceTargets || [];
	const updateDeviceTarget = ( device, checked ) => {
		updateOption( 'deviceTargets' )(
			checked
				? deviceTargets.concat( device )
				: deviceTargets.filter( ( target ) => target !== device )
		);
	};
	const updateCondition = ( id, changes ) => {
		updateOption( 'displayConditions' )(
			options.displayConditions.map( ( condition ) =>
				condition.id === id ? { ...condition, ...changes } : condition
			)
		);
	};
	const addCondition = () => {
		updateOption( 'displayConditions' )(
			options.displayConditions.concat( {
				id: `condition-${ Date.now() }`,
				type: 'include',
				location: 'everywhere',
				generalPages: [],
				specificPages: { contentIds: [], terms: [] },
				legacySpecificPages: '',
			} )
		);
	};
	const removeCondition = ( id ) => {
		updateOption( 'displayConditions' )(
			options.displayConditions.filter(
				( condition ) => condition.id !== id
			)
		);
	};
	const generalPages = [
		{ value: 'front-page', label: __( 'Home page', 'ember-news-ticker' ) },
		{ value: 'blog-page', label: __( 'Blog / posts page', 'ember-news-ticker' ) },
		{
			value: 'single-post',
			label: __( 'All single posts', 'ember-news-ticker' ),
		},
		{
			value: 'single-page',
			label: __( 'All single pages', 'ember-news-ticker' ),
		},
		{ value: 'search', label: __( 'Search results', 'ember-news-ticker' ) },
		{ value: '404', label: __( '404 page', 'ember-news-ticker' ) },
		{
			value: 'category-archive',
			label: __( 'Category archives', 'ember-news-ticker' ),
		},
		{ value: 'tag-archive', label: __( 'Tag archives', 'ember-news-ticker' ) },
		{ value: 'date-archive', label: __( 'Date archives', 'ember-news-ticker' ) },
		{
			value: 'author-archive',
			label: __( 'Author archives', 'ember-news-ticker' ),
		},
	];

	return (
		<>
			<OptionWell title={ __( 'Automatic placement', 'ember-news-ticker' ) }>
				<ToggleControl
					label={
						<>
							{ __(
								'Enable automatic placement',
								'ember-news-ticker'
							) }{ ' ' }
							<HelpTooltip
								text={ __(
									'Automatically adds this ticker to pages that match its display conditions. Shortcodes, blocks, and Elementor placements are unaffected.',
									'ember-news-ticker'
								) }
							/>
						</>
					}
					checked={ options.automaticPlacement }
					onChange={ updateOption( 'automaticPlacement' ) }
				/>
				<>
					<div className="tickerpress-editor__control-grid">
						<SelectControl
							label={
								<>
									{ __( 'Location', 'ember-news-ticker' ) }{ ' ' }
									<HelpTooltip
										text={
											selectorUnlocked
												? __(
														'Choose whether the automatic ticker appears at the top or bottom of the page, or insert it relative to a CSS selector.',
														'ember-news-ticker'
													)
												: __(
														'Choose whether the automatic ticker appears at the top or bottom of the page, or insert it relative to a CSS selector with Pro.',
														'ember-news-ticker'
													)
										}
									/>
								</>
							}
							value={ options.placement }
							options={ [
								{
									label: __( 'Top of page', 'ember-news-ticker' ),
									value: 'top',
								},
								{
									label: __(
										'Bottom of page',
										'ember-news-ticker'
									),
									value: 'bottom',
								},
								{
									label: selectorUnlocked
										? __( 'CSS selector', 'ember-news-ticker' )
										: __(
												'CSS selector (Pro)',
												'ember-news-ticker'
											),
									value: 'selector',
								},
							] }
							disabled={ ! options.automaticPlacement }
							onChange={ updateOption( 'placement' ) }
						/>
						{ options.placement !== 'selector' && (
							<SelectControl
								label={
									<>
										{ __(
											'Position behavior',
											'ember-news-ticker'
										) }{ ' ' }
										<HelpTooltip
											text={ __(
												'Fixed tickers stay visible while visitors scroll. Normal-flow tickers appear in the document at the selected edge.',
												'ember-news-ticker'
											) }
										/>
									</>
								}
								value={ options.positioning }
								options={ [
									{
										label: __(
											'Fixed to viewport',
											'ember-news-ticker'
										),
										value: 'fixed',
									},
									{
										label: __(
											'Normal page flow',
											'ember-news-ticker'
										),
										value: 'flow',
									},
								] }
								disabled={ ! options.automaticPlacement }
								onChange={ updateOption( 'positioning' ) }
							/>
						) }
					</div>
					{ options.automaticPlacement &&
						options.placement === 'selector' && (
							<div className="tickerpress-display-condition tickerpress-display-condition--pro">
								<div className="tickerpress-editor__section-heading">
									<h3>
										{ __(
											'CSS selector placement',
											'ember-news-ticker'
										) }{ ' ' }
										{ ! selectorUnlocked && (
											<span className="tickerpress-content-type-label__pro">
												{ __( 'Pro', 'ember-news-ticker' ) }
											</span>
										) }
									</h3>
								</div>
								<TextControl
									label={
										<>
											{ __(
												'CSS selector',
												'ember-news-ticker'
											) }{ ' ' }
											<HelpTooltip
												text={ __(
													'Use a valid selector such as .site-header or #masthead. Ember News Ticker uses only the first matching element; if it finds none, the ticker does not render.',
													'ember-news-ticker'
												) }
											/>
										</>
									}
									placeholder={ __(
										'e.g. .site-header',
										'ember-news-ticker'
									) }
									value={ options.selector }
									disabled={ ! selectorAvailable }
									onChange={ updateOption( 'selector' ) }
								/>
								<SelectControl
									label={ __(
										'Insert ticker',
										'ember-news-ticker'
									) }
									value={ options.selectorPosition }
									options={ [
										{
											label: __(
												'Before the element',
												'ember-news-ticker'
											),
											value: 'before',
										},
										{
											label: __(
												'After the element',
												'ember-news-ticker'
											),
											value: 'after',
										},
										{
											label: __(
												'At the start of the element',
												'ember-news-ticker'
											),
											value: 'prepend',
										},
										{
											label: __(
												'At the end of the element',
												'ember-news-ticker'
											),
											value: 'append',
										},
									] }
									disabled={ ! selectorAvailable }
									onChange={ updateOption(
										'selectorPosition'
									) }
								/>
								{ ! selectorAvailable && ! proActive && (
									<p className="tickerpress-display-condition__pro-note">
										{ __(
											'CSS selector placement is available with Ember News Ticker Pro.',
											'ember-news-ticker'
										) }
									</p>
								) }
							</div>
						) }
					{ options.automaticPlacement &&
						options.placement !== 'selector' && (
							<ToggleControl
								label={
									<>
										{ __(
											'Reserve page space for fixed ticker',
											'ember-news-ticker'
										) }{ ' ' }
										<HelpTooltip
											text={ __(
												'Keeps fixed tickers from covering page content. Turn this off only when you want the ticker to overlay the page.',
												'ember-news-ticker'
											) }
										/>
									</>
								}
								checked={ options.reserveSpace }
								disabled={ options.positioning !== 'fixed' }
								onChange={ updateOption( 'reserveSpace' ) }
							/>
						) }
				</>
			</OptionWell>

			{ options.automaticPlacement && (
				<>
					<section
						className="tickerpress-editor__well"
						aria-labelledby="tickerpress-display-conditions-heading"
					>
						<div className="tickerpress-editor__section-heading">
							<div>
								<h2 id="tickerpress-display-conditions-heading">
									{ __(
										'Display conditions',
										'ember-news-ticker'
									) }
								</h2>
								<p>
									{ __(
										'Include rules decide where the ticker can appear. Any matching exclude rule takes priority.',
										'ember-news-ticker'
									) }
								</p>
							</div>
							<Button
								variant="primary"
								icon={ plus }
								onClick={ addCondition }
							>
								{ __( 'Add condition', 'ember-news-ticker' ) }
							</Button>
						</div>
						<div className="tickerpress-display-conditions">
							{ options.displayConditions.map(
								( condition, index ) => (
									<div
										className="tickerpress-display-condition"
										key={ condition.id }
									>
										<div className="tickerpress-editor__control-grid">
											<SelectControl
												label={ __(
													'Rule',
													'ember-news-ticker'
												) }
												value={ condition.type }
												options={ [
													{
														label: __(
															'Include',
															'ember-news-ticker'
														),
														value: 'include',
													},
													{
														label: __(
															'Exclude',
															'ember-news-ticker'
														),
														value: 'exclude',
													},
												] }
												onChange={ ( type ) =>
													updateCondition(
														condition.id,
														{
															type,
														}
													)
												}
											/>
											<SelectControl
												label={ __(
													'Display location',
													'ember-news-ticker'
												) }
												value={ condition.location }
												options={ [
													{
														label: __(
															'Everywhere',
															'ember-news-ticker'
														),
														value: 'everywhere',
													},
													{
														label: __(
															'General pages',
															'ember-news-ticker'
														),
														value: 'general-pages',
													},
													{
														label: __(
															'Specific pages',
															'ember-news-ticker'
														),
														value: 'specific-pages',
													},
												] }
												onChange={ ( location ) =>
													updateCondition(
														condition.id,
														{
															location,
														}
													)
												}
											/>
										</div>
										{ condition.location ===
											'general-pages' && (
											<fieldset className="tickerpress-display-condition__general-pages">
												<legend>
													{ __(
														'Select general page types',
														'ember-news-ticker'
													) }
												</legend>
												{ generalPages.map(
													( page ) => (
														<CheckboxControl
															key={ page.value }
															label={ page.label }
															checked={ condition.generalPages.includes(
																page.value
															) }
															onChange={ (
																checked
															) =>
																updateCondition(
																	condition.id,
																	{
																		generalPages:
																			checked
																				? condition.generalPages.concat(
																						page.value
																					)
																				: condition.generalPages.filter(
																						(
																							value
																						) =>
																							value !==
																							page.value
																					),
																	}
																)
															}
														/>
													)
												) }
											</fieldset>
										) }
										{ condition.location ===
											'specific-pages' && (
											<DisplayConditionPicker
												condition={ condition }
												isVisible
												onChange={ ( changes ) =>
													updateCondition(
														condition.id,
														changes
													)
												}
											/>
										) }
										{ index > 0 && (
											<Button
												className="tickerpress-display-condition__remove"
												variant="tertiary"
												isDestructive
												onClick={ () =>
													removeCondition(
														condition.id
													)
												}
											>
												{ __(
													'Remove condition',
													'ember-news-ticker'
												) }
											</Button>
										) }
									</div>
								)
							) }
						</div>
					</section>
					<OptionWell
						title={ __( 'Scheduled display', 'ember-news-ticker' ) }
						isPro={ ! scheduleAvailable && ! proActive }
					>
						<ScheduleControls
							options={ options }
							updateOption={ updateOption }
							available={ scheduleAvailable }
							weekdaysAvailable={ proFeatures.scheduleWeekdays === true }
							siteTimezone={ siteTimezone }
						/>
					</OptionWell>
					<OptionWell
						title={ __( 'Device targeting', 'ember-news-ticker' ) }
						isPro={ ! deviceTargetingAvailable && ! proActive }
					>
						<p>
							{ __(
								'Choose the devices where this automatically placed ticker can appear. Shortcodes, blocks, and Elementor placements are unaffected.',
								'ember-news-ticker'
							) }
						</p>
						<fieldset className="tickerpress-device-targets">
							<legend>{ __( 'Show on', 'ember-news-ticker' ) }</legend>
							{ [
								[ 'desktop', __( 'Desktop', 'ember-news-ticker' ) ],
								[ 'tablet', __( 'Tablet', 'ember-news-ticker' ) ],
								[ 'mobile', __( 'Mobile', 'ember-news-ticker' ) ],
							].map( ( [ device, label ] ) => (
								<CheckboxControl
									key={ device }
									label={ label }
									checked={ deviceTargets.includes( device ) }
									disabled={ ! deviceTargetingAvailable }
									onChange={ ( checked ) =>
										updateDeviceTarget( device, checked )
									}
								/>
							) ) }
						</fieldset>
						{ ! deviceTargetingAvailable && ! proActive && (
							<p className="tickerpress-display-condition__pro-note">
								{ __(
									'Device targeting is available with Ember News Ticker Pro.',
									'ember-news-ticker'
								) }
							</p>
						) }
					</OptionWell>
				</>
			) }

			<OptionWell title={ __( 'Manual placement', 'ember-news-ticker' ) }>
				{ /* tickerId is 0 until the ticker has a saved post to place. */ }
				<p>
					{ tickerId
						? sprintf(
								/* translators: %d: Ticker post ID. */ __(
									'This ticker will always be available through its shortcode ([tickerpress id="%d"]), Gutenberg block, and Elementor widget.',
									'ember-news-ticker'
								),
								tickerId
							)
						: __(
								'Once this ticker is saved, you can use its shortcode, Gutenberg block, and Elementor widget.',
								'ember-news-ticker'
							) }
				</p>
			</OptionWell>
		</>
	);
}

function GradientFields( { title, prefix, options, updateOption, available } ) {
	const enabled = options[ `${ prefix }Enabled` ] === true;
	return (
		<div
			className="tickerpress-editor__gradient"
			role="group"
			aria-label={ title }
		>
			<ToggleControl
				label={ title }
				checked={ enabled }
				disabled={ ! available }
				onChange={ updateOption( `${ prefix }Enabled` ) }
			/>
			{ available && enabled && (
				<>
					<p className="description">
						{ __(
							'Starts with the background color set above.',
							'ember-news-ticker'
						) }
					</p>
					<div className="tickerpress-editor__control-grid">
						<ColorField
							label={ __( 'End color', 'ember-news-ticker' ) }
							value={ options[ `${ prefix }Color` ] }
							onChange={ updateOption( `${ prefix }Color` ) }
						/>
						<RangeControl
							label={ __(
								'Angle (degrees)',
								'ember-news-ticker'
							) }
							value={ options[ `${ prefix }Angle` ] }
							min={ 0 }
							max={ 360 }
							onChange={ updateOption( `${ prefix }Angle` ) }
						/>
					</div>
				</>
			) }
		</div>
	);
}

function ColorField( {
	label,
	value,
	onChange,
	fallback,
	resetLabel = __( 'Use label color', 'ember-news-ticker' ),
} ) {
	const color = value || fallback;
	return (
		<fieldset className="tickerpress-editor__color-field">
			<legend>{ label }</legend>
			<Dropdown
				className="tickerpress-editor__color-dropdown"
				contentClassName="tickerpress-editor__color-dropdown-content"
				popoverProps={ { placement: 'bottom-start' } }
				renderToggle={ ( { isOpen, onToggle } ) => (
					<Button
						className="tickerpress-editor__color-dropdown-toggle"
						onClick={ onToggle }
						aria-expanded={ isOpen }
					>
						<ColorIndicator colorValue={ color } />
						<span className="tickerpress-editor__color-dropdown-value">
							{ color }
						</span>
					</Button>
				) }
				renderContent={ () => (
					<>
						<ColorPicker
							color={ color }
							onChange={ onChange }
							enableAlpha={ false }
						/>
						{ fallback && (
							<Button
								variant="tertiary"
								disabled={ ! value }
								onClick={ () => onChange( '' ) }
							>
								{ resetLabel }
							</Button>
						) }
					</>
				) }
			/>
		</fieldset>
	);
}

function getSeparator( separator ) {
	if ( separator === 'none' ) {
		return '';
	}

	return separator === 'line' ? '|' : '•';
}

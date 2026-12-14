import {
	Button,
	BaseControl,
	Card,
	CardBody,
	FormToggle,
	Modal,
	Notice,
	SelectControl,
	TextControl,
	TextareaControl,
	ToggleControl,
	Tooltip,
} from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	DndContext,
	KeyboardSensor,
	PointerSensor,
	closestCenter,
	useSensor,
	useSensors,
} from '@dnd-kit/core';
import {
	SortableContext,
	arrayMove,
	sortableKeyboardCoordinates,
	useSortable,
	verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import { restrictToVerticalAxis } from '@dnd-kit/modifiers';
import { CSS } from '@dnd-kit/utilities';
import {
	plus,
	chevronDown,
	chevronUp,
	dragHandle,
	trash,
} from '@wordpress/icons';
import LabelIconPicker from './LabelIconPicker';
import ComponentTabs from './content-types/ComponentTabs';
import LabelShapePicker from './LabelShapePicker';
import ContentPicker from './ContentPicker';
import {
	getContentType,
	getContentTypes,
	subscribeContentTypes,
} from './content-types/registry';
import { getUpsellUrl } from './urls';

export function contentSummary( item ) {
	const definition = getContentType( item.type );
	if ( typeof definition?.summary === 'function' ) {
		return definition.summary( item );
	}

	if ( item.type === 'wordpress-posts' ) {
		if ( item.mode === 'handpicked' ) {
			return __( 'Handpicked posts', 'ember-news-ticker' );
		}

		return sprintf(
			/* translators: 1: Post type label. 2: Maximum result count. 3: Sort order. */ __(
				'%1$s · %2$s items · %3$s',
				'ember-news-ticker'
			),
			__( 'Posts', 'ember-news-ticker' ),
			item.count,
			getOrderLabel( item.order )
		);
	}

	if ( item.text?.trim() ) {
		return item.text;
	}

	const emptySummaries = {
		simple: __( 'Write the message to finish this item.', 'ember-news-ticker' ),
		html: __( 'Add HTML to finish this item.', 'ember-news-ticker' ),
		wysiwyg: __(
			'Write formatted content to finish this item.',
			'ember-news-ticker'
		),
		shortcode: __(
			'Paste a shortcode to finish this item.',
			'ember-news-ticker'
		),
	};

	return (
		emptySummaries[ item.type ] ||
		__( 'No content added yet', 'ember-news-ticker' )
	);
}

function getOrderLabel( order ) {
	const orderLabels = {
		newest: __( 'Newest first', 'ember-news-ticker' ),
		oldest: __( 'Oldest first', 'ember-news-ticker' ),
		alphabetical: __( 'Alphabetical', 'ember-news-ticker' ),
		random: __( 'Random', 'ember-news-ticker' ),
	};

	return orderLabels[ order ] || orderLabels.newest;
}

function ContentTypeLabel( { type, proActive = false, available = false } ) {
	const definition = getContentType( type );

	return (
		<span className="tickerpress-content-type-label">
			{ definition?.label || type }
			{ definition?.isPro && ! proActive && ! available && (
				<span className="tickerpress-content-type-label__pro">
					{ __( 'Pro', 'ember-news-ticker' ) }
				</span>
			) }
		</span>
	);
}

export default function ContentOptions( {
	items,
	setItems,
	options,
	updateOption,
	labelIcons,
	proAvailable = false,
	proActive = false,
	proFeatures = {},
	componentDefaults = {},
} ) {
	const [ chooserOpen, setChooserOpen ] = useState( false );
	const [ expanded, setExpanded ] = useState( null );
	const [ contentTypes, setContentTypes ] = useState( getContentTypes );
	const nextId = useRef( 1 );
	useEffect( () => {
		const refresh = () => setContentTypes( getContentTypes() );
		const unsubscribe = subscribeContentTypes( refresh );
		refresh();
		return unsubscribe;
	}, [] );
	const hasRefreshableContent = items.some(
		( item ) =>
			item.enabled &&
			( item.type === 'wordpress-posts' ||
				getContentType( item.type )?.refreshable === true )
	);
	const liveRefreshAvailable = proFeatures.liveRefresh === true;
	const sensors = useSensors(
		useSensor( PointerSensor, {
			activationConstraint: { distance: 6 },
		} ),
		useSensor( KeyboardSensor, {
			coordinateGetter: sortableKeyboardCoordinates,
		} )
	);
	const update = ( id, changes ) =>
		setItems( ( current ) =>
			current.map( ( item ) =>
				item.id === id ? { ...item, ...changes } : item
			)
		);
	const remove = ( id ) =>
		setItems( ( current ) => current.filter( ( item ) => item.id !== id ) );
	const isAvailable = ( definition ) =>
		! definition?.isPro ||
		( definition.proFeature
			? proFeatures[ definition.proFeature ] === true
			: proAvailable );
	const add = ( definition ) => {
		if ( ! definition || ! isAvailable( definition ) ) {
			return;
		}

		const id = `source-${ Date.now() }-${ nextId.current++ }`;
		setItems( ( current ) => [
			...current,
			{
				id,
				type: definition.id,
				enabled: true,
				...( definition.defaultSettings || {} ),
				...( componentDefaults[ definition.id ] || {} ),
			},
		] );
		setExpanded( id );
		setChooserOpen( false );
	};
	const handleDragEnd = ( { active, over } ) => {
		if ( ! over || active.id === over.id ) {
			return;
		}

		setItems( ( current ) => {
			const sourceIndex = current.findIndex(
				( item ) => item.id === active.id
			);
			const destinationIndex = current.findIndex(
				( item ) => item.id === over.id
			);

			if ( sourceIndex < 0 || destinationIndex < 0 ) {
				return current;
			}

			return arrayMove( current, sourceIndex, destinationIndex );
		} );
	};

	return (
		<>
			<section
				className="tickerpress-editor__well"
				aria-labelledby="tickerpress-label-heading"
			>
				<div className="tickerpress-editor__section-heading">
					<h2 id="tickerpress-label-heading">
						{ __( 'Ticker label', 'ember-news-ticker' ) }
					</h2>
				</div>
				<ToggleControl
					label={ __( 'Show ticker label', 'ember-news-ticker' ) }
					checked={ options.showLabel }
					onChange={ updateOption( 'showLabel' ) }
				/>
				{ options.showLabel && (
					<ToggleControl
						label={ __(
							'Hide label on mobile',
							'ember-news-ticker'
						) }
						checked={ options.hideLabelOnMobile }
						onChange={ updateOption( 'hideLabelOnMobile' ) }
					/>
				) }
				{ options.showLabel && (
					<div className="tickerpress-editor__control-grid tickerpress-editor__label-controls">
						<TextControl
							label={ __( 'Label text', 'ember-news-ticker' ) }
							value={ options.label }
							onChange={ updateOption( 'label' ) }
						/>
						<LabelIconPicker
							icons={ labelIcons }
							value={ options.labelIcon }
							onChange={ updateOption( 'labelIcon' ) }
						/>
						<LabelShapePicker
							value={ options.labelShape }
							onChange={ updateOption( 'labelShape' ) }
						/>
					</div>
				) }
			</section>
			<section
				className="tickerpress-editor__well"
				aria-labelledby="tickerpress-content-heading"
			>
				<div className="tickerpress-editor__section-heading">
					<div>
						<h2 id="tickerpress-content-heading">
							{ __( 'Ticker content', 'ember-news-ticker' ) }
						</h2>
						<p>
							{ __(
								'Add messages, rich text, shortcodes, or posts. Drag to reorder and toggle items on or off.',
								'ember-news-ticker'
							) }
						</p>
					</div>
					<Button
						variant="primary"
						icon={ plus }
						onClick={ () => setChooserOpen( true ) }
					>
						{ __( 'Add content', 'ember-news-ticker' ) }
					</Button>
				</div>
				<DndContext
					sensors={ sensors }
					collisionDetection={ closestCenter }
					modifiers={ [ restrictToVerticalAxis ] }
					onDragEnd={ handleDragEnd }
				>
					<SortableContext
						items={ items.map( ( item ) => item.id ) }
						strategy={ verticalListSortingStrategy }
					>
						<ol className="tickerpress-content-list">
							{ items.map( ( item ) => (
								<SortableContentItem
									key={ item.id }
									itemId={ item.id }
								>
									{ ( dragHandleProps ) => (
										<>
											<div
												className="tickerpress-content-row__header"
												onClickCapture={ ( event ) => {
													// The expand button also provides keyboard access.
													if (
														event.target.closest(
															'.tickerpress-content-row__actions, button'
														)
													) {
														return;
													}

													setExpanded( ( current ) =>
														current === item.id
															? null
															: item.id
													);
												} }
											>
												<Button
													className="tickerpress-content-row__drag-handle"
													variant="tertiary"
													icon={ dragHandle }
													label={ __(
														'Drag to reorder',
														'ember-news-ticker'
													) }
													{ ...dragHandleProps }
												/>
												<div className="tickerpress-content-row__content">
													<span>
														<strong>
															<ContentTypeLabel
																type={
																	item.type
																}
																proActive={
																	proActive
																}
																available={ isAvailable(
																	getContentType(
																		item.type
																	)
																) }
															/>
														</strong>
														<span className="tickerpress-content-row__summary">
															{ contentSummary(
																item
															) }
														</span>
													</span>
												</div>
												<div className="tickerpress-content-row__actions">
													<Tooltip
														text={
															item.enabled
																? __(
																		'Disable content',
																		'ember-news-ticker'
																	)
																: __(
																		'Enable content',
																		'ember-news-ticker'
																	)
														}
													>
														<span className="tickerpress-content-row__toggle">
															<FormToggle
																aria-label={
																	item.enabled
																		? __(
																				'Disable content',
																				'ember-news-ticker'
																			)
																		: __(
																				'Enable content',
																				'ember-news-ticker'
																			)
																}
																checked={
																	item.enabled
																}
																onChange={ (
																	event
																) =>
																	update(
																		item.id,
																		{
																			enabled:
																				event
																					.target
																					.checked,
																		}
																	)
																}
															/>
														</span>
													</Tooltip>
													<Button
														showTooltip
														className="tickerpress-content-row__icon-action tickerpress-content-row__expand"
														variant="tertiary"
														icon={
															expanded === item.id
																? chevronUp
																: chevronDown
														}
														label={
															expanded === item.id
																? __(
																		'Collapse content settings',
																		'ember-news-ticker'
																	)
																: __(
																		'Expand content settings',
																		'ember-news-ticker'
																	)
														}
														aria-expanded={
															expanded === item.id
														}
														aria-controls={ `${ item.id }-controls` }
														onClick={ () =>
															setExpanded(
																expanded ===
																	item.id
																	? null
																	: item.id
															)
														}
													/>
												</div>
											</div>
											<div
												id={ `${ item.id }-controls` }
												hidden={ expanded !== item.id }
												className="tickerpress-content-row__controls"
											>
												<ComponentTabs
													item={ item }
													update={ ( changes ) =>
														update(
															item.id,
															changes
														)
													}
													DesignControls={
														getContentType(
															item.type
														)?.DesignControls
													}
													isVisible={
														expanded === item.id
													}
													renderContent={ (
														isVisible
													) => (
														<>
															{ getContentType(
																item.type
															)?.Controls && (
																<RegisteredContentControls
																	DesignControls={
																		getContentType(
																			item.type
																		)
																			?.DesignControls
																	}
																	item={
																		item
																	}
																	isVisible={
																		isVisible
																	}
																	Controls={
																		getContentType(
																			item.type
																		)
																			.Controls
																	}
																	update={ (
																		changes
																	) =>
																		update(
																			item.id,
																			changes
																		)
																	}
																/>
															) }
															{ item.type ===
																'wordpress-posts' && (
																<PostsFields
																	item={
																		item
																	}
																	isVisible={
																		isVisible
																	}
																	update={ (
																		changes
																	) =>
																		update(
																			item.id,
																			changes
																		)
																	}
																/>
															) }
															{ getContentType(
																item.type
															)?.isPro &&
																! getContentType(
																	item.type
																)?.Controls && (
																	<Notice
																		status="warning"
																		isDismissible={
																			false
																		}
																	>
																		{ proActive
																			? __(
																					'This content type’s controls are unavailable.',
																					'ember-news-ticker'
																				)
																			: __(
																					'This content type needs its compatible Ember News Ticker Pro controls to edit.',
																					'ember-news-ticker'
																				) }
																	</Notice>
																) }
															{ ! getContentType(
																item.type
															)?.Controls &&
																! getContentType(
																	item.type
																)?.isPro &&
																item.type !==
																	'wordpress-posts' && (
																	<>
																		<ContentField
																			item={
																				item
																			}
																			isVisible={
																				isVisible
																			}
																			onChange={ (
																				text
																			) =>
																				update(
																					item.id,
																					{
																						text,
																					}
																				)
																			}
																		/>
																	</>
																) }
														</>
													) }
												/>
												<Button
													className="tickerpress-content-row__remove"
													variant="tertiary"
													icon={ trash }
													onClick={ () =>
														remove( item.id )
													}
												>
													{ __(
														'Remove',
														'ember-news-ticker'
													) }
												</Button>
											</div>
										</>
									) }
								</SortableContentItem>
							) ) }
						</ol>
					</SortableContext>
				</DndContext>
				<ToggleControl
					label={ __( 'Open links in a new tab', 'ember-news-ticker' ) }
					checked={ options.newTab }
					onChange={ updateOption( 'newTab' ) }
				/>
				<ToggleControl
					label={ __( 'Show close button', 'ember-news-ticker' ) }
					help={
						options.automaticPlacement
							? __(
									'Let visitors dismiss this ticker for the current page view.',
									'ember-news-ticker'
								)
							: __(
									'Enable automatic placement to use the close button.',
									'ember-news-ticker'
								)
					}
					checked={ options.showCloseButton }
					disabled={ ! options.automaticPlacement }
					onChange={ updateOption( 'showCloseButton' ) }
				/>
			</section>
			{ hasRefreshableContent && (
				<section
					className="tickerpress-editor__well"
					aria-labelledby="tickerpress-content-refresh-heading"
				>
					<div className="tickerpress-editor__section-heading">
						<h2
							id="tickerpress-content-refresh-heading"
							className="tickerpress-editor__section-title"
						>
							{ __( 'Content refresh', 'ember-news-ticker' ) }
							{ ! liveRefreshAvailable && ! proActive && (
								<span className="tickerpress-content-type-label__pro">
									{ __( 'Pro', 'ember-news-ticker' ) }
								</span>
							) }
						</h2>
					</div>
					<p>
						{ __(
							'Check for updated sourced content in the background. Manual content is unaffected.',
							'ember-news-ticker'
						) }
					</p>
					<ToggleControl
						label={ __( 'Live refresh', 'ember-news-ticker' ) }
						checked={ options.liveRefresh }
						disabled={ ! liveRefreshAvailable }
						onChange={ updateOption( 'liveRefresh' ) }
					/>
					{ options.liveRefresh && liveRefreshAvailable && (
						<SelectControl
							label={ __( 'Refresh interval', 'ember-news-ticker' ) }
							value={ options.refreshInterval }
							options={ [
								{
									label: __( 'Every minute', 'ember-news-ticker' ),
									value: 60,
								},
								{
									label: __(
										'Every 5 minutes',
										'ember-news-ticker'
									),
									value: 300,
								},
								{
									label: __(
										'Every 15 minutes',
										'ember-news-ticker'
									),
									value: 900,
								},
								{
									label: __(
										'Every 30 minutes',
										'ember-news-ticker'
									),
									value: 1800,
								},
								{
									label: __( 'Every hour', 'ember-news-ticker' ),
									value: 3600,
								},
							] }
							onChange={ ( refreshInterval ) =>
								updateOption( 'refreshInterval' )(
									Number( refreshInterval )
								)
							}
						/>
					) }
					{ ! liveRefreshAvailable && ! proActive && (
						<p className="tickerpress-display-condition__pro-note">
							{ __(
								'Live refresh is available with Ember News Ticker Pro.',
								'ember-news-ticker'
							) }
						</p>
					) }
				</section>
			) }
			{ chooserOpen && (
				<Modal
					className="tickerpress-add-content-modal"
					title={ __( 'Add content', 'ember-news-ticker' ) }
					onRequestClose={ () => setChooserOpen( false ) }
				>
					<div className="tickerpress-source-choices">
						{ contentTypes.map( ( type ) => (
							<Card
								key={ type.id }
								className="tickerpress-source-choice"
							>
								<CardBody>
									<span className="tickerpress-source-choice__title">
										<ContentTypeLabel
											type={ type.id }
											proActive={ proActive }
											available={ isAvailable( type ) }
										/>
									</span>
									<span className="tickerpress-source-choice__description">
										{ type.description }
									</span>
									{ isAvailable( type ) && (
										<Button
											variant="secondary"
											size="compact"
											onClick={ () => add( type ) }
										>
											{ __( 'Add', 'ember-news-ticker' ) }
										</Button>
									) }
									{ ! isAvailable( type ) && proActive && (
										<Button
											variant="secondary"
											size="compact"
											disabled
										>
											{ __(
												'Unavailable',
												'ember-news-ticker'
											) }
										</Button>
									) }
									{ ! isAvailable( type ) && ! proActive && (
										<Button
											variant="secondary"
											size="compact"
											href={ getUpsellUrl( {
												content: `add-content-${ type.id }`,
											} ) }
											target="_blank"
											rel="noopener noreferrer"
										>
											{ __( 'Buy now', 'ember-news-ticker' ) }
										</Button>
									) }
								</CardBody>
							</Card>
						) ) }
					</div>
				</Modal>
			) }
		</>
	);
}

function SortableContentItem( { itemId, children } ) {
	const {
		attributes,
		listeners,
		setNodeRef,
		transform,
		transition,
		isDragging,
	} = useSortable( { id: itemId } );
	const style = {
		transform: CSS.Transform.toString( transform ),
		transition,
	};

	return (
		<li
			ref={ setNodeRef }
			className={ `tickerpress-content-row${ isDragging ? ' is-dragging' : '' }` }
			style={ style }
		>
			{ children( { ...attributes, ...listeners } ) }
		</li>
	);
}

function RegisteredContentControls( { Controls, ...props } ) {
	return <Controls { ...props } />;
}

function ContentField( { item, onChange, isVisible } ) {
	if ( item.type === 'wysiwyg' ) {
		if ( ! isVisible ) {
			return null;
		}

		return (
			<BaseControl className="tickerpress-content-row__rich-text-control">
				<BaseControl.VisualLabel>
					{ __( 'WYSIWYG', 'ember-news-ticker' ) }
				</BaseControl.VisualLabel>
				<ClassicRichText
					itemId={ item.id }
					value={ item.text }
					onChange={ onChange }
				/>
			</BaseControl>
		);
	}

	if ( item.type === 'html' ) {
		return (
			<TextareaControl
				label={ __( 'HTML', 'ember-news-ticker' ) }
				value={ item.text }
				onChange={ onChange }
			/>
		);
	}

	return (
		<TextControl
			label={ getContentType( item.type )?.label || item.type }
			value={ item.text }
			onChange={ onChange }
		/>
	);
}

function ClassicRichText( { itemId, value, onChange } ) {
	const editorId = `tickerpress-wysiwyg-${ itemId }`;
	const onChangeRef = useRef( onChange );

	useEffect( () => {
		onChangeRef.current = onChange;
	}, [ onChange ] );

	useEffect( () => {
		const timer = setTimeout( () => {
			const editor = window.wp?.editor;

			if ( ! editor?.initialize ) {
				return;
			}

			editor.remove( editorId );
			editor.initialize( editorId, {
				mediaButtons: false,
				quicktags: false,
				tinymce: {
					wpautop: true,
					plugins: 'lists,paste,wordpress,wplink',
					inline_boundaries: false,
					toolbar1:
						'bold,italic,underline,bullist,numlist,link,unlink,undo,redo',
					setup: ( instance ) => {
						instance.on( 'change keyup undo redo', () => {
							onChangeRef.current(
								instance.getContent().replace( /\u00a0/g, ' ' )
							);
						} );
					},
				},
			} );
		}, 100 );

		return () => {
			clearTimeout( timer );
			window.wp?.editor?.remove( editorId );
		};
	}, [ editorId ] );

	return (
		<div className="tickerpress-content-row__rich-text-wrapper">
			<textarea
				id={ editorId }
				className="tickerpress-content-row__rich-text"
				defaultValue={ value || '' }
				onChange={ ( event ) => onChange( event.target.value ) }
				aria-label={ __( 'WYSIWYG content', 'ember-news-ticker' ) }
				placeholder={ __( 'Write formatted content…', 'ember-news-ticker' ) }
			/>
		</div>
	);
}

function PostsFields( { item, update, isVisible } ) {
	return (
		<>
			<SelectControl
				label={ __( 'Selection', 'ember-news-ticker' ) }
				value={ item.mode }
				options={ [
					{
						value: 'automatic',
						label: __( 'Automatic query', 'ember-news-ticker' ),
					},
					{
						value: 'handpicked',
						label: __( 'Handpick entries', 'ember-news-ticker' ),
					},
				] }
				onChange={ ( mode ) => update( { mode } ) }
			/>
			{ item.mode === 'automatic' ? (
				<div className="tickerpress-editor__control-grid">
					<TextControl
						type="number"
						min="1"
						label={ __( 'Maximum items', 'ember-news-ticker' ) }
						value={ item.count }
						onChange={ ( count ) => update( { count } ) }
					/>
					<SelectControl
						label={ __( 'Order', 'ember-news-ticker' ) }
						value={ item.order }
						options={ [
							{
								value: 'newest',
								label: __( 'Newest first', 'ember-news-ticker' ),
							},
							{
								value: 'oldest',
								label: __( 'Oldest first', 'ember-news-ticker' ),
							},
							{
								value: 'alphabetical',
								label: __( 'Alphabetical', 'ember-news-ticker' ),
							},
							{
								value: 'random',
								label: __( 'Random', 'ember-news-ticker' ),
							},
						] }
						onChange={ ( order ) => update( { order } ) }
					/>
					<TextControl
						type="number"
						min="0"
						label={ __( 'Skip first items', 'ember-news-ticker' ) }
						value={ item.offset }
						onChange={ ( offset ) => update( { offset } ) }
					/>
					<>
						<ContentPicker
							label={ __( 'Categories', 'ember-news-ticker' ) }
							kind="terms"
							taxonomy="category"
							value={ item.categoryIds }
							isVisible={ isVisible }
							onChange={ ( categoryIds ) =>
								update( { categoryIds } )
							}
						/>
						<ContentPicker
							label={ __( 'Tags', 'ember-news-ticker' ) }
							kind="terms"
							taxonomy="post_tag"
							value={ item.tagIds }
							isVisible={ isVisible }
							onChange={ ( tagIds ) => update( { tagIds } ) }
						/>
					</>
				</div>
			) : (
				<ContentPicker
					label={ __( 'Search and select entries', 'ember-news-ticker' ) }
					value={ item.selectedIds }
					isVisible={ isVisible }
					onChange={ ( selectedIds ) => update( { selectedIds } ) }
				/>
			) }
			{ [
				[ 'image', __( 'Show featured image', 'ember-news-ticker' ) ],
				[ 'date', __( 'Show date', 'ember-news-ticker' ) ],
				[ 'category', __( 'Show term label', 'ember-news-ticker' ) ],
			].map( ( [ key, label ] ) => (
				<ToggleControl
					key={ key }
					label={ label }
					checked={ item[ key ] }
					onChange={ ( value ) => update( { [ key ]: value } ) }
				/>
			) ) }
		</>
	);
}

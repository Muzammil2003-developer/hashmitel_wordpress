import apiFetch from '@wordpress/api-fetch';
import { Button, Notice, SelectControl } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { plus, trash } from '@wordpress/icons';
import ContentPicker from './ContentPicker';

/**
 * Edits saved content and taxonomy references for one display condition.
 *
 * @param {Object}   props           - Component properties.
 * @param {Object}   props.condition - Current condition.
 * @param {Function} props.onChange  - Updates the condition.
 * @param {boolean}  props.isVisible - Whether selectors should load data.
 */
export default function DisplayConditionPicker( {
	condition,
	onChange,
	isVisible,
} ) {
	const [ taxonomies, setTaxonomies ] = useState( [] );
	const specific = condition.specificPages || { contentIds: [], terms: [] };
	const termRules = specific.terms || [];

	useEffect( () => {
		if ( ! isVisible ) {
			return undefined;
		}
		let active = true;
		apiFetch( { path: '/tickerpress/v1/content/taxonomies?post_type=any' } )
			.then( ( available ) => {
				if ( active ) {
					setTaxonomies( available );
				}
			} )
			.catch( () => {
				if ( active ) {
					setTaxonomies( [] );
				}
			} );
		return () => {
			active = false;
		};
	}, [ isVisible ] );

	const updateSpecific = ( changes ) =>
		onChange( {
			specificPages: {
				contentIds: specific.contentIds || [],
				terms: termRules,
				...changes,
			},
		} );
	const updateTermRule = ( index, changes ) =>
		updateSpecific( {
			terms: termRules.map( ( rule, ruleIndex ) =>
				ruleIndex === index ? { ...rule, ...changes } : rule
			),
		} );
	const addTermRule = () => {
		const firstTaxonomy = taxonomies[ 0 ]?.id || 'category';
		updateSpecific( {
			terms: termRules.concat( {
				taxonomy: firstTaxonomy,
				ids: [],
				match: 'archive',
			} ),
		} );
	};

	return (
		<div className="tickerpress-specific-condition">
			<ContentPicker
				label={ __(
					'Specific posts, pages, or content',
					'ember-news-ticker'
				) }
				postType="any"
				value={ specific.contentIds || [] }
				isVisible={ isVisible }
				onChange={ ( contentIds ) => updateSpecific( { contentIds } ) }
			/>
			<div className="tickerpress-specific-condition__terms-heading">
				<h3>{ __( 'Specific terms', 'ember-news-ticker' ) }</h3>
				<Button
					variant="secondary"
					icon={ plus }
					disabled={ ! taxonomies.length }
					onClick={ addTermRule }
				>
					{ __( 'Add term rule', 'ember-news-ticker' ) }
				</Button>
			</div>
			{ termRules.map( ( rule, index ) => {
				const taxonomyOptions = taxonomies.map( ( taxonomy ) => ( {
					value: taxonomy.id,
					label: taxonomy.label,
				} ) );
				if (
					! taxonomyOptions.some(
						( option ) => option.value === rule.taxonomy
					)
				) {
					taxonomyOptions.push( {
						value: rule.taxonomy,
						label: rule.taxonomy,
					} );
				}
				return (
					<div
						className="tickerpress-specific-condition__term-rule"
						key={ `${ rule.taxonomy }-${ index }` }
					>
						<div className="tickerpress-editor__control-grid">
							<SelectControl
								label={ __( 'Taxonomy', 'ember-news-ticker' ) }
								value={ rule.taxonomy }
								options={ taxonomyOptions }
								onChange={ ( taxonomy ) =>
									updateTermRule( index, {
										taxonomy,
										ids: [],
									} )
								}
							/>
							<SelectControl
								label={ __( 'Match', 'ember-news-ticker' ) }
								value={ rule.match || 'archive' }
								options={ [
									{
										value: 'archive',
										label: __(
											'Term archive',
											'ember-news-ticker'
										),
									},
									{
										value: 'has-term',
										label: __(
											'Content assigned to term',
											'ember-news-ticker'
										),
									},
								] }
								onChange={ ( match ) =>
									updateTermRule( index, { match } )
								}
							/>
						</div>
						<ContentPicker
							label={ __( 'Terms', 'ember-news-ticker' ) }
							kind="terms"
							postType="any"
							taxonomy={ rule.taxonomy }
							value={ rule.ids || [] }
							isVisible={ isVisible }
							onChange={ ( ids ) =>
								updateTermRule( index, { ids } )
							}
						/>
						<Button
							variant="tertiary"
							isDestructive
							icon={ trash }
							onClick={ () =>
								updateSpecific( {
									terms: termRules.filter(
										( _, ruleIndex ) => ruleIndex !== index
									),
								} )
							}
						>
							{ __( 'Remove term rule', 'ember-news-ticker' ) }
						</Button>
					</div>
				);
			} ) }
			{ condition.legacySpecificPages && (
				<Notice status="warning" isDismissible={ false }>
					<p>
						{ __(
							'Previously entered free-text references need to be selected again:',
							'ember-news-ticker'
						) }{ ' ' }
						{ condition.legacySpecificPages }
					</p>
					<Button
						variant="tertiary"
						onClick={ () =>
							onChange( { legacySpecificPages: '' } )
						}
					>
						{ __( 'Clear old reference text', 'ember-news-ticker' ) }
					</Button>
				</Notice>
			) }
		</div>
	);
}

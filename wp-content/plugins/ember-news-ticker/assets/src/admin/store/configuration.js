/**
 * Maps the persisted PHP configuration to the editor's current flat state.
 * PHP supplies the schema/defaults; this module only reshapes them for controls.
 *
 * @param {Object} configuration     Persisted configuration.
 * @param {Object} defaults          Current PHP schema defaults.
 * @param {Object} componentDefaults Per-type PHP setting defaults.
 * @return {{options: Object, items: Array}} Hydrated editor state.
 */
export function hydrateConfiguration(
	configuration = {},
	defaults = {},
	componentDefaults = {}
) {
	const groups = [ 'content', 'design', 'animation', 'placement' ];
	const options = {};

	groups.forEach( ( group ) => {
		Object.assign(
			options,
			defaults[ group ] || {},
			configuration[ group ] || {}
		);
	} );
	options.displayConditions =
		configuration.displayConditions || defaults.displayConditions || [];
	options.extras = Array.isArray( configuration.extras )
		? configuration.extras
		: [];

	const components = Array.isArray( configuration.components )
		? configuration.components
		: [];
	const items = components.map( ( component ) => ( {
		...( componentDefaults[ component.type ] || {} ),
		...( component.settings || {} ),
		id: component.id,
		type: component.type,
		enabled: component.enabled !== false,
	} ) );

	return { options, items };
}

/**
 * Rebuilds the grouped saved configuration from editor state.
 *
 * Existing extension keys at the root and in known setting groups are retained
 * when the current UI does not understand them.
 *
 * @param {Object} options  Flat editor options.
 * @param {Array}  items    Flat editor component instances.
 * @param {Object} current  Current persisted configuration.
 * @param {Object} defaults Current PHP schema defaults.
 * @return {Object} Versioned configuration suitable for server validation.
 */
export function serializeConfiguration(
	options,
	items,
	current = {},
	defaults = {}
) {
	const configuration = {
		...defaults,
		...current,
		schemaVersion: defaults.schemaVersion || current.schemaVersion || 1,
		enabled: current.enabled !== false,
	};

	[ 'content', 'design', 'animation', 'placement' ].forEach( ( group ) => {
		const groupDefaults = defaults[ group ] || {};
		const groupValues = {
			...groupDefaults,
			...( current[ group ] || {} ),
		};

		Object.keys( groupDefaults ).forEach( ( key ) => {
			if ( Object.prototype.hasOwnProperty.call( options, key ) ) {
				groupValues[ key ] = options[ key ];
			}
		} );
		configuration[ group ] = groupValues;
	} );

	configuration.displayConditions = Array.isArray( options.displayConditions )
		? options.displayConditions
		: current.displayConditions || defaults.displayConditions || [];
	configuration.extras = Array.isArray( options.extras )
		? options.extras
		: current.extras || defaults.extras || [];
	configuration.components = items.map( ( item ) => {
		const { id, type, enabled, ...settings } = item;
		return {
			id,
			type,
			enabled: enabled !== false,
			settings,
		};
	} );

	return configuration;
}

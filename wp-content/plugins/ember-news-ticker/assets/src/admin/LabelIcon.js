export function getLabelIcon( icons, id ) {
	return icons.find( ( icon ) => icon.id === id );
}

export default function LabelIcon( { icon, className = '', size = 20 } ) {
	if ( ! icon?.shapes?.length ) {
		return null;
	}

	return (
		<svg
			className={ className }
			width={ size }
			height={ size }
			viewBox={ icon.viewBox }
			fill="none"
			stroke="currentColor"
			strokeWidth="2"
			strokeLinecap="round"
			strokeLinejoin="round"
			aria-hidden="true"
			focusable="false"
		>
			{ icon.shapes.map( ( shape, index ) => {
				const key = `${ shape.type }-${ index }`;

				if ( shape.type === 'circle' ) {
					return <circle key={ key } { ...shape.attributes } />;
				}

				if ( shape.type === 'rect' ) {
					return <rect key={ key } { ...shape.attributes } />;
				}

				return <path key={ key } { ...shape.attributes } />;
			} ) }
		</svg>
	);
}

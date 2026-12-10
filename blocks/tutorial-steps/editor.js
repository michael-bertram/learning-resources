( function ( wp ) {
	const el = wp.element.createElement;
	const Fragment = wp.element.Fragment;
	const __ = wp.i18n.__;
	const InspectorControls = wp.blockEditor.InspectorControls;
	const useBlockProps = wp.blockEditor.useBlockProps;
	const PanelBody = wp.components.PanelBody;
	const SelectControl = wp.components.SelectControl;
	const ToggleControl = wp.components.ToggleControl;
	const ServerSideRender = wp.serverSideRender;

	wp.blocks.registerBlockType( 'learning-resources/tutorial-steps', {
		edit: function ( props ) {
			const attributes = props.attributes;
			const blockProps = useBlockProps();
			return el( Fragment, null,
				el( InspectorControls, null,
					el( PanelBody, { title: __( 'Steps', 'learning-resources' ) },
						el( SelectControl, {
							label: __( 'Step heading level', 'learning-resources' ),
							value: attributes.headingLevel,
							options: [ 2, 3, 4 ].map( function ( level ) { return { label: 'H' + level, value: level }; } ),
							onChange: function ( value ) { props.setAttributes( { headingLevel: parseInt( value, 10 ) } ); }
						} ),
						el( ToggleControl, {
							label: __( 'Show code examples', 'learning-resources' ),
							checked: attributes.showCode,
							onChange: function ( value ) { props.setAttributes( { showCode: value } ); }
						} )
					)
				),
				el( 'div', blockProps,
					el( ServerSideRender, { block: 'learning-resources/tutorial-steps', attributes: attributes, EmptyResponsePlaceholder: function () {
						return el( 'p', null, __( 'Add steps in the Tutorial Details panel to see them here.', 'learning-resources' ) );
					} } )
				)
			);
		},
		save: function () { return null; }
	} );
} )( window.wp );

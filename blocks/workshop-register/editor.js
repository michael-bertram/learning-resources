( function ( wp ) {
	const el = wp.element.createElement;
	const Fragment = wp.element.Fragment;
	const __ = wp.i18n.__;
	const InspectorControls = wp.blockEditor.InspectorControls;
	const useBlockProps = wp.blockEditor.useBlockProps;
	const PanelBody = wp.components.PanelBody;
	const TextControl = wp.components.TextControl;
	const ServerSideRender = wp.serverSideRender;

	wp.blocks.registerBlockType( 'learning-resources/workshop-register', {
		edit: function ( props ) {
			const attributes = props.attributes;
			const blockProps = useBlockProps();
			const postId = props.context && props.context.postId;
			return el( Fragment, null,
				el( InspectorControls, null,
					el( PanelBody, { title: __( 'Labels', 'learning-resources' ) },
						el( TextControl, {
							label: __( 'Button text', 'learning-resources' ),
							help: __( 'Default: Register', 'learning-resources' ),
							value: attributes.buttonText,
							onChange: function ( value ) { props.setAttributes( { buttonText: value } ); }
						} ),
						el( TextControl, {
							label: __( 'Button text when full', 'learning-resources' ),
							help: __( 'Default: Join the waitlist', 'learning-resources' ),
							value: attributes.waitlistText,
							onChange: function ( value ) { props.setAttributes( { waitlistText: value } ); }
						} )
					)
				),
				el( 'div', blockProps,
					postId
						? el( ServerSideRender, { block: 'learning-resources/workshop-register', attributes: attributes, urlQueryArgs: { post_id: postId } } )
						: el( 'p', { className: 'lr-register__note' }, __( 'The registration form for the workshop being viewed appears here.', 'learning-resources' ) )
				)
			);
		}
	} );
} )( window.wp );

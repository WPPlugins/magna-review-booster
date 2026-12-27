/**
 * Review Booster form block (editor). Rendered on the server so the editor preview matches the site.
 */
( function ( wp ) {
	'use strict';
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var Disabled = wp.components.Disabled;
	var ServerSideRender = wp.serverSideRender;

	wp.blocks.registerBlockType( 'magna-review-booster/review-form', {
		edit: function ( props ) {
			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Form', 'magna-review-booster' ) },
						el( TextControl, {
							label: __( 'Heading (leave empty to use the one in settings)', 'magna-review-booster' ),
							value: props.attributes.heading,
							onChange: function ( value ) {
								props.setAttributes( { heading: value } );
							},
						} )
					)
				),
				el( Disabled, null, el( ServerSideRender, { block: 'magna-review-booster/review-form', attributes: props.attributes } ) )
			);
		},
		save: function () {
			return null;
		},
	} );
}( window.wp ) );

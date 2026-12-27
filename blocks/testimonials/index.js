/**
 * Review Booster testimonials block (editor).
 */
( function ( wp ) {
	'use strict';
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var RangeControl = wp.components.RangeControl;
	var Disabled = wp.components.Disabled;
	var ServerSideRender = wp.serverSideRender;

	wp.blocks.registerBlockType( 'magna-review-booster/testimonials', {
		edit: function ( props ) {
			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Testimonials', 'magna-review-booster' ) },
						el( RangeControl, {
							label: __( 'How many to show', 'magna-review-booster' ),
							min: 1,
							max: 24,
							value: props.attributes.count,
							onChange: function ( value ) {
								props.setAttributes( { count: value } );
							},
						} )
					)
				),
				el( Disabled, null, el( ServerSideRender, { block: 'magna-review-booster/testimonials', attributes: props.attributes } ) )
			);
		},
		save: function () {
			return null;
		},
	} );
}( window.wp ) );

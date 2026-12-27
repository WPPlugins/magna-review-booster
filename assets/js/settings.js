/**
 * Magna Review Booster settings: turns the accent color field into the WordPress color picker.
 */
( function ( $ ) {
	'use strict';
	$( function () {
		if ( $.fn.wpColorPicker ) {
			$( '.magna-rb-color' ).wpColorPicker();
		}
	} );
}( jQuery ) );

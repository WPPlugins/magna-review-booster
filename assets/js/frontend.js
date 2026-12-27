/**
 * Magna Review Booster: counts taps on the public review button.
 * Sends only the star rating the visitor picked (if any) to this site. No cookies, no third parties.
 */
( function () {
	'use strict';
	document.addEventListener( 'click', function ( event ) {
		var link = event.target.closest ? event.target.closest( '[data-magna-rb-click]' ) : null;
		if ( ! link ) {
			return;
		}
		var wrap = link.closest( '.magna-rb' );
		var checked = wrap ? wrap.querySelector( 'input[name="magna_rb_rating"]:checked' ) : null;
		var data = new FormData();
		data.append( 'rating', checked ? checked.value : '0' );
		var url = link.getAttribute( 'data-magna-rb-click' );
		if ( navigator.sendBeacon ) {
			navigator.sendBeacon( url, data );
		} else if ( window.fetch ) {
			window.fetch( url, { method: 'POST', body: data, credentials: 'omit', keepalive: true } );
		}
	} );
}() );

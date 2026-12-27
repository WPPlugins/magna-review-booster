/**
 * Magna Review Booster admin: QR code, copy link, download and print a counter card.
 * Everything runs in the browser. The QR code is drawn locally, nothing is sent anywhere.
 */
( function () {
	'use strict';
	var __ = window.wp && window.wp.i18n ? window.wp.i18n.__ : function ( text ) {
		return text;
	};
	var box = document.getElementById( 'magna-rb-qr' );
	if ( ! box || typeof window.qrcode !== 'function' ) {
		return;
	}
	var url = box.getAttribute( 'data-url' );
	var name = box.getAttribute( 'data-name' ) || '';

	function makeQr() {
		var qr = window.qrcode( 0, 'M' );
		qr.addData( url );
		qr.make();
		return qr;
	}

	function drawCanvas( size ) {
		var qr = makeQr();
		var count = qr.getModuleCount();
		var quiet = 4;
		var cell = Math.floor( size / ( count + quiet * 2 ) );
		var real = cell * ( count + quiet * 2 );
		var canvas = document.createElement( 'canvas' );
		canvas.width = real;
		canvas.height = real;
		var ctx = canvas.getContext( '2d' );
		ctx.fillStyle = '#ffffff';
		ctx.fillRect( 0, 0, real, real );
		ctx.fillStyle = '#0e1424';
		for ( var r = 0; r < count; r++ ) {
			for ( var c = 0; c < count; c++ ) {
				if ( qr.isDark( r, c ) ) {
					ctx.fillRect( ( c + quiet ) * cell, ( r + quiet ) * cell, cell, cell );
				}
			}
		}
		return canvas;
	}

	var preview = drawCanvas( 600 );
	var img = document.createElement( 'img' );
	img.src = preview.toDataURL( 'image/png' );
	img.alt = __( 'QR code for your review page', 'magna-review-booster' );
	box.appendChild( img );

	var copy = document.getElementById( 'magna-rb-copy' );
	if ( copy ) {
		copy.addEventListener( 'click', function () {
			var field = document.getElementById( 'magna-rb-link' );
			var done = function () {
				copy.textContent = __( 'Copied!', 'magna-review-booster' );
			};
			if ( navigator.clipboard ) {
				navigator.clipboard.writeText( url ).then( done );
			} else if ( field ) {
				field.select();
				document.execCommand( 'copy' );
				done();
			}
		} );
	}

	var download = document.getElementById( 'magna-rb-download' );
	if ( download ) {
		download.addEventListener( 'click', function () {
			var a = document.createElement( 'a' );
			a.href = drawCanvas( 1200 ).toDataURL( 'image/png' );
			a.download = 'review-qr-code.png';
			document.body.appendChild( a );
			a.click();
			a.remove();
		} );
	}

	var print = document.getElementById( 'magna-rb-print' );
	var printQr = document.getElementById( 'magna-rb-print-qr' );
	if ( print && printQr ) {
		print.addEventListener( 'click', function () {
			// The card is part of this page and styled by admin.css (@media print), so nothing is injected.
			printQr.textContent = '';
			var q = document.createElement( 'img' );
			q.alt = '';
			q.addEventListener( 'load', function () {
				document.body.classList.add( 'magna-rb-printing' );
				window.print();
			} );
			q.src = drawCanvas( 800 ).toDataURL( 'image/png' );
			printQr.appendChild( q );
		} );
		window.addEventListener( 'afterprint', function () {
			document.body.classList.remove( 'magna-rb-printing' );
		} );
	}
}() );

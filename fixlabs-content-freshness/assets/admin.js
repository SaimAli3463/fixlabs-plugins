/* FixLabs Content Freshness: batch scanner. */
( function () {
	'use strict';

	var box = document.getElementById( 'cfchk-scan' );
	if ( ! box || typeof window.cfchkScan === 'undefined' ) {
		return;
	}

	var cfg = window.cfchkScan;
	var text = box.querySelector( '.cfchk-scan__text' );
	var button = box.querySelector( '.cfchk-scan__start' );
	var running = false;

	function show( message ) {
		text.textContent = message;
	}

	function step() {
		var body = new FormData();
		body.append( 'action', 'cfchk_scan_batch' );
		body.append( 'nonce', cfg.nonce );

		fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( json ) {
				if ( ! json || ! json.success ) {
					throw new Error( 'scan failed' );
				}
				var left = parseInt( json.data.left, 10 ) || 0;
				if ( left > 0 ) {
					show( cfg.left.replace( '%s', left.toLocaleString() ) );
					step();
				} else {
					show( cfg.done );
					window.location.reload();
				}
			} )
			.catch( function () {
				running = false;
				button.disabled = false;
				show( cfg.failed );
			} );
	}

	function start() {
		if ( running ) {
			return;
		}
		running = true;
		button.disabled = true;
		show( cfg.left.replace( '%s', ( parseInt( box.getAttribute( 'data-left' ), 10 ) || 0 ).toLocaleString() ) );
		step();
	}

	button.addEventListener( 'click', start );

	// Small sites: start straight away so results appear on first visit.
	if ( ( parseInt( box.getAttribute( 'data-left' ), 10 ) || 0 ) <= 500 ) {
		start();
	}
} )();

/* FixLabs Keyword Cannibalization: batch reader and analysis. */
( function () {
	'use strict';

	var box = document.getElementById( 'kcchk-scan' );
	if ( ! box || typeof window.kcchkScan === 'undefined' ) {
		return;
	}

	var cfg = window.kcchkScan;
	var text = box.querySelector( '.kcchk-scan__text' );
	var button = box.querySelector( '.kcchk-scan__start' );
	var running = false;

	function call( action ) {
		var body = new FormData();
		body.append( 'action', action );
		body.append( 'nonce', cfg.nonce );
		return fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( json ) {
				if ( ! json || ! json.success ) {
					throw new Error( action + ' failed' );
				}
				return json.data;
			} );
	}

	function fail() {
		running = false;
		button.disabled = false;
		text.textContent = cfg.failed;
	}

	function analyze() {
		text.textContent = cfg.comparing;
		call( 'kcchk_analyze' )
			.then( function () {
				text.textContent = cfg.done;
				window.location.reload();
			} )
			.catch( fail );
	}

	function sign() {
		call( 'kcchk_sign' )
			.then( function ( data ) {
				var left = parseInt( data.left, 10 ) || 0;
				if ( left > 0 ) {
					text.textContent = cfg.reading.replace( '%s', left.toLocaleString() );
					sign();
				} else {
					analyze();
				}
			} )
			.catch( fail );
	}

	function start() {
		if ( running ) {
			return;
		}
		running = true;
		button.disabled = true;
		var left = parseInt( box.getAttribute( 'data-left' ), 10 ) || 0;
		if ( left > 0 ) {
			text.textContent = cfg.reading.replace( '%s', left.toLocaleString() );
			sign();
		} else {
			analyze();
		}
	}

	button.addEventListener( 'click', start );

	// Start straight away unless the site is very large.
	if ( ( parseInt( box.getAttribute( 'data-left' ), 10 ) || 0 ) <= 3000 ) {
		start();
	}
} )();

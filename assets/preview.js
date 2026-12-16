/**
 * WP Custom Login Page: runs inside the preview iframe.
 *
 * Receives the current form state from the settings screen (same origin
 * only) and applies it: custom properties on :root, the logo class and
 * text, the back link, the language switcher and the custom CSS.
 */
( function () {
	'use strict';

	var root = document.documentElement;
	var customCss = document.getElementById( 'wpclp-preview-custom-css' );

	function apply( state ) {
		var vars = state.vars || {};
		Object.keys( vars ).forEach( function ( name ) {
			if ( 0 !== name.indexOf( '--wpclp-' ) ) {
				return;
			}
			// "initial" makes var() fall back to the WordPress default.
			root.style.setProperty( name, vars[ name ] ? String( vars[ name ] ) : 'initial' );
		} );

		document.body.classList.toggle( 'wpclp-has-logo', !! state.hasLogo );

		var logoLink = document.querySelector( '#login h1 a' );
		if ( logoLink && 'string' === typeof state.logoText ) {
			logoLink.textContent = state.logoText;
		}

		var back = document.getElementById( 'backtoblog' );
		if ( back ) {
			back.hidden = !! state.hideBackLink;
		}

		var language = document.querySelector( '.language-switcher' );
		if ( language ) {
			language.hidden = !! state.hideLanguageSwitcher;
		}

		if ( customCss && 'string' === typeof state.css ) {
			customCss.textContent = state.css.replace( /</g, '' );
		}
	}

	window.addEventListener( 'message', function ( event ) {
		if ( event.origin !== window.location.origin || ! event.data || 'wpclp-preview' !== event.data.type ) {
			return;
		}
		apply( event.data.state || {} );
	} );

	// Nothing in the preview should navigate or submit.
	document.addEventListener( 'click', function ( event ) {
		if ( event.target.closest( 'a, input[type="submit"], button' ) ) {
			event.preventDefault();
		}
	} );
	document.addEventListener( 'submit', function ( event ) {
		event.preventDefault();
	} );

	if ( window.parent && window.parent !== window ) {
		window.parent.postMessage( { type: 'wpclp-preview-ready' }, window.location.origin );
	}
} )();

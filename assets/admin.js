/**
 * WP Custom Login Page: settings screen.
 *
 * Colour pickers, media pickers, preview size buttons, and the live
 * preview: every change is sent to the preview iframe with postMessage.
 */
( function ( $ ) {
	'use strict';

	var config = window.wpclpAdmin || {};
	var i18n = config.i18n || {};
	var $form = $( '#wpclp-form' );
	var frame = document.getElementById( 'wpclp-preview' );
	var images = {
		logo: config.logoUrl || '',
		background: config.backgroundUrl || ''
	};
	var pending = null;

	function field( key ) {
		return $form.find( '[name="wpclp_settings[' + key + ']"]' );
	}

	function value( key ) {
		var $input = field( key );
		if ( $input.is( ':checkbox' ) ) {
			return $input.is( ':checked' );
		}
		return String( $input.val() || '' ).trim();
	}

	function color( raw ) {
		var match = /^#([0-9a-f])([0-9a-f])([0-9a-f])$/i.exec( raw );
		if ( match ) {
			return ( '#' + match[ 1 ] + match[ 1 ] + match[ 2 ] + match[ 2 ] + match[ 3 ] + match[ 3 ] ).toLowerCase();
		}
		return /^#[0-9a-f]{6}$/i.test( raw ) ? raw.toLowerCase() : '';
	}

	function cssUrl( url ) {
		return url ? 'url("' + String( url ).replace( /[\\"]/g, '\\$&' ).replace( /[\u0000-\u001f<>]/g, '' ) + '")' : '';
	}

	function clamp( raw, min, max, fallback ) {
		var number = parseInt( raw, 10 );
		if ( isNaN( number ) ) {
			return fallback;
		}
		return Math.min( max, Math.max( min, number ) );
	}

	// Mirrors Css::variables() in PHP; the property names come from PHP.
	function state() {
		var vars = {};
		var colorVariables = config.colorVariables || {};

		Object.keys( colorVariables ).forEach( function ( key ) {
			vars[ colorVariables[ key ] ] = color( value( key ) );
		} );
		vars[ '--wpclp-button-hover' ] = vars[ '--wpclp-button' ] ? 'color-mix(in srgb, ' + vars[ '--wpclp-button' ] + ' 85%, #000)' : '';

		var radius = clamp( value( 'form_radius' ), 0, 32, 0 );
		vars[ '--wpclp-radius' ] = radius ? radius + 'px' : '';

		vars[ '--wpclp-logo' ] = cssUrl( images.logo );
		vars[ '--wpclp-logo-w' ] = images.logo ? clamp( value( 'logo_width' ), 16, 400, 84 ) + 'px' : '';
		vars[ '--wpclp-logo-h' ] = images.logo ? clamp( value( 'logo_height' ), 16, 400, 84 ) + 'px' : '';

		var modes = config.backgroundModes || {};
		var mode = modes[ value( 'background_size' ) ] || modes.cover || [ 'cover', 'no-repeat' ];
		vars[ '--wpclp-bg-image' ] = cssUrl( images.background );
		vars[ '--wpclp-bg-size' ] = images.background ? mode[ 0 ] : '';
		vars[ '--wpclp-bg-repeat' ] = images.background ? mode[ 1 ] : '';

		return {
			vars: vars,
			hasLogo: !! images.logo,
			logoText: value( 'logo_title' ) || config.siteName || '',
			hideBackLink: value( 'hide_back_link' ),
			hideLanguageSwitcher: value( 'hide_language_switcher' ),
			css: value( 'custom_css' )
		};
	}

	function send() {
		pending = null;
		if ( frame && frame.contentWindow ) {
			frame.contentWindow.postMessage( { type: 'wpclp-preview', state: state() }, window.location.origin );
		}
	}

	function schedule() {
		if ( pending ) {
			window.clearTimeout( pending );
		}
		pending = window.setTimeout( send, 60 );
	}

	// The preview announces itself once loaded; answer with the current state.
	window.addEventListener( 'message', function ( event ) {
		if ( event.origin === window.location.origin && event.data && 'wpclp-preview-ready' === event.data.type ) {
			send();
		}
	} );

	$form.on( 'input change', '[data-preview]', schedule );

	$form.find( '.wpclp-color-input' ).wpColorPicker( {
		change: schedule,
		clear: schedule
	} );

	// Media library pickers.
	$form.on( 'click', '.wpclp-image-choose', function ( event ) {
		event.preventDefault();
		var $box = $( this ).closest( '.wpclp-image' );
		var kind = $box.data( 'kind' );
		var picker = wp.media( {
			title: 'logo' === kind ? i18n.chooseLogo : i18n.chooseBackground,
			button: { text: i18n.useImage },
			library: { type: 'image' },
			multiple: false
		} );
		picker.on( 'select', function () {
			var attachment = picker.state().get( 'selection' ).first().toJSON();
			$box.find( '.wpclp-image-id' ).val( attachment.id );
			$box.find( '.wpclp-image-thumb' ).attr( 'src', attachment.url ).prop( 'hidden', false );
			$box.find( '.wpclp-image-remove' ).prop( 'hidden', false );
			images[ kind ] = attachment.url;
			schedule();
		} );
		picker.open();
	} );

	$form.on( 'click', '.wpclp-image-remove', function ( event ) {
		event.preventDefault();
		var $box = $( this ).closest( '.wpclp-image' );
		$box.find( '.wpclp-image-id' ).val( '0' );
		$box.find( '.wpclp-image-thumb' ).attr( 'src', '' ).prop( 'hidden', true );
		$( this ).prop( 'hidden', true );
		images[ $box.data( 'kind' ) ] = '';
		schedule();
	} );

	// Preview size.
	$( '.wpclp-device' ).on( 'click', function () {
		var device = $( this ).data( 'device' );
		$( '.wpclp-preview-frame' ).attr( 'data-device', device );
		$( '.wpclp-device' ).attr( 'aria-pressed', 'false' );
		$( this ).attr( 'aria-pressed', 'true' );
	} );

	if ( frame ) {
		frame.addEventListener( 'load', send );
	}
}( jQuery ) );

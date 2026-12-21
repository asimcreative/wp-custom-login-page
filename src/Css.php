<?php
/**
 * CSS for the login page: custom properties from settings, plus custom CSS.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage;

defined( 'ABSPATH' ) || exit;

/**
 * Plain PHP. The static stylesheet (assets/login.css) reads CSS custom
 * properties with the WordPress defaults as fallbacks, so only the values a
 * site owner actually changed are printed. The live preview sets the same
 * properties from JavaScript, so both stay in step.
 */
final class Css {

	/**
	 * Colour setting => custom property.
	 */
	const COLOR_VARIABLES = array(
		'background_color'  => '--wpclp-bg',
		'form_background'   => '--wpclp-form-bg',
		'form_text_color'   => '--wpclp-form-text',
		'link_color'        => '--wpclp-link',
		'button_color'      => '--wpclp-button',
		'button_text_color' => '--wpclp-button-text',
	);

	/**
	 * Background size setting => background-size / background-repeat.
	 */
	const BACKGROUND_MODES = array(
		'cover'   => array( 'cover', 'no-repeat' ),
		'contain' => array( 'contain', 'no-repeat' ),
		'repeat'  => array( 'auto', 'repeat' ),
	);

	/**
	 * Custom properties for the given settings.
	 *
	 * @param array<string, mixed> $settings       Sanitized settings.
	 * @param string               $logo_url       Logo image URL, "" for none.
	 * @param string               $background_url Background image URL, "" for none.
	 * @return array<string, string> Property name => value.
	 */
	public static function variables( array $settings, $logo_url = '', $background_url = '' ) {
		$vars = array();

		foreach ( self::COLOR_VARIABLES as $key => $property ) {
			$color = isset( $settings[ $key ] ) ? Settings::color( $settings[ $key ] ) : '';
			if ( '' !== $color ) {
				$vars[ $property ] = $color;
			}
		}
		if ( isset( $vars['--wpclp-button'] ) ) {
			$vars['--wpclp-button-hover'] = self::hover_color( $vars['--wpclp-button'] );
		}

		if ( ! empty( $settings['form_radius'] ) ) {
			$vars['--wpclp-radius'] = (int) $settings['form_radius'] . 'px';
		}

		$logo = self::css_url( $logo_url );
		if ( '' !== $logo ) {
			$vars['--wpclp-logo']   = $logo;
			$vars['--wpclp-logo-w'] = (int) $settings['logo_width'] . 'px';
			$vars['--wpclp-logo-h'] = (int) $settings['logo_height'] . 'px';
		}

		$background = self::css_url( $background_url );
		if ( '' !== $background ) {
			$mode = isset( $settings['background_size'], self::BACKGROUND_MODES[ $settings['background_size'] ] )
				? self::BACKGROUND_MODES[ $settings['background_size'] ]
				: self::BACKGROUND_MODES['cover'];

			$vars['--wpclp-bg-image']  = $background;
			$vars['--wpclp-bg-size']   = $mode[0];
			$vars['--wpclp-bg-repeat'] = $mode[1];
		}

		return $vars;
	}

	/**
	 * Hover/focus shade for the button: the colour mixed with 15% black.
	 *
	 * @param string $color "#rrggbb".
	 * @return string
	 */
	public static function hover_color( $color ) {
		return 'color-mix(in srgb, ' . $color . ' 85%, #000)';
	}

	/**
	 * A ":root{...}" rule for the given properties, or "" for none.
	 *
	 * @param array<string, string> $vars Property name => value.
	 * @return string
	 */
	public static function root_rule( array $vars ) {
		if ( ! $vars ) {
			return '';
		}
		$lines = array();
		foreach ( $vars as $property => $value ) {
			$lines[] = "\t" . $property . ': ' . $value . ';';
		}
		return ":root {\n" . implode( "\n", $lines ) . "\n}";
	}

	/**
	 * Everything printed inline on the login page: custom properties,
	 * on/off rules and the site owner's own CSS (last, so it wins).
	 *
	 * @param array<string, mixed> $settings       Sanitized settings.
	 * @param string               $logo_url       Logo image URL.
	 * @param string               $background_url Background image URL.
	 * @return string
	 */
	public static function inline( array $settings, $logo_url = '', $background_url = '' ) {
		$parts = array( self::root_rule( self::variables( $settings, $logo_url, $background_url ) ) );

		if ( ! empty( $settings['hide_back_link'] ) ) {
			$parts[] = '.login #backtoblog { display: none; }';
		}

		$custom = isset( $settings['custom_css'] ) ? self::sanitize_custom_css( $settings['custom_css'] ) : '';
		if ( '' !== $custom ) {
			$parts[] = "/* Custom CSS */\n" . $custom;
		}

		return implode( "\n", array_filter( $parts, 'strlen' ) );
	}

	/**
	 * Quote a URL for use in CSS: url("...").
	 *
	 * Only http(s) URLs and root-relative paths are accepted; quotes,
	 * backslashes and control characters are escaped so the value cannot
	 * end the string or the rule.
	 *
	 * @param mixed $url URL.
	 * @return string url("...") or "".
	 */
	public static function css_url( $url ) {
		if ( ! is_string( $url ) ) {
			return '';
		}
		$url = trim( $url );
		if ( ! preg_match( '#^(https?://|/(?!/))#i', $url ) ) {
			return '';
		}
		$url = preg_replace( '/[\x00-\x1f\x7f<>]/', '', $url );
		$url = str_replace( array( '\\', '"' ), array( '\\\\', '\\"' ), $url );
		return 'url("' . $url . '")';
	}

	/**
	 * Clean custom CSS written by an administrator.
	 *
	 * The CSS is printed inside a <style> element, so every "<" that could
	 * start a tag is removed to make "</style>" impossible; range media
	 * queries such as "(width < 600px)" keep theirs. Legacy script vectors
	 * (expression(), javascript: URLs, the "behavior" property and
	 * -moz-binding) are removed as well, but not scroll-behavior or
	 * overscroll-behavior. This repeats until nothing changes, because
	 * removing one piece can join the text around it into another. The
	 * result is capped at Settings::CSS_MAX_LENGTH bytes.
	 *
	 * @param mixed $css Raw CSS.
	 * @return string
	 */
	public static function sanitize_custom_css( $css ) {
		if ( ! is_string( $css ) ) {
			return '';
		}
		$css = str_replace( array( "\r\n", "\r", "\0" ), array( "\n", "\n", '' ), $css );
		do {
			$before = $css;
			$css    = preg_replace( '/<(?=[a-z\/!?])|expression\s*\(|javascript\s*:|vbscript\s*:|(?<![\w-])behavior\s*:|-moz-binding\s*:/i', '', $css );
		} while ( $css !== $before );
		$css = trim( $css );
		if ( strlen( $css ) > Settings::CSS_MAX_LENGTH ) {
			// mb_strcut() never splits a multi-byte character.
			$css = function_exists( 'mb_strcut' )
				? mb_strcut( $css, 0, Settings::CSS_MAX_LENGTH, 'UTF-8' )
				: substr( $css, 0, Settings::CSS_MAX_LENGTH );
		}
		return $css;
	}
}

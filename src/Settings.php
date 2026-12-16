<?php
/**
 * Settings schema, defaults and sanitizer.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage;

defined( 'ABSPATH' ) || exit;

/**
 * Plain PHP: no WordPress calls, so it can be unit tested directly.
 */
final class Settings {

	const OPTION = 'wpclp_settings';

	const LOGO_MIN          = 16;
	const LOGO_MAX          = 400;
	const RADIUS_MAX        = 32;
	const CSS_MAX_LENGTH    = 20000;
	const ATTEMPTS_MAX      = 50;
	const WINDOW_MAX        = 1440;
	const LOCKOUT_MAX       = 10080;
	const ALLOWLIST_MAX     = 100;
	const TEXT_MAX_LENGTH   = 200;
	const BACKGROUND_SIZES  = array( 'cover', 'contain', 'repeat' );
	const IP_SOURCES        = array( 'REMOTE_ADDR', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' );
	const COLOR_KEYS        = array( 'background_color', 'form_background', 'form_text_color', 'link_color', 'button_color', 'button_text_color' );
	const BOOLEAN_KEYS      = array( 'hide_language_switcher', 'hide_back_link', 'generic_errors', 'hide_wp_admin', 'limit_enabled' );
	const ATTACHMENT_KEYS   = array( 'logo_id', 'background_image_id' );
	const DEFAULT_LOGO_SIZE = 84;

	/**
	 * Default settings. Empty colours mean "keep the WordPress default".
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			// Branding.
			'logo_id'                => 0,
			'logo_width'             => self::DEFAULT_LOGO_SIZE,
			'logo_height'            => self::DEFAULT_LOGO_SIZE,
			'logo_url'               => '',
			'logo_title'             => '',
			'background_color'       => '',
			'background_image_id'    => 0,
			'background_size'        => 'cover',
			'form_background'        => '',
			'form_text_color'        => '',
			'link_color'             => '',
			'button_color'           => '',
			'button_text_color'      => '',
			'form_radius'            => 0,
			'custom_css'             => '',
			'hide_language_switcher' => false,
			'hide_back_link'         => false,
			// Security.
			'generic_errors'         => true,
			'login_slug'             => '',
			'hide_wp_admin'          => true,
			'limit_enabled'          => true,
			'max_attempts'           => 5,
			'window_minutes'         => 15,
			'lockout_minutes'        => 20,
			'ip_source'              => 'REMOTE_ADDR',
			'allowlist'              => array(),
			'trusted_proxies'        => array(),
		);
	}

	/**
	 * Merge stored values over defaults and sanitize again, so code never
	 * sees a missing key or an out-of-range value.
	 *
	 * @param mixed $stored Value from get_option().
	 * @return array<string, mixed>
	 */
	public static function from_storage( $stored ) {
		if ( ! is_array( $stored ) ) {
			return self::defaults();
		}
		// Keys missing from storage (added in a later version) keep their default.
		return self::sanitize( array_merge( self::defaults(), $stored ) );
	}

	/**
	 * Sanitize raw input (a submitted form or a stored array).
	 *
	 * Unchecked checkboxes are missing from form input, so missing booleans
	 * are false.
	 *
	 * @param mixed $input Raw input.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $input ) {
		$defaults = self::defaults();
		if ( ! is_array( $input ) ) {
			return $defaults;
		}

		$clean = $defaults;

		foreach ( self::ATTACHMENT_KEYS as $key ) {
			$clean[ $key ] = isset( $input[ $key ] ) ? max( 0, (int) $input[ $key ] ) : 0;
		}

		$clean['logo_width']  = self::int_between( $input, 'logo_width', self::LOGO_MIN, self::LOGO_MAX, $defaults['logo_width'] );
		$clean['logo_height'] = self::int_between( $input, 'logo_height', self::LOGO_MIN, self::LOGO_MAX, $defaults['logo_height'] );
		$clean['logo_url']    = isset( $input['logo_url'] ) ? self::url( $input['logo_url'] ) : '';
		$clean['logo_title']  = isset( $input['logo_title'] ) ? self::text( $input['logo_title'] ) : '';

		foreach ( self::COLOR_KEYS as $key ) {
			$clean[ $key ] = isset( $input[ $key ] ) ? self::color( $input[ $key ] ) : '';
		}

		$clean['background_size'] = self::choice( $input, 'background_size', self::BACKGROUND_SIZES, $defaults['background_size'] );
		$clean['form_radius']     = self::int_between( $input, 'form_radius', 0, self::RADIUS_MAX, $defaults['form_radius'] );
		$clean['custom_css']      = isset( $input['custom_css'] ) ? Css::sanitize_custom_css( $input['custom_css'] ) : '';

		foreach ( self::BOOLEAN_KEYS as $key ) {
			$clean[ $key ] = ! empty( $input[ $key ] );
		}

		$clean['login_slug']      = isset( $input['login_slug'] ) ? LoginUrl::sanitize_slug( $input['login_slug'] ) : '';
		$clean['max_attempts']    = self::int_between( $input, 'max_attempts', 1, self::ATTEMPTS_MAX, $defaults['max_attempts'] );
		$clean['window_minutes']  = self::int_between( $input, 'window_minutes', 1, self::WINDOW_MAX, $defaults['window_minutes'] );
		$clean['lockout_minutes'] = self::int_between( $input, 'lockout_minutes', 1, self::LOCKOUT_MAX, $defaults['lockout_minutes'] );
		$clean['ip_source']       = self::choice( $input, 'ip_source', self::IP_SOURCES, $defaults['ip_source'] );
		$clean['allowlist']       = isset( $input['allowlist'] ) ? self::allowlist( $input['allowlist'] ) : array();
		$clean['trusted_proxies'] = isset( $input['trusted_proxies'] ) ? self::allowlist( $input['trusted_proxies'] ) : array();

		return $clean;
	}

	/**
	 * A colour as "#rrggbb" (lowercase), or "" when empty or invalid.
	 *
	 * Three-digit colours are expanded so the value works in an
	 * <input type="color"> as well.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function color( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = strtolower( trim( $value ) );
		if ( preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $value, $m ) ) {
			return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
		}
		return preg_match( '/^#[0-9a-f]{6}$/', $value ) ? $value : '';
	}

	/**
	 * An http(s) URL or a site-relative path starting with "/", else "".
	 *
	 * The WordPress layer runs esc_url_raw() on top of this.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function url( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( $value );
		if ( '' === $value || preg_match( '/[\s<>"]/', $value ) ) {
			return '';
		}
		if ( '/' === $value[0] && ( ! isset( $value[1] ) || '/' !== $value[1] ) ) {
			return $value;
		}
		if ( preg_match( '#^https?://[^/\s]+#i', $value ) ) {
			return $value;
		}
		return '';
	}

	/**
	 * Single-line text without tags, trimmed to TEXT_MAX_LENGTH characters.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function text( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = preg_replace( '/<[^>]*>/', '', (string) $value );
		$value = trim( preg_replace( '/\s+/u', ' ', $value ) );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, self::TEXT_MAX_LENGTH );
		}
		return substr( $value, 0, self::TEXT_MAX_LENGTH );
	}

	/**
	 * List of IPs and CIDR ranges (the allowlist and the trusted proxies):
	 * one per line (or an array), invalid entries dropped, duplicates removed.
	 *
	 * @param mixed $value Raw value.
	 * @return string[]
	 */
	public static function allowlist( $value ) {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\s,]+/', $value );
		}
		if ( ! is_array( $value ) ) {
			return array();
		}
		$list = array();
		foreach ( $value as $entry ) {
			if ( ! is_string( $entry ) ) {
				continue;
			}
			$entry = strtolower( trim( $entry ) );
			if ( '' !== $entry && Ip::is_valid_range( $entry ) && ! in_array( $entry, $list, true ) ) {
				$list[] = $entry;
			}
			if ( count( $list ) >= self::ALLOWLIST_MAX ) {
				break;
			}
		}
		return $list;
	}

	/**
	 * Whether the "custom login URL" feature is switched on.
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 * @return bool
	 */
	public static function has_custom_login_url( array $settings ) {
		return '' !== $settings['login_slug'];
	}

	/**
	 * Integer clamped to a range; non-numeric input gives the default.
	 *
	 * @param array  $input    Raw input.
	 * @param string $key      Key.
	 * @param int    $min      Minimum.
	 * @param int    $max      Maximum.
	 * @param int    $fallback Default.
	 * @return int
	 */
	private static function int_between( array $input, $key, $min, $max, $fallback ) {
		if ( ! isset( $input[ $key ] ) || ! is_numeric( $input[ $key ] ) ) {
			return $fallback;
		}
		return max( $min, min( $max, (int) $input[ $key ] ) );
	}

	/**
	 * One of a fixed set of strings, else the default.
	 *
	 * @param array    $input    Raw input.
	 * @param string   $key      Key.
	 * @param string[] $choices  Allowed values.
	 * @param string   $fallback Default.
	 * @return string
	 */
	private static function choice( array $input, $key, array $choices, $fallback ) {
		if ( isset( $input[ $key ] ) && is_string( $input[ $key ] ) && in_array( $input[ $key ], $choices, true ) ) {
			return $input[ $key ];
		}
		return $fallback;
	}
}

<?php
/**
 * Rules for the optional custom login URL.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage;

defined( 'ABSPATH' ) || exit;

/**
 * Plain PHP: slug validation, request matching and URL rewriting. The
 * WordPress side (CustomLoginUrl) feeds it request data and URLs.
 */
final class LoginUrl {

	const SLUG_MIN = 3;
	const SLUG_MAX = 50;

	/**
	 * Slugs that would clash with WordPress itself, or that bots try first.
	 */
	const RESERVED = array(
		'admin',
		'author',
		'category',
		'comments',
		'dashboard',
		'embed',
		'favicon-ico',
		'feed',
		'index-php',
		'login',
		'page',
		'register',
		'robots-txt',
		'search',
		'sitemap',
		'tag',
		'trackback',
		'type',
		'wp',
		'wp-activate',
		'wp-admin',
		'wp-content',
		'wp-cron',
		'wp-includes',
		'wp-json',
		'wp-login',
		'wp-login-php',
		'wp-register',
		'wp-signup',
		'wp-sitemap',
		'xmlrpc',
		'xmlrpc-php',
	);

	/**
	 * Entry files that only redirect to wp-login.php. Left open, they would
	 * reveal the custom URL through that redirect.
	 */
	const LOGIN_ALIASES = array( 'wp-login.php', 'wp-register.php' );

	/**
	 * Multisite sign-up files; they only matter on a network.
	 */
	const SIGNUP_FILES = array( 'wp-signup.php', 'wp-activate.php' );

	/**
	 * Normalise a slug: lowercase letters, digits, "-" and "_"; spaces and
	 * dots become "-". Returns "" for slugs that are too short, too long or
	 * reserved, which switches the custom URL off (the safe fallback).
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_slug( $value ) {
		return '' === self::slug_problem( $value ) ? self::normalize( $value ) : '';
	}

	/**
	 * Whether a (normalised) slug is reserved.
	 *
	 * @param string $slug Slug.
	 * @return bool
	 */
	public static function is_reserved( $slug ) {
		return in_array( $slug, self::RESERVED, true );
	}

	/**
	 * Why a raw slug was rejected, as a machine-readable code, or "" when it
	 * is fine (or empty, which simply means "feature off").
	 *
	 * @param mixed $value Raw value.
	 * @return string "too_short", "too_long", "reserved" or "".
	 */
	public static function slug_problem( $value ) {
		$slug = self::normalize( $value );
		if ( '' === $slug ) {
			return '';
		}
		if ( strlen( $slug ) < self::SLUG_MIN ) {
			return 'too_short';
		}
		if ( strlen( $slug ) > self::SLUG_MAX ) {
			return 'too_long';
		}
		return self::is_reserved( $slug ) ? 'reserved' : '';
	}

	/**
	 * Lowercase, "-" for spaces and dots, only [a-z0-9_-], no doubled or
	 * edge dashes. Length and reserved words are not checked here.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function normalize( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$slug = trim( strtolower( trim( $value ) ), '/' );
		$slug = preg_replace( '/[\s.]+/', '-', $slug );
		$slug = preg_replace( '/[^a-z0-9_-]/', '', $slug );
		$slug = preg_replace( '/-{2,}/', '-', $slug );
		return trim( $slug, '-_' );
	}

	/**
	 * Decoded, lowercased path of a request URI without the trailing slash.
	 *
	 * @param string $request_uri $_SERVER['REQUEST_URI'].
	 * @return string
	 */
	public static function request_path( $request_uri ) {
		$path = self::path_of( (string) $request_uri );
		$path = strtolower( rawurldecode( $path ) );
		$path = preg_replace( '#/{2,}#', '/', $path );
		return '/' === $path ? '/' : rtrim( $path, '/' );
	}

	/**
	 * Whether the request is for the custom login URL.
	 *
	 * Matches "/<home path>/<slug>" (with or without trailing slash) and,
	 * for sites without pretty permalinks, "/<home path>/?<slug>".
	 *
	 * @param string $request_uri $_SERVER['REQUEST_URI'].
	 * @param string $home_path   Path of home_url(), e.g. "" or "/blog".
	 * @param string $slug        Sanitized slug.
	 * @param array  $query       $_GET.
	 * @return bool
	 */
	public static function is_custom_login_request( $request_uri, $home_path, $slug, array $query = array() ) {
		if ( '' === $slug ) {
			return false;
		}
		$home = rtrim( strtolower( (string) $home_path ), '/' );
		$path = self::request_path( $request_uri );

		if ( $path === $home . '/' . $slug ) {
			return true;
		}

		$at_home = ( '' === $home ? '/' : $home ) === $path || $home . '/index.php' === $path;
		return $at_home && isset( $query[ $slug ] ) && '' === $query[ $slug ];
	}

	/**
	 * Name of the login-related core file the request points at, or "".
	 *
	 * Every path segment is checked, not only the last one: Apache and many
	 * PHP setups run "/wp-login.php/anything" as wp-login.php with
	 * "/anything" as PATH_INFO, which would otherwise show the login form
	 * (and the custom URL in its form action) at an unblocked address.
	 *
	 * @param string $request_uri  $_SERVER['REQUEST_URI'].
	 * @param bool   $is_multisite Whether this is a network (sign-up files are real pages there).
	 * @return string e.g. "wp-login.php".
	 */
	public static function blocked_file( $request_uri, $is_multisite = false ) {
		$files = $is_multisite ? self::LOGIN_ALIASES : array_merge( self::LOGIN_ALIASES, self::SIGNUP_FILES );
		foreach ( explode( '/', self::request_path( $request_uri ) ) as $segment ) {
			if ( in_array( $segment, $files, true ) ) {
				return $segment;
			}
		}
		return '';
	}

	/**
	 * Requests to wp-login.php that keep working even with a custom URL:
	 * the password form of protected posts posts straight to it.
	 *
	 * The action in the query string is not always the one that runs: a
	 * posted "action" wins over it, and "key" and "checkemail" switch to
	 * another screen. Those requests would show the login form, or redirect to
	 * the custom URL, so they are not allowed.
	 *
	 * @param array $query $_GET.
	 * @param array $post  $_POST.
	 * @return bool
	 */
	public static function direct_access_allowed( array $query, array $post = array() ) {
		return isset( $query['action'] ) && 'postpass' === $query['action']
			&& ( ! isset( $post['action'] ) || 'postpass' === $post['action'] )
			&& ! isset( $query['key'] )
			&& ! isset( $query['checkemail'] );
	}

	/**
	 * The public login URL for a slug.
	 *
	 * @param string $home_url        home_url( '/' ).
	 * @param string $slug            Sanitized slug.
	 * @param bool   $pretty          Whether pretty permalinks are on.
	 * @param bool   $trailing_slash  Whether the permalink structure ends in "/".
	 * @return string
	 */
	public static function build( $home_url, $slug, $pretty = true, $trailing_slash = true ) {
		$base = rtrim( (string) $home_url, '/' );
		if ( ! $pretty ) {
			return $base . '/?' . $slug;
		}
		return $base . '/' . $slug . ( $trailing_slash ? '/' : '' );
	}

	/**
	 * Point a wp-login.php URL at the custom login URL, keeping its query
	 * string and fragment. Other URLs, URLs on other hosts and the
	 * protected-post form action are returned unchanged.
	 *
	 * @param string $url       URL that may point at wp-login.php.
	 * @param string $login_url Result of build().
	 * @return string
	 */
	public static function rewrite( $url, $login_url ) {
		if ( ! is_string( $url ) || false === stripos( $url, 'wp-login.php' ) ) {
			return $url;
		}

		$parts = parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Plain PHP class, no WordPress loaded in tests.
		if ( false === $parts || ! isset( $parts['path'] ) || 'wp-login.php' !== strtolower( basename( $parts['path'] ) ) ) {
			return $url;
		}

		$target_host = parse_url( $login_url, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- See above.
		if ( isset( $parts['host'] ) && $target_host && strtolower( $parts['host'] ) !== strtolower( $target_host ) ) {
			return $url;
		}

		$query = isset( $parts['query'] ) ? $parts['query'] : '';
		parse_str( $query, $args );
		if ( self::direct_access_allowed( $args ) ) {
			return $url;
		}

		$result = $login_url;
		if ( '' !== $query ) {
			$result .= ( false === strpos( $login_url, '?' ) ? '?' : '&' ) . $query;
		}
		if ( isset( $parts['fragment'] ) ) {
			$result .= '#' . $parts['fragment'];
		}
		return $result;
	}

	/**
	 * Path part of a URL or request URI, without query string or fragment.
	 *
	 * @param string $uri URI.
	 * @return string
	 */
	private static function path_of( $uri ) {
		$uri = substr( $uri, 0, strcspn( $uri, '?#' ) );
		// A full URL (some proxies send one): drop scheme and host.
		if ( preg_match( '#^[a-z][a-z0-9+.-]*://[^/]*(.*)$#i', $uri, $m ) ) {
			$uri = $m[1];
		}
		return '' === $uri ? '/' : $uri;
	}
}

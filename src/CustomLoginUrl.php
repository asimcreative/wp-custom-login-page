<?php
/**
 * Optional custom login URL.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage;

defined( 'ABSPATH' ) || exit;

/**
 * Serves wp-login.php at /<slug>/ and answers direct requests for
 * wp-login.php (and, optionally, logged-out requests for wp-admin) with the
 * theme's 404 page. Links WordPress prints to wp-login.php are rewritten.
 *
 * Safe fallbacks:
 * - The feature is off until a slug is saved; reserved slugs and slugs used
 *   by existing content are refused.
 * - define( 'WPCLP_DISABLE_LOGIN_URL', true ) in wp-config.php switches it
 *   off without touching the database, if the URL is ever forgotten.
 * - Deactivating the plugin (or renaming its folder) restores wp-login.php,
 *   because nothing is written to .htaccess or the rewrite rules.
 * - Not offered on multisite networks in this version.
 */
final class CustomLoginUrl {

	/**
	 * Sanitized settings.
	 *
	 * @var array<string, mixed>
	 */
	private $settings;

	/**
	 * Whether this request is for the custom login URL.
	 *
	 * @var bool
	 */
	private $serve_login = false;

	/**
	 * Whether this request must get a 404.
	 *
	 * @var bool
	 */
	private $not_found = false;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 */
	public function __construct( array $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Whether the feature can run on this install at all.
	 *
	 * @return bool
	 */
	public static function supported() {
		return ! is_multisite();
	}

	/**
	 * Whether the wp-config.php kill switch is set.
	 *
	 * @return bool
	 */
	public static function disabled_by_constant() {
		return defined( 'WPCLP_DISABLE_LOGIN_URL' ) && WPCLP_DISABLE_LOGIN_URL;
	}

	/**
	 * Whether a custom login URL is active for these settings.
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 * @return bool
	 */
	public static function active( array $settings ) {
		return Settings::has_custom_login_url( $settings ) && self::supported() && ! self::disabled_by_constant();
	}

	/**
	 * Register hooks. Called on plugins_loaded, early enough to change
	 * $pagenow before WordPress acts on it.
	 *
	 * @return void
	 */
	public function register() {
		if ( ! self::active( $this->settings ) ) {
			return;
		}

		add_filter( 'site_url', array( $this, 'filter_url' ), 10, 1 );
		add_filter( 'network_site_url', array( $this, 'filter_url' ), 10, 1 );
		add_filter( 'wp_redirect', array( $this, 'filter_url' ), 10, 1 );
		add_filter( 'register_url', array( $this, 'filter_url' ), 10, 1 );

		// "/login", "/admin" and "/dashboard" would otherwise redirect to the new URL and reveal it.
		remove_action( 'template_redirect', 'wp_redirect_admin_locations', 1000 );

		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() ) {
			return;
		}

		$this->inspect_request();
		add_action( 'wp_loaded', array( $this, 'handle_request' ), 1 );
	}

	/**
	 * The custom login URL.
	 *
	 * @param string|null $scheme URL scheme, passed to home_url().
	 * @return string
	 */
	public function login_url( $scheme = null ) {
		$structure      = (string) get_option( 'permalink_structure' );
		$trailing_slash = '/' === substr( $structure, -1 );

		return LoginUrl::build( home_url( '/', $scheme ), $this->settings['login_slug'], '' !== $structure, $trailing_slash );
	}

	/**
	 * Rewrite wp-login.php URLs (site_url, network_site_url, wp_redirect and
	 * register_url filters).
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public function filter_url( $url ) {
		if ( ! is_string( $url ) || false === stripos( $url, 'wp-login.php' ) ) {
			return $url;
		}
		$scheme = 0 === stripos( $url, 'https://' ) ? 'https' : null;
		return LoginUrl::rewrite( $url, $this->login_url( $scheme ) );
	}

	/**
	 * Decide early what this request is.
	 *
	 * @return void
	 */
	private function inspect_request() {
		global $pagenow;

		$uri   = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$query = wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Routing only; nothing is changed.
		$query = is_array( $query ) ? $query : array();
		$post  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Routing only; nothing is changed.
		$post  = is_array( $post ) ? $post : array();
		$home  = (string) wp_parse_url( home_url(), PHP_URL_PATH );

		if ( LoginUrl::is_custom_login_request( $uri, $home, $this->settings['login_slug'], $query ) ) {
			$this->serve_login = true;
			$pagenow           = 'wp-login.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WordPress must treat this request as the login screen.
			return;
		}

		if ( '' !== LoginUrl::blocked_file( $uri, is_multisite() ) && ! LoginUrl::direct_access_allowed( $query, $post ) ) {
			$this->not_found = true;
			$pagenow         = 'index.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Hand the request to the theme.
		}
	}

	/**
	 * Serve the login screen or a 404, once WordPress is fully loaded.
	 *
	 * @return void
	 */
	public function handle_request() {
		global $pagenow;

		if ( $this->serve_login ) {
			$this->serve_login();
			return;
		}

		if ( $this->not_found ) {
			$this->render_not_found();
			return;
		}

		if ( $this->settings['hide_wp_admin'] && is_admin() && ! is_user_logged_in() && ! wp_doing_ajax()
			&& ! in_array( $pagenow, array( 'admin-post.php', 'admin-ajax.php' ), true ) ) {
			$this->redirect_from_admin();
		}
	}

	/**
	 * Run wp-login.php for the custom URL.
	 *
	 * @return void
	 */
	private function serve_login() {
		/*
		 * wp-login.php expects these in the global scope; it is included from
		 * inside a method here.
		 */
		global $error, $interim_login, $action, $user_login;

		require_once ABSPATH . 'wp-login.php';
		exit;
	}

	/**
	 * Logged-out request for wp-admin: WordPress would redirect to the login
	 * URL and so reveal it. Send the visitor to the site's 404 address
	 * instead. wp-admin cannot render the theme itself, so this is a
	 * redirect rather than an in-place 404.
	 *
	 * @return void
	 */
	private function redirect_from_admin() {
		/**
		 * Filter where logged-out wp-admin requests are sent.
		 *
		 * @param string $url Default: home_url( '/404/' ).
		 */
		$target = apply_filters( 'wpclp_blocked_admin_redirect', home_url( '/404/' ) );

		nocache_headers();
		wp_safe_redirect( $target, 302 );
		exit;
	}

	/**
	 * Show the theme's 404 page and stop.
	 *
	 * @return void
	 */
	private function render_not_found() {
		global $pagenow;

		$pagenow = 'index.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Hand the request to the theme.

		// A path made only of "-" segments matches no post, page or rewrite rule.
		$_SERVER['REQUEST_URI'] = trailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) ) . str_repeat( '-/', 10 );

		/**
		 * Fires before a direct request for wp-login.php gets the 404 page.
		 */
		do_action( 'wpclp_blocked_request' );

		nocache_headers();
		if ( ! defined( 'WP_USE_THEMES' ) ) {
			define( 'WP_USE_THEMES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Core constant.
		}
		wp();
		status_header( 404 );
		require_once ABSPATH . WPINC . '/template-loader.php';
		exit;
	}
}

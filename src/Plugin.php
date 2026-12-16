<?php
/**
 * Plugin bootstrap.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage;

defined( 'ABSPATH' ) || exit;

/**
 * Wires everything together.
 */
final class Plugin {

	/**
	 * Whether boot() already ran.
	 *
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * Boot on plugins_loaded.
	 *
	 * @return void
	 */
	public static function boot() {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		add_action( 'init', array( __CLASS__, 'load_textdomain' ) );

		$settings = self::settings();

		( new Branding( $settings ) )->register();
		( new LoginGuard( $settings ) )->register();
		( new CustomLoginUrl( $settings ) )->register();
	}

	/**
	 * Effective settings: stored values merged over defaults, then the
	 * "wpclp_settings" filter, then sanitized again.
	 *
	 * @return array<string, mixed>
	 */
	public static function settings() {
		$settings = Settings::from_storage( get_option( Settings::OPTION, array() ) );

		/**
		 * Filter the effective settings, for example to force a brand colour
		 * from code. The result is sanitized again.
		 *
		 * @param array<string, mixed> $settings Settings.
		 */
		$filtered = apply_filters( 'wpclp_settings', $settings );

		return Settings::from_storage( is_array( $filtered ) ? $filtered : $settings );
	}

	/**
	 * Load translations.
	 *
	 * @return void
	 */
	public static function load_textdomain() {
		load_plugin_textdomain( 'wp-custom-login-page', false, dirname( plugin_basename( WPCLP_FILE ) ) . '/languages' );
	}
}

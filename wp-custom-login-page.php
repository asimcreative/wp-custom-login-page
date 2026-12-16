<?php
/**
 * Plugin Name:       WP Custom Login Page
 * Plugin URI:        https://github.com/asimcreative/wp-custom-login-page
 * Description:       Brand the wp-login.php screen with your logo, colours, background and custom CSS, with a live preview. Optional custom login URL and login attempt limits with lockout.
 * Version:           1.0.0
 * Requires at least: 6.6
 * Tested up to:      7.2
 * Requires PHP:      7.4
 * Author:            Muhammad Asim Saleem
 * Author URI:        https://www.asimsaleem.dev
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-custom-login-page
 * Domain Path:       /languages
 *
 * @package AsimSaleem\CustomLoginPage
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'WPCLP_VERSION' ) ) {
	return;
}

define( 'WPCLP_VERSION', '1.0.0' );
define( 'WPCLP_FILE', __FILE__ );
define( 'WPCLP_DIR', __DIR__ . '/' );

/*
 * Small PSR-4 autoloader for the plugin's own classes. Composer is only used
 * for development tooling, so the plugin runs without a vendor directory.
 */
spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'AsimSaleem\\CustomLoginPage\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( $prefix ) );
		$file     = WPCLP_DIR . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

add_action( 'plugins_loaded', array( \AsimSaleem\CustomLoginPage\Plugin::class, 'boot' ), 1 );

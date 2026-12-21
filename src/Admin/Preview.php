<?php
/**
 * The page shown inside the live preview iframe.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage\Admin;

use AsimSaleem\CustomLoginPage\Branding;
use AsimSaleem\CustomLoginPage\Css;
use AsimSaleem\CustomLoginPage\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * A copy of the login screen markup, styled with the same stylesheets as
 * the real wp-login.php.
 *
 * The real wp-login.php cannot be framed for this: it sends a logged-in
 * administrator straight to the dashboard, and "reauth" would log them out.
 * This page is served from admin-post.php to users who can manage options,
 * with a nonce, and its form does nothing.
 */
final class Preview {

	const ACTION = 'wpclp_preview';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'render' ) );
	}

	/**
	 * Print the preview document.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'wp-custom-login-page' ), 403 );
		}
		check_admin_referer( self::ACTION );

		$settings = Plugin::settings();

		// Custom CSS and the back-link toggle are applied by preview.js so they can change live.
		$styles                   = $settings;
		$styles['custom_css']     = '';
		$styles['hide_back_link'] = false;
		Branding::enqueue_styles( $styles );
		wp_enqueue_script( 'wpclp-preview', plugins_url( 'assets/preview.js', WPCLP_FILE ), array(), WPCLP_VERSION, true );

		$classes = array( 'login', 'js', 'login-action-login', 'wp-core-ui', 'wpclp', 'wpclp-preview' );
		if ( '' !== Branding::image_url( $settings['logo_id'] ) ) {
			$classes[] = 'wpclp-has-logo';
		}

		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		header( 'X-Frame-Options: SAMEORIGIN' );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<meta name="robots" content="noindex, nofollow" />
<title><?php esc_html_e( 'Login page preview', 'wp-custom-login-page' ); ?></title>
		<?php wp_print_styles(); ?>
<style id="wpclp-preview-custom-css"><?php echo Css::sanitize_custom_css( $settings['custom_css'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw CSS inside a style element; the sanitizer removes every "<" that could start a tag, so it cannot close the element. ?></style>
</head>
<body class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>">
<div id="login">
	<h1 class="wp-login-logo"><a href="<?php echo esc_url( Branding::logo_link( $settings ) ); ?>"><?php echo esc_html( Branding::logo_text( $settings ) ); ?></a></h1>
	<form name="loginform" id="loginform" action="#" method="post">
		<p>
			<label for="user_login"><?php esc_html_e( 'Username or Email Address', 'wp-custom-login-page' ); ?></label>
			<input type="text" name="log" id="user_login" class="input" value="" size="20" autocomplete="off" />
		</p>
		<div class="user-pass-wrap">
			<label for="user_pass"><?php esc_html_e( 'Password', 'wp-custom-login-page' ); ?></label>
			<div class="wp-pwd">
				<input type="password" name="pwd" id="user_pass" class="input password-input" value="" size="20" autocomplete="off" />
				<button type="button" class="button button-secondary wp-hide-pw hide-if-no-js" aria-label="<?php esc_attr_e( 'Show password', 'wp-custom-login-page' ); ?>">
					<span class="dashicons dashicons-visibility" aria-hidden="true"></span>
				</button>
			</div>
		</div>
		<p class="forgetmenot"><input name="rememberme" type="checkbox" id="rememberme" value="forever" /> <label for="rememberme"><?php esc_html_e( 'Remember Me', 'wp-custom-login-page' ); ?></label></p>
		<p class="submit">
			<input type="submit" name="wp-submit" id="wp-submit" class="button button-primary button-large" value="<?php esc_attr_e( 'Log In', 'wp-custom-login-page' ); ?>" />
		</p>
	</form>
	<p id="nav"><a href="#"><?php esc_html_e( 'Lost your password?', 'wp-custom-login-page' ); ?></a></p>
	<p id="backtoblog"<?php echo $settings['hide_back_link'] ? ' hidden' : ''; ?>><a href="#">
		<?php
		/* translators: %s: site name. */
		echo esc_html( sprintf( _x( '← Go to %s', 'site', 'wp-custom-login-page' ), get_bloginfo( 'name', 'display' ) ) );
		?>
	</a></p>
</div>
<div class="language-switcher"<?php echo $settings['hide_language_switcher'] ? ' hidden' : ''; ?>>
	<form action="#">
		<label for="language-switcher-locales"><span class="dashicons dashicons-translation" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'Language', 'wp-custom-login-page' ); ?></span></label>
		<select name="wp_lang" id="language-switcher-locales"><option><?php echo esc_html( get_locale() ); ?></option></select>
		<input type="submit" class="button" value="<?php esc_attr_e( 'Change', 'wp-custom-login-page' ); ?>" />
	</form>
</div>
		<?php wp_print_footer_scripts(); ?>
</body>
</html>
		<?php
		exit;
	}
}

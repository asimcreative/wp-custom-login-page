<?php
/**
 * Branding for wp-login.php.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage;

defined( 'ABSPATH' ) || exit;

/**
 * Logo, colours, background, custom CSS and the logo link on the login
 * screen. Only core login hooks are used, so the form itself (and plugins
 * that add fields to it, such as two-factor or CAPTCHA plugins) keeps
 * working.
 */
final class Branding {

	/**
	 * Sanitized settings.
	 *
	 * @var array<string, mixed>
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 */
	public function __construct( array $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'login_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'login_headerurl', array( $this, 'header_url' ) );
		add_filter( 'login_headertext', array( $this, 'header_text' ) );
		add_filter( 'login_body_class', array( $this, 'body_class' ) );

		if ( $this->settings['hide_language_switcher'] ) {
			add_filter( 'login_display_language_dropdown', '__return_false' );
		}
	}

	/**
	 * Stylesheet plus the inline custom properties and custom CSS.
	 *
	 * @return void
	 */
	public function enqueue() {
		self::enqueue_styles( $this->settings );
	}

	/**
	 * Enqueue the login stylesheet for the given settings. Shared with the
	 * live preview.
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 * @return void
	 */
	public static function enqueue_styles( array $settings ) {
		wp_enqueue_style( 'wpclp-login', plugins_url( 'assets/login.css', WPCLP_FILE ), array( 'login' ), WPCLP_VERSION );

		$inline = Css::inline( $settings, self::image_url( $settings['logo_id'] ), self::image_url( $settings['background_image_id'] ) );
		if ( '' !== $inline ) {
			wp_add_inline_style( 'wpclp-login', $inline );
		}
	}

	/**
	 * Where the logo links to: the chosen URL, else the site's home page
	 * (WordPress links to wordpress.org by default). Hooked to
	 * "login_headerurl"; the default URL passed in is not needed.
	 *
	 * @return string
	 */
	public function header_url() {
		return self::logo_link( $this->settings );
	}

	/**
	 * Logo link for the given settings.
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 * @return string
	 */
	public static function logo_link( array $settings ) {
		$link = $settings['logo_url'];
		if ( '' === $link ) {
			return home_url( '/' );
		}
		return '/' === $link[0] ? home_url( $link ) : $link;
	}

	/**
	 * Logo text (screen readers, and the link title): the chosen text, else
	 * the site name. Hooked to "login_headertext".
	 *
	 * @return string
	 */
	public function header_text() {
		return self::logo_text( $this->settings );
	}

	/**
	 * Logo text for the given settings.
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 * @return string
	 */
	public static function logo_text( array $settings ) {
		return '' !== $settings['logo_title'] ? $settings['logo_title'] : get_bloginfo( 'name', 'display' );
	}

	/**
	 * Body classes that switch on the logo rules in login.css.
	 *
	 * @param string[] $classes Classes.
	 * @return string[]
	 */
	public function body_class( $classes ) {
		$classes[] = 'wpclp';
		if ( '' !== self::image_url( $this->settings['logo_id'] ) ) {
			$classes[] = 'wpclp-has-logo';
		}
		return $classes;
	}

	/**
	 * Full-size URL of an image attachment, or "".
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string
	 */
	public static function image_url( $attachment_id ) {
		if ( ! $attachment_id ) {
			return '';
		}
		$url = wp_get_attachment_image_url( (int) $attachment_id, 'full' );
		return is_string( $url ) ? $url : '';
	}
}

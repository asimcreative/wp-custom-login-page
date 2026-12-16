<?php
/**
 * Settings → Login Page screen with a live preview.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage\Admin;

use AsimSaleem\CustomLoginPage\Branding;
use AsimSaleem\CustomLoginPage\Css;
use AsimSaleem\CustomLoginPage\CustomLoginUrl;
use AsimSaleem\CustomLoginPage\Ip;
use AsimSaleem\CustomLoginPage\Limiter;
use AsimSaleem\CustomLoginPage\LockoutLog;
use AsimSaleem\CustomLoginPage\LoginUrl;
use AsimSaleem\CustomLoginPage\Plugin;
use AsimSaleem\CustomLoginPage\Settings;
use AsimSaleem\CustomLoginPage\TransientStore;

defined( 'ABSPATH' ) || exit;

/**
 * A customizer-like screen: grouped controls on the left, the login page on
 * the right, updated as you type.
 *
 * Saving goes through options.php: settings_fields() prints the nonce and
 * WordPress checks it plus "manage_options" before calling sanitize().
 * Unlocking an address is a separate admin-post action with its own nonce
 * and capability check.
 */
final class SettingsPage {

	const SLUG  = 'wp-custom-login-page';
	const GROUP = 'wpclp';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_post_wpclp_unlock', array( $this, 'unlock' ) );
		add_action( 'add_option_' . Settings::OPTION, array( $this, 'added' ), 10, 2 );
		add_action( 'update_option_' . Settings::OPTION, array( $this, 'updated' ), 10, 2 );
	}

	/**
	 * Add the page under Settings.
	 *
	 * @return void
	 */
	public function add_page() {
		add_options_page(
			__( 'Custom Login Page', 'wp-custom-login-page' ),
			__( 'Login Page', 'wp-custom-login-page' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * URL of this screen.
	 *
	 * @param array $args Extra query arguments.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'options-general.php' ) );
	}

	/**
	 * Register the option.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => Settings::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Sanitize callback: the framework-free sanitizer plus checks that need
	 * WordPress (attachments, URL escaping, slug collisions).
	 *
	 * @param mixed $input Raw input.
	 * @return array<string, mixed>
	 */
	public function sanitize( $input ) {
		$clean = Settings::sanitize( $input );

		foreach ( Settings::ATTACHMENT_KEYS as $key ) {
			if ( $clean[ $key ] && ! wp_attachment_is_image( $clean[ $key ] ) ) {
				$clean[ $key ] = 0;
			}
		}
		$clean['logo_url'] = '' === $clean['logo_url'] ? '' : esc_url_raw( $clean['logo_url'], array( 'http', 'https' ) );

		$raw_slug = is_array( $input ) && isset( $input['login_slug'] ) && is_string( $input['login_slug'] ) ? $input['login_slug'] : '';
		$problem  = LoginUrl::slug_problem( $raw_slug );
		if ( '' !== $problem ) {
			add_settings_error( Settings::OPTION, 'wpclp_slug_' . $problem, $this->slug_problem_message( $problem ) );
		} elseif ( '' !== $clean['login_slug'] && $this->slug_in_use( $clean['login_slug'] ) ) {
			add_settings_error(
				Settings::OPTION,
				'wpclp_slug_in_use',
				__( 'The login URL was not changed: a post or page already uses that address. Choose another word.', 'wp-custom-login-page' )
			);
			$clean['login_slug'] = $this->stored_slug();
		}

		return $clean;
	}

	/**
	 * Human message for a slug problem code.
	 *
	 * @param string $problem Code from LoginUrl::slug_problem().
	 * @return string
	 */
	private function slug_problem_message( $problem ) {
		switch ( $problem ) {
			case 'too_short':
				/* translators: %d: minimum length. */
				return sprintf( __( 'The custom login URL needs at least %d letters or digits, so it was switched off.', 'wp-custom-login-page' ), LoginUrl::SLUG_MIN );
			case 'too_long':
				/* translators: %d: maximum length. */
				return sprintf( __( 'The custom login URL can be at most %d characters, so it was switched off.', 'wp-custom-login-page' ), LoginUrl::SLUG_MAX );
			default:
				return __( 'That word is used by WordPress itself (or tried first by bots), so the custom login URL was switched off. Choose another word.', 'wp-custom-login-page' );
		}
	}

	/**
	 * Whether any post, page or attachment already uses the slug.
	 *
	 * @param string $slug Slug.
	 * @return bool
	 */
	private function slug_in_use( $slug ) {
		$ids = get_posts(
			array(
				'name'             => $slug,
				'post_type'        => 'any',
				'post_status'      => array( 'publish', 'private', 'draft', 'pending', 'future', 'inherit' ),
				'numberposts'      => 1,
				'fields'           => 'ids',
				'suppress_filters' => true,
			)
		);
		return ! empty( $ids );
	}

	/**
	 * Slug currently saved.
	 *
	 * @return string
	 */
	private function stored_slug() {
		$stored = Settings::from_storage( get_option( Settings::OPTION, array() ) );
		return $stored['login_slug'];
	}

	/**
	 * First save of the option.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  New value.
	 * @return void
	 */
	public function added( $option, $value ) {
		$this->slug_changed( '', is_array( $value ) && isset( $value['login_slug'] ) ? (string) $value['login_slug'] : '' );
	}

	/**
	 * Later saves.
	 *
	 * @param mixed $old_value Old value.
	 * @param mixed $value     New value.
	 * @return void
	 */
	public function updated( $old_value, $value ) {
		$old = is_array( $old_value ) && isset( $old_value['login_slug'] ) ? (string) $old_value['login_slug'] : '';
		$new = is_array( $value ) && isset( $value['login_slug'] ) ? (string) $value['login_slug'] : '';
		$this->slug_changed( $old, $new );
	}

	/**
	 * When the login URL changes, show it and email it to the person who
	 * changed it, so it cannot be lost.
	 *
	 * @param string $old_slug Old slug.
	 * @param string $new_slug New slug.
	 * @return void
	 */
	private function slug_changed( $old_slug, $new_slug ) {
		if ( $old_slug === $new_slug || ! CustomLoginUrl::supported() ) {
			return;
		}

		if ( '' === $new_slug ) {
			add_settings_error(
				Settings::OPTION,
				'wpclp_slug_off',
				__( 'The custom login URL is off. Log in at wp-login.php as usual.', 'wp-custom-login-page' ),
				'info'
			);
			return;
		}

		$url = ( new CustomLoginUrl( Settings::sanitize( array( 'login_slug' => $new_slug ) ) ) )->login_url();

		add_settings_error(
			Settings::OPTION,
			'wpclp_slug_new',
			sprintf(
				/* translators: %s: new login URL. */
				__( 'Your login page is now at %s. Bookmark it: wp-login.php no longer works. A copy was sent to your email address.', 'wp-custom-login-page' ),
				$url
			),
			'success'
		);

		$user = wp_get_current_user();
		if ( $user && $user->exists() && is_email( $user->user_email ) ) {
			wp_mail(
				$user->user_email,
				/* translators: %s: site name. */
				sprintf( __( '[%s] New login address', 'wp-custom-login-page' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
				sprintf(
					/* translators: 1: new login URL, 2: constant name. */
					__( "The login page of this site was moved to:\n\n%1\$s\n\nwp-login.php and logged-out visits to wp-admin no longer show it. If you ever lose this address, add this line to wp-config.php to switch the custom address off:\n\ndefine( '%2\$s', true );", 'wp-custom-login-page' ),
					$url,
					'WPCLP_DISABLE_LOGIN_URL'
				)
			);
		}
	}

	/**
	 * Scripts and styles, only on this screen.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ) {
		if ( 'settings_page_' . self::SLUG !== $hook_suffix ) {
			return;
		}
		$settings = Plugin::settings();

		wp_enqueue_media();
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style( 'wpclp-admin', plugins_url( 'assets/admin.css', WPCLP_FILE ), array(), WPCLP_VERSION );
		wp_enqueue_script( 'wpclp-admin', plugins_url( 'assets/admin.js', WPCLP_FILE ), array( 'jquery', 'wp-color-picker' ), WPCLP_VERSION, true );
		wp_localize_script(
			'wpclp-admin',
			'wpclpAdmin',
			array(
				'colorVariables'  => Css::COLOR_VARIABLES,
				'backgroundModes' => Css::BACKGROUND_MODES,
				'siteName'        => get_bloginfo( 'name', 'display' ),
				'logoUrl'         => Branding::image_url( $settings['logo_id'] ),
				'backgroundUrl'   => Branding::image_url( $settings['background_image_id'] ),
				'i18n'            => array(
					'chooseLogo'       => __( 'Choose a logo', 'wp-custom-login-page' ),
					'chooseBackground' => __( 'Choose a background image', 'wp-custom-login-page' ),
					'useImage'         => __( 'Use this image', 'wp-custom-login-page' ),
				),
			)
		);
	}

	/**
	 * Unlock an address (admin-post handler).
	 *
	 * @return void
	 */
	public function unlock() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'wp-custom-login-page' ), 403 );
		}
		check_admin_referer( 'wpclp_unlock' );

		$ip = isset( $_POST['ip'] ) ? sanitize_text_field( wp_unslash( $_POST['ip'] ) ) : '';
		if ( Ip::is_valid( $ip ) ) {
			( new Limiter( new TransientStore(), Plugin::settings() ) )->unlock( $ip );
			update_option( LockoutLog::OPTION, LockoutLog::end( get_option( LockoutLog::OPTION, array() ), $ip, time() ), false );
		}

		wp_safe_redirect( self::url( array( 'wpclp_notice' => 'unlocked' ) ) . '#wpclp-lockouts' );
		exit;
	}

	/**
	 * Render the page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = Plugin::settings();

		echo '<div class="wrap wpclp-wrap">';
		printf( '<h1>%s</h1>', esc_html__( 'Custom Login Page', 'wp-custom-login-page' ) );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only flag set by our own redirect.
		if ( isset( $_GET['wpclp_notice'] ) && 'unlocked' === sanitize_key( wp_unslash( $_GET['wpclp_notice'] ) ) ) {
			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html__( 'The address was unlocked.', 'wp-custom-login-page' ) );
		}

		$this->render_login_url_status( $settings );

		echo '<div class="wpclp-layout">';
		echo '<form action="options.php" method="post" class="wpclp-controls" id="wpclp-form">';
		settings_fields( self::GROUP );

		$this->render_branding_sections( $settings );
		$this->render_security_sections( $settings );

		submit_button();
		echo '</form>';

		$this->render_preview_pane();
		echo '</div>';

		$this->render_lockouts();
		$this->render_footer();
		echo '</div>';
	}

	/**
	 * Where to log in right now.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return void
	 */
	private function render_login_url_status( array $settings ) {
		if ( CustomLoginUrl::active( $settings ) ) {
			printf(
				'<div class="notice notice-info inline"><p>%s <a href="%s"><code>%s</code></a></p></div>',
				esc_html__( 'Your login page:', 'wp-custom-login-page' ),
				esc_url( ( new CustomLoginUrl( $settings ) )->login_url() ),
				esc_html( ( new CustomLoginUrl( $settings ) )->login_url() )
			);
		} elseif ( Settings::has_custom_login_url( $settings ) && CustomLoginUrl::disabled_by_constant() ) {
			printf(
				'<div class="notice notice-warning inline"><p>%s</p></div>',
				esc_html__( 'A custom login URL is saved, but WPCLP_DISABLE_LOGIN_URL in wp-config.php switches it off. wp-login.php works as usual.', 'wp-custom-login-page' )
			);
		}
	}

	/**
	 * Logo, colours, background and CSS.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return void
	 */
	private function render_branding_sections( array $settings ) {
		$this->open_section( 'wpclp-logo', __( 'Logo', 'wp-custom-login-page' ), true );
		$this->image_field( 'logo_id', __( 'Logo image', 'wp-custom-login-page' ), $settings, 'logo' );
		$this->number_field( 'logo_width', __( 'Width (px)', 'wp-custom-login-page' ), $settings, Settings::LOGO_MIN, Settings::LOGO_MAX );
		$this->number_field( 'logo_height', __( 'Height (px)', 'wp-custom-login-page' ), $settings, Settings::LOGO_MIN, Settings::LOGO_MAX );
		$this->text_field( 'logo_url', __( 'Logo link', 'wp-custom-login-page' ), $settings, home_url( '/' ), __( 'Where the logo leads. Empty: your home page.', 'wp-custom-login-page' ), 'url' );
		$this->text_field( 'logo_title', __( 'Logo text', 'wp-custom-login-page' ), $settings, get_bloginfo( 'name', 'display' ), __( 'Read by screen readers. Empty: the site name.', 'wp-custom-login-page' ) );
		$this->close_section();

		$this->open_section( 'wpclp-colors', __( 'Colours and background', 'wp-custom-login-page' ) );
		$labels = array(
			'background_color'  => __( 'Page background', 'wp-custom-login-page' ),
			'form_background'   => __( 'Form background', 'wp-custom-login-page' ),
			'form_text_color'   => __( 'Form text', 'wp-custom-login-page' ),
			'link_color'        => __( 'Links', 'wp-custom-login-page' ),
			'button_color'      => __( 'Button', 'wp-custom-login-page' ),
			'button_text_color' => __( 'Button text', 'wp-custom-login-page' ),
		);
		foreach ( $labels as $key => $label ) {
			$this->color_field( $key, $label, $settings );
		}
		$this->image_field( 'background_image_id', __( 'Background image', 'wp-custom-login-page' ), $settings, 'background' );
		$this->select_field(
			'background_size',
			__( 'Background image size', 'wp-custom-login-page' ),
			$settings,
			array(
				'cover'   => __( 'Cover the page', 'wp-custom-login-page' ),
				'contain' => __( 'Fit inside the page', 'wp-custom-login-page' ),
				'repeat'  => __( 'Tile (repeat)', 'wp-custom-login-page' ),
			)
		);
		$this->number_field( 'form_radius', __( 'Corner radius (px)', 'wp-custom-login-page' ), $settings, 0, Settings::RADIUS_MAX );
		$this->checkbox_field( 'hide_back_link', __( 'Hide the "Go to site" link', 'wp-custom-login-page' ), $settings );
		$this->checkbox_field( 'hide_language_switcher', __( 'Hide the language switcher', 'wp-custom-login-page' ), $settings );
		$this->close_section();

		$this->open_section( 'wpclp-css', __( 'Custom CSS', 'wp-custom-login-page' ) );
		printf(
			'<p><label for="wpclp_custom_css">%1$s</label><textarea id="wpclp_custom_css" name="%2$s[custom_css]" rows="10" class="large-text code" spellcheck="false" data-preview="1">%3$s</textarea></p><p class="description">%4$s</p>',
			esc_html__( 'Extra CSS for the login page', 'wp-custom-login-page' ),
			esc_attr( Settings::OPTION ),
			esc_textarea( $settings['custom_css'] ),
			esc_html__( 'Printed after the plugin styles, so it wins. Example: .login form { box-shadow: none; }', 'wp-custom-login-page' )
		);
		$this->close_section();
	}

	/**
	 * Login URL, limits and errors.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return void
	 */
	private function render_security_sections( array $settings ) {
		$this->open_section( 'wpclp-url', __( 'Custom login URL', 'wp-custom-login-page' ) );
		if ( ! CustomLoginUrl::supported() ) {
			printf( '<p>%s</p>', esc_html__( 'Not available on multisite networks in this version.', 'wp-custom-login-page' ) );
		} else {
			printf(
				'<p><label for="wpclp_login_slug">%1$s</label><span class="wpclp-slug"><code>%2$s</code><input type="text" id="wpclp_login_slug" name="%3$s[login_slug]" value="%4$s" class="regular-text code" placeholder="%5$s" autocomplete="off" spellcheck="false" /></span></p>',
				esc_html__( 'Login address', 'wp-custom-login-page' ),
				esc_html( trailingslashit( home_url() ) ),
				esc_attr( Settings::OPTION ),
				esc_attr( $settings['login_slug'] ),
				esc_attr__( 'for example team-door', 'wp-custom-login-page' )
			);
			printf(
				'<p class="description">%s</p>',
				esc_html__( 'Optional. Leave empty to keep wp-login.php. With a word set, wp-login.php shows your 404 page and the login form lives at the new address. If you ever forget it, add define( \'WPCLP_DISABLE_LOGIN_URL\', true ); to wp-config.php.', 'wp-custom-login-page' )
			);
			$this->checkbox_field( 'hide_wp_admin', __( 'Send logged-out visitors of wp-admin to the 404 page instead of the login page', 'wp-custom-login-page' ), $settings );
		}
		$this->close_section();

		$this->open_section( 'wpclp-limits', __( 'Login attempts', 'wp-custom-login-page' ) );
		$this->checkbox_field( 'limit_enabled', __( 'Limit failed login attempts', 'wp-custom-login-page' ), $settings );
		$this->number_field( 'max_attempts', __( 'Attempts allowed', 'wp-custom-login-page' ), $settings, 1, Settings::ATTEMPTS_MAX );
		$this->number_field( 'window_minutes', __( 'Within (minutes)', 'wp-custom-login-page' ), $settings, 1, Settings::WINDOW_MAX );
		$this->number_field( 'lockout_minutes', __( 'Lockout length (minutes)', 'wp-custom-login-page' ), $settings, 1, Settings::LOCKOUT_MAX );
		$this->select_field(
			'ip_source',
			__( 'Visitor address comes from', 'wp-custom-login-page' ),
			$settings,
			array(
				'REMOTE_ADDR'           => __( 'Direct connection (REMOTE_ADDR), recommended', 'wp-custom-login-page' ),
				'HTTP_CF_CONNECTING_IP' => __( 'Cloudflare (CF-Connecting-IP)', 'wp-custom-login-page' ),
				'HTTP_X_FORWARDED_FOR'  => __( 'Proxy or load balancer (X-Forwarded-For)', 'wp-custom-login-page' ),
				'HTTP_X_REAL_IP'        => __( 'Nginx proxy (X-Real-IP)', 'wp-custom-login-page' ),
			),
			__( 'Only pick a header when your site really sits behind that proxy; otherwise attackers can fake their address. A header is only read when the request comes from one of the trusted proxies below.', 'wp-custom-login-page' )
		);
		printf(
			'<p><label for="wpclp_trusted_proxies">%1$s</label><textarea id="wpclp_trusted_proxies" name="%2$s[trusted_proxies]" rows="3" class="large-text code" spellcheck="false" placeholder="10.0.0.0/8&#10;2001:db8::/32">%3$s</textarea></p><p class="description">%4$s</p>',
			esc_html__( 'Trusted proxies', 'wp-custom-login-page' ),
			esc_attr( Settings::OPTION ),
			esc_textarea( implode( "\n", $settings['trusted_proxies'] ) ),
			esc_html__( 'One IP address or CIDR range per line: the addresses your proxy or load balancer connects from. For Cloudflare, paste the ranges listed at cloudflare.com/ips. Leave empty to always use the direct connection address.', 'wp-custom-login-page' )
		);
		printf(
			'<p><label for="wpclp_allowlist">%1$s</label><textarea id="wpclp_allowlist" name="%2$s[allowlist]" rows="3" class="large-text code" spellcheck="false" placeholder="203.0.113.10&#10;198.51.100.0/24">%3$s</textarea></p><p class="description">%4$s</p>',
			esc_html__( 'Never lock out these addresses', 'wp-custom-login-page' ),
			esc_attr( Settings::OPTION ),
			esc_textarea( implode( "\n", $settings['allowlist'] ) ),
			esc_html__( 'One IP address or CIDR range per line, for example your office.', 'wp-custom-login-page' )
		);
		$this->checkbox_field( 'generic_errors', __( 'Show one generic message for a wrong username or password (do not reveal which usernames exist)', 'wp-custom-login-page' ), $settings );
		$this->close_section();
	}

	/**
	 * The preview iframe with device buttons.
	 *
	 * @return void
	 */
	private function render_preview_pane() {
		$src = wp_nonce_url( admin_url( 'admin-post.php?action=wpclp_preview' ), 'wpclp_preview' );

		echo '<div class="wpclp-preview-pane">';
		echo '<div class="wpclp-preview-toolbar" role="group" aria-label="' . esc_attr__( 'Preview size', 'wp-custom-login-page' ) . '">';
		printf( '<strong>%s</strong>', esc_html__( 'Live preview', 'wp-custom-login-page' ) );
		$devices = array(
			'desktop' => __( 'Desktop', 'wp-custom-login-page' ),
			'tablet'  => __( 'Tablet', 'wp-custom-login-page' ),
			'mobile'  => __( 'Mobile', 'wp-custom-login-page' ),
		);
		foreach ( $devices as $device => $label ) {
			printf(
				'<button type="button" class="button wpclp-device" data-device="%1$s" aria-pressed="%2$s">%3$s</button>',
				esc_attr( $device ),
				'desktop' === $device ? 'true' : 'false',
				esc_html( $label )
			);
		}
		echo '</div>';
		printf(
			'<div class="wpclp-preview-frame" data-device="desktop"><iframe id="wpclp-preview" src="%1$s" title="%2$s"></iframe></div>',
			esc_url( $src ),
			esc_attr__( 'Login page preview', 'wp-custom-login-page' )
		);
		printf( '<p class="description">%s</p>', esc_html__( 'Changes show here right away and go live when you save.', 'wp-custom-login-page' ) );
		echo '</div>';
	}

	/**
	 * Active and recent lockouts.
	 *
	 * @return void
	 */
	private function render_lockouts() {
		$log    = LockoutLog::normalize( get_option( LockoutLog::OPTION, array() ) );
		$now    = time();
		$active = LockoutLog::active( $log, $now );

		printf( '<h2 id="wpclp-lockouts">%s</h2>', esc_html__( 'Lockouts', 'wp-custom-login-page' ) );
		if ( ! $log ) {
			printf( '<p>%s</p>', esc_html__( 'No lockouts so far.', 'wp-custom-login-page' ) );
			return;
		}

		echo '<table class="widefat striped wpclp-lockouts"><thead><tr>';
		foreach ( array( __( 'Address', 'wp-custom-login-page' ), __( 'Username tried', 'wp-custom-login-page' ), __( 'Locked', 'wp-custom-login-page' ), __( 'Status', 'wp-custom-login-page' ) ) as $heading ) {
			printf( '<th scope="col">%s</th>', esc_html( $heading ) );
		}
		echo '</tr></thead><tbody>';

		$unlockable = wp_list_pluck( $active, 'until', 'ip' );
		foreach ( array_slice( $log, 0, 20 ) as $entry ) {
			echo '<tr>';
			printf( '<td><code>%s</code></td>', esc_html( $entry['ip'] ) );
			printf( '<td>%s</td>', esc_html( '' !== $entry['username'] ? $entry['username'] : '-' ) );
			printf(
				'<td>%s</td>',
				esc_html(
					sprintf(
						/* translators: %s: time span such as "5 mins". */
						__( '%s ago', 'wp-custom-login-page' ),
						human_time_diff( $entry['time'], $now )
					)
				)
			);
			echo '<td>';
			// Only the newest entry of a locked address gets the button.
			if ( isset( $unlockable[ $entry['ip'] ] ) && $unlockable[ $entry['ip'] ] === $entry['until'] ) {
				unset( $unlockable[ $entry['ip'] ] );
				printf(
					/* translators: %s: time span such as "12 mins". */
					esc_html__( 'Locked for %s more', 'wp-custom-login-page' ) . ' ',
					esc_html( human_time_diff( $now, $entry['until'] ) )
				);
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="wpclp-inline-form">';
				echo '<input type="hidden" name="action" value="wpclp_unlock" />';
				printf( '<input type="hidden" name="ip" value="%s" />', esc_attr( $entry['ip'] ) );
				// One form per row: a plain hidden field avoids repeating the "_wpnonce" element ID.
				printf( '<input type="hidden" name="_wpnonce" value="%s" />', esc_attr( wp_create_nonce( 'wpclp_unlock' ) ) );
				printf( '<button type="submit" class="button button-small">%s</button>', esc_html__( 'Unlock', 'wp-custom-login-page' ) );
				echo '</form>';
			} else {
				esc_html_e( 'Ended', 'wp-custom-login-page' );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Credit line.
	 *
	 * @return void
	 */
	private function render_footer() {
		printf(
			'<p class="wpclp-footer">%s</p>',
			wp_kses(
				sprintf(
					/* translators: %s: author link. */
					__( 'Developed by %s', 'wp-custom-login-page' ),
					'<a href="https://www.asimsaleem.dev" target="_blank" rel="noopener noreferrer">Asim Saleem</a>'
				),
				array(
					'a' => array(
						'href'   => array(),
						'target' => array(),
						'rel'    => array(),
					),
				)
			)
		);
	}

	/**
	 * Start a collapsible group of controls.
	 *
	 * @param string $id    Element ID.
	 * @param string $title Title.
	 * @param bool   $open  Open by default.
	 * @return void
	 */
	private function open_section( $id, $title, $open = false ) {
		printf(
			'<details class="wpclp-section" id="%1$s"%2$s><summary>%3$s</summary><div class="wpclp-section-body">',
			esc_attr( $id ),
			$open ? ' open' : '',
			esc_html( $title )
		);
	}

	/**
	 * End a group.
	 *
	 * @return void
	 */
	private function close_section() {
		echo '</div></details>';
	}

	/**
	 * Name attribute for a key.
	 *
	 * @param string $key Settings key.
	 * @return string
	 */
	private function name( $key ) {
		return Settings::OPTION . '[' . $key . ']';
	}

	/**
	 * Text or URL input.
	 *
	 * @param string               $key         Key.
	 * @param string               $label       Label.
	 * @param array<string, mixed> $settings    Settings.
	 * @param string               $placeholder Placeholder.
	 * @param string               $description Help text.
	 * @param string               $type        Input type.
	 * @return void
	 */
	private function text_field( $key, $label, array $settings, $placeholder = '', $description = '', $type = 'text' ) {
		printf(
			'<p><label for="wpclp_%1$s">%2$s</label><input type="%3$s" id="wpclp_%1$s" name="%4$s" value="%5$s" class="regular-text" placeholder="%6$s" data-preview="1" /></p>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( $type ),
			esc_attr( $this->name( $key ) ),
			esc_attr( $settings[ $key ] ),
			esc_attr( $placeholder )
		);
		if ( '' !== $description ) {
			printf( '<p class="description">%s</p>', esc_html( $description ) );
		}
	}

	/**
	 * Number input.
	 *
	 * @param string               $key      Key.
	 * @param string               $label    Label.
	 * @param array<string, mixed> $settings Settings.
	 * @param int                  $min      Minimum.
	 * @param int                  $max      Maximum.
	 * @return void
	 */
	private function number_field( $key, $label, array $settings, $min, $max ) {
		printf(
			'<p class="wpclp-inline"><label for="wpclp_%1$s">%2$s</label><input type="number" id="wpclp_%1$s" name="%3$s" value="%4$d" min="%5$d" max="%6$d" step="1" class="small-text" data-preview="1" /></p>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( $this->name( $key ) ),
			(int) $settings[ $key ],
			(int) $min,
			(int) $max
		);
	}

	/**
	 * Checkbox.
	 *
	 * @param string               $key      Key.
	 * @param string               $label    Label.
	 * @param array<string, mixed> $settings Settings.
	 * @return void
	 */
	private function checkbox_field( $key, $label, array $settings ) {
		printf(
			'<p><label for="wpclp_%1$s"><input type="checkbox" id="wpclp_%1$s" name="%2$s" value="1" %3$s data-preview="1" /> %4$s</label></p>',
			esc_attr( $key ),
			esc_attr( $this->name( $key ) ),
			checked( (bool) $settings[ $key ], true, false ),
			esc_html( $label )
		);
	}

	/**
	 * Select.
	 *
	 * @param string                $key         Key.
	 * @param string                $label       Label.
	 * @param array<string, mixed>  $settings    Settings.
	 * @param array<string, string> $options     Value => label.
	 * @param string                $description Help text.
	 * @return void
	 */
	private function select_field( $key, $label, array $settings, array $options, $description = '' ) {
		printf( '<p><label for="wpclp_%1$s">%2$s</label><select id="wpclp_%1$s" name="%3$s" data-preview="1">', esc_attr( $key ), esc_html( $label ), esc_attr( $this->name( $key ) ) );
		foreach ( $options as $value => $option_label ) {
			printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $value ), selected( $settings[ $key ], $value, false ), esc_html( $option_label ) );
		}
		echo '</select></p>';
		if ( '' !== $description ) {
			printf( '<p class="description">%s</p>', esc_html( $description ) );
		}
	}

	/**
	 * Colour picker. Empty means "WordPress default".
	 *
	 * @param string               $key      Key.
	 * @param string               $label    Label.
	 * @param array<string, mixed> $settings Settings.
	 * @return void
	 */
	private function color_field( $key, $label, array $settings ) {
		printf(
			'<div class="wpclp-color"><label for="wpclp_%1$s">%2$s</label><input type="text" id="wpclp_%1$s" name="%3$s" value="%4$s" class="wpclp-color-input" data-key="%1$s" maxlength="7" data-preview="1" /></div>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( $this->name( $key ) ),
			esc_attr( $settings[ $key ] )
		);
	}

	/**
	 * Media library picker.
	 *
	 * @param string               $key      Key.
	 * @param string               $label    Label.
	 * @param array<string, mixed> $settings Settings.
	 * @param string               $kind     "logo" or "background".
	 * @return void
	 */
	private function image_field( $key, $label, array $settings, $kind ) {
		$url = Branding::image_url( $settings[ $key ] );

		printf(
			'<div class="wpclp-image" data-kind="%1$s"><span class="wpclp-label">%2$s</span><img src="%3$s" alt="" class="wpclp-image-thumb"%4$s /><input type="hidden" name="%5$s" value="%6$d" class="wpclp-image-id" data-url="%3$s" />',
			esc_attr( $kind ),
			esc_html( $label ),
			esc_url( $url ),
			'' === $url ? ' hidden' : '',
			esc_attr( $this->name( $key ) ),
			(int) $settings[ $key ]
		);
		printf(
			'<span class="wpclp-image-buttons"><button type="button" class="button wpclp-image-choose">%1$s</button> <button type="button" class="button-link wpclp-image-remove"%2$s>%3$s</button></span></div>',
			esc_html__( 'Choose image', 'wp-custom-login-page' ),
			'' === $url ? ' hidden' : '',
			esc_html__( 'Remove', 'wp-custom-login-page' )
		);
	}
}

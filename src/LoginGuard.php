<?php
/**
 * Login attempt limits and friendlier error messages.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage;

use WP_Error;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Connects the Limiter to the WordPress authentication hooks.
 *
 * The check runs on "authenticate" after the core username/password and
 * cookie handlers, so it also covers XML-RPC logins, and it replaces even a
 * correct password with an error while the address is locked out.
 */
final class LoginGuard {

	const ERROR_LOCKED  = 'wpclp_locked';
	const ERROR_GENERIC = 'wpclp_invalid_login';

	/**
	 * Error codes core uses for a wrong username, email or password.
	 */
	const CREDENTIAL_ERRORS = array( 'invalid_username', 'invalid_email', 'incorrect_password' );

	/**
	 * Sanitized settings.
	 *
	 * @var array<string, mixed>
	 */
	private $settings;

	/**
	 * Limiter.
	 *
	 * @var Limiter
	 */
	private $limiter;

	/**
	 * Result of the failure recorded during this request, if any.
	 *
	 * @var array|null
	 */
	private $last_failure = null;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 * @param Limiter|null         $limiter  Limiter; built from transients when omitted.
	 */
	public function __construct( array $settings, $limiter = null ) {
		$this->settings = $settings;
		$this->limiter  = $limiter instanceof Limiter ? $limiter : new Limiter( new TransientStore(), $settings );
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		if ( $this->settings['limit_enabled'] ) {
			add_filter( 'authenticate', array( $this, 'block_locked' ), 99, 3 );
			add_action( 'wp_login_failed', array( $this, 'record_failure' ), 10, 2 );
			add_action( 'wp_login', array( $this, 'clear_failures' ), 10, 2 );
		}
		add_filter( 'wp_login_errors', array( $this, 'login_errors' ), 10, 2 );
	}

	/**
	 * The visitor's address, read the way the settings say.
	 *
	 * @return string
	 */
	public function client_ip() {
		$server = array();
		foreach ( Settings::IP_SOURCES as $key ) {
			if ( isset( $_SERVER[ $key ] ) ) {
				$server[ $key ] = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
			}
		}

		/**
		 * Filter the address used for login limits, for setups the built-in
		 * options do not cover.
		 *
		 * @param string $ip     Address (may be "").
		 * @param array  $server The $_SERVER values that were considered.
		 */
		$ip = apply_filters( 'wpclp_client_ip', Ip::resolve( $server, $this->settings['ip_source'] ), $server );

		return Ip::is_valid( $ip ) ? $ip : '';
	}

	/**
	 * "authenticate" filter: refuse every login from a locked-out address.
	 *
	 * @param WP_User|WP_Error|null $user     Result so far.
	 * @param string                $username Username or email.
	 * @param string                $password Password.
	 * @return WP_User|WP_Error|null
	 */
	public function block_locked( $user, $username, $password ) {
		if ( '' === (string) $username && '' === (string) $password ) {
			// Just loading the form, or a cookie check.
			return $user;
		}
		$remaining = $this->limiter->lockout_remaining( $this->client_ip() );
		if ( $remaining > 0 ) {
			return new WP_Error( self::ERROR_LOCKED, self::lockout_message( $remaining ) );
		}
		return $user;
	}

	/**
	 * "wp_login_failed": count the failure, log a new lockout.
	 *
	 * @param string        $username Username that was tried.
	 * @param WP_Error|null $error    Why it failed.
	 * @return void
	 */
	public function record_failure( $username, $error = null ) {
		$ip       = $this->client_ip();
		$was_open = 0 === $this->limiter->lockout_remaining( $ip );

		$this->last_failure = $this->limiter->record_failure( $ip );

		if ( $was_open && $this->last_failure['locked'] ) {
			$log = LockoutLog::add( get_option( LockoutLog::OPTION, array() ), $ip, (string) $username, time(), $this->last_failure['locked_until'] );
			update_option( LockoutLog::OPTION, $log, false );

			/**
			 * Fires when an address gets locked out.
			 *
			 * @param string $ip       Address.
			 * @param string $username Username tried last.
			 * @param int    $until    Unix time the lockout ends.
			 */
			do_action( 'wpclp_lockout', $ip, (string) $username, $this->last_failure['locked_until'] );
		}
	}

	/**
	 * "wp_login": a successful login resets the counter.
	 *
	 * @param string       $user_login Username.
	 * @param WP_User|null $user       User.
	 * @return void
	 */
	public function clear_failures( $user_login, $user = null ) {
		$this->limiter->clear_failures( $this->client_ip() );
	}

	/**
	 * "wp_login_errors": generic credential errors, attempts left and the
	 * lockout notice on the login screen.
	 *
	 * @param WP_Error $errors      Errors to show.
	 * @param string   $redirect_to Redirect target.
	 * @return WP_Error
	 */
	public function login_errors( $errors, $redirect_to = '' ) {
		if ( ! $errors instanceof WP_Error ) {
			return $errors;
		}

		if ( $this->settings['generic_errors'] && array_intersect( self::CREDENTIAL_ERRORS, $errors->get_error_codes() ) ) {
			foreach ( self::CREDENTIAL_ERRORS as $code ) {
				$errors->remove( $code );
			}
			$errors->add(
				self::ERROR_GENERIC,
				'<strong>' . esc_html__( 'Error:', 'wp-custom-login-page' ) . '</strong> ' . esc_html__( 'The username or password is incorrect.', 'wp-custom-login-page' )
			);
		}

		if ( ! $this->settings['limit_enabled'] ) {
			return $errors;
		}

		$ip        = $this->client_ip();
		$remaining = $this->limiter->lockout_remaining( $ip );

		if ( $remaining > 0 ) {
			if ( ! in_array( self::ERROR_LOCKED, $errors->get_error_codes(), true ) ) {
				$errors->add( self::ERROR_LOCKED, self::lockout_message( $remaining ) );
			}
			return $errors;
		}

		if ( null !== $this->last_failure && $this->last_failure['counted'] && $this->last_failure['remaining'] > 0 ) {
			$errors->add(
				'wpclp_attempts_left',
				'<span class="wpclp-attempts">' . esc_html(
					sprintf(
						/* translators: %d: number of login attempts left. */
						_n( '%d attempt left before a temporary lockout.', '%d attempts left before a temporary lockout.', $this->last_failure['remaining'], 'wp-custom-login-page' ),
						$this->last_failure['remaining']
					)
				) . '</span>',
				'message'
			);
		}

		return $errors;
	}

	/**
	 * Message shown while locked out.
	 *
	 * @param int $seconds Seconds left.
	 * @return string HTML.
	 */
	public static function lockout_message( $seconds ) {
		$minutes = max( 1, (int) ceil( $seconds / 60 ) );
		return '<strong>' . esc_html__( 'Too many failed login attempts.', 'wp-custom-login-page' ) . '</strong> ' . esc_html(
			sprintf(
				/* translators: %d: minutes until the visitor can try again. */
				_n( 'Please try again in %d minute.', 'Please try again in %d minutes.', $minutes, 'wp-custom-login-page' ),
				$minutes
			)
		);
	}
}

<?php
/**
 * LoginGuard tests, with small WordPress stand-ins.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage\Tests\Unit;

use AsimSaleem\CustomLoginPage\Limiter;
use AsimSaleem\CustomLoginPage\LockoutLog;
use AsimSaleem\CustomLoginPage\LoginGuard;
use AsimSaleem\CustomLoginPage\Settings;
use AsimSaleem\CustomLoginPage\Tests\Support\ArrayStore;
use AsimSaleem\CustomLoginPage\Tests\Support\FakeClock;
use PHPUnit\Framework\TestCase;
use WP_Error;
use WP_User;

final class LoginGuardTest extends TestCase {

	/**
	 * Saved $_SERVER.
	 *
	 * @var array
	 */
	private $server;

	/**
	 * Clock.
	 *
	 * @var FakeClock
	 */
	private $clock;

	/**
	 * Store.
	 *
	 * @var ArrayStore
	 */
	private $store;

	protected function setUp(): void {
		require_once dirname( __DIR__ ) . '/stubs/wp-stubs.php';
		wpclp_test_reset();
		$this->server           = $_SERVER;
		$_SERVER['REMOTE_ADDR'] = '203.0.113.5';
		$this->clock            = new FakeClock( time() );
		$this->store            = new ArrayStore( $this->clock );
	}

	protected function tearDown(): void {
		$_SERVER = $this->server;
	}

	private function guard( array $overrides = array() ) {
		$settings = array_merge( Settings::defaults(), array( 'max_attempts' => 3 ), $overrides );
		return new LoginGuard( $settings, new Limiter( $this->store, $settings, $this->clock ) );
	}

	private function fail_logins( LoginGuard $guard, $times, $username = 'admin' ) {
		for ( $i = 0; $i < $times; $i++ ) {
			$guard->record_failure( $username, new WP_Error( 'incorrect_password', 'Wrong' ) );
		}
	}

	public function test_registers_hooks() {
		$this->guard()->register();
		$hooks = array_column( $GLOBALS['wpclp_test_hooks'], 2, 0 );

		$this->assertSame( 99, $hooks['authenticate'], 'Must run after core password and cookie checks.' );
		$this->assertArrayHasKey( 'wp_login_failed', $hooks );
		$this->assertArrayHasKey( 'wp_login', $hooks );
		$this->assertArrayHasKey( 'wp_login_errors', $hooks );
	}

	public function test_disabled_limits_register_only_the_error_filter() {
		$this->guard( array( 'limit_enabled' => false ) )->register();
		$this->assertSame( array( 'wp_login_errors' ), array_column( $GLOBALS['wpclp_test_hooks'], 0 ) );
	}

	public function test_allows_logins_until_locked() {
		$guard = $this->guard();
		$user  = new WP_User( 1 );

		$this->fail_logins( $guard, 2 );
		$this->assertSame( $user, $guard->block_locked( $user, 'admin', 'secret' ) );

		$this->fail_logins( $guard, 1 );
		$result = $guard->block_locked( $user, 'admin', 'right-password' );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( LoginGuard::ERROR_LOCKED, $result->get_error_code() );
		$this->assertStringContainsString( 'Too many failed login attempts', $result->get_error_messages()[0] );
	}

	public function test_loading_the_form_is_never_blocked() {
		$guard = $this->guard();
		$this->fail_logins( $guard, 3 );
		$this->assertNull( $guard->block_locked( null, '', '' ) );
	}

	public function test_lockout_is_logged_once_and_announced() {
		$guard = $this->guard();
		$this->fail_logins( $guard, 5, 'root' );

		$log = $GLOBALS['wpclp_test_options'][ LockoutLog::OPTION ];
		$this->assertCount( 1, $log );
		$this->assertSame( '203.0.113.5', $log[0]['ip'] );
		$this->assertSame( 'root', $log[0]['username'] );

		$lockouts = array_values(
			array_filter(
				$GLOBALS['wpclp_test_actions'],
				function ( $action ) {
					return 'wpclp_lockout' === $action[0];
				}
			)
		);
		$this->assertCount( 1, $lockouts );
		$this->assertSame( '203.0.113.5', $lockouts[0][1] );
	}

	public function test_success_resets_the_counter() {
		$guard = $this->guard();
		$this->fail_logins( $guard, 2 );
		$guard->clear_failures( 'admin', new WP_User( 1 ) );
		$this->fail_logins( $guard, 2 );

		// 2 + 2 failures with a reset in between: still not locked.
		$this->assertInstanceOf( WP_User::class, $guard->block_locked( new WP_User( 1 ), 'admin', 'x' ) );
	}

	public function test_generic_error_replaces_username_hints() {
		$guard  = $this->guard( array( 'limit_enabled' => false ) );
		$errors = new WP_Error( 'invalid_username', 'The username <strong>bob</strong> is not registered on this site.' );

		$errors = $guard->login_errors( $errors );

		$this->assertSame( array( LoginGuard::ERROR_GENERIC ), $errors->get_error_codes() );
		$this->assertStringContainsString( 'The username or password is incorrect.', $errors->get_error_messages()[0] );
		$this->assertStringNotContainsString( 'bob', implode( ' ', $errors->get_error_messages() ) );
	}

	public function test_generic_errors_can_be_switched_off() {
		$guard  = $this->guard(
			array(
				'limit_enabled'  => false,
				'generic_errors' => false,
			)
		);
		$errors = $guard->login_errors( new WP_Error( 'incorrect_password', 'Wrong password' ) );
		$this->assertSame( array( 'incorrect_password' ), $errors->get_error_codes() );
	}

	public function test_other_errors_are_left_alone() {
		$errors = $this->guard()->login_errors( new WP_Error( 'expired', 'Session expired' ) );
		$this->assertSame( array( 'expired' ), $errors->get_error_codes() );
	}

	public function test_shows_attempts_left_after_a_failure() {
		$guard = $this->guard();
		$this->fail_logins( $guard, 1 );

		$errors = $guard->login_errors( new WP_Error( 'incorrect_password', 'Wrong' ) );

		$this->assertContains( 'wpclp_attempts_left', $errors->get_error_codes() );
		$this->assertSame( 'message', $errors->get_error_data( 'wpclp_attempts_left' ) );
		$this->assertStringContainsString( '2 attempts left', implode( ' ', $errors->get_error_messages() ) );
	}

	public function test_singular_attempt_message() {
		$guard = $this->guard();
		$this->fail_logins( $guard, 2 );
		$errors = $guard->login_errors( new WP_Error() );
		$this->assertStringContainsString( '1 attempt left before', implode( ' ', $errors->get_error_messages() ) );
	}

	public function test_locked_visitor_sees_the_lockout_notice_on_the_form() {
		$guard = $this->guard();
		$this->fail_logins( $guard, 3 );

		$errors = $guard->login_errors( new WP_Error() );
		$this->assertSame( array( LoginGuard::ERROR_LOCKED ), $errors->get_error_codes() );

		// Not added twice when authenticate already returned it.
		$errors = $guard->login_errors( new WP_Error( LoginGuard::ERROR_LOCKED, 'x' ) );
		$this->assertCount( 1, $errors->get_error_messages() );
	}

	public function test_lockout_message_rounds_up_to_minutes() {
		$this->assertStringContainsString( 'try again in 1 minute.', LoginGuard::lockout_message( 5 ) );
		$this->assertStringContainsString( 'try again in 2 minutes.', LoginGuard::lockout_message( 61 ) );
		$this->assertStringContainsString( 'try again in 20 minutes.', LoginGuard::lockout_message( 1200 ) );
	}

	public function test_client_ip_honours_the_proxy_setting_and_filter() {
		$_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.20';

		$this->assertSame( '203.0.113.5', $this->guard()->client_ip() );
		$this->assertSame( '203.0.113.5', $this->guard( array( 'ip_source' => 'HTTP_CF_CONNECTING_IP' ) )->client_ip(), 'Header ignored: no trusted proxies.' );
		$this->assertSame(
			'198.51.100.20',
			$this->guard(
				array(
					'ip_source'       => 'HTTP_CF_CONNECTING_IP',
					'trusted_proxies' => array( '203.0.113.0/24' ),
				)
			)->client_ip()
		);

		$GLOBALS['wpclp_test_filters']['wpclp_client_ip'] = function () {
			return 'not-an-ip';
		};
		$this->assertSame( '', $this->guard()->client_ip() );
	}
}

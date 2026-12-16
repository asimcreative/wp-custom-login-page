<?php
/**
 * Attempt limiter tests.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage\Tests\Unit;

use AsimSaleem\CustomLoginPage\Limiter;
use AsimSaleem\CustomLoginPage\Settings;
use AsimSaleem\CustomLoginPage\Tests\Support\ArrayStore;
use AsimSaleem\CustomLoginPage\Tests\Support\FakeClock;
use PHPUnit\Framework\TestCase;

final class LimiterTest extends TestCase {

	const IP = '203.0.113.5';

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
		$this->clock = new FakeClock();
		$this->store = new ArrayStore( $this->clock );
	}

	private function limiter( array $overrides = array() ) {
		$settings = array_merge(
			Settings::defaults(),
			array(
				'max_attempts'    => 3,
				'window_minutes'  => 10,
				'lockout_minutes' => 30,
			),
			$overrides
		);
		return new Limiter( $this->store, $settings, $this->clock );
	}

	public function test_counts_down_and_locks_on_the_last_attempt() {
		$limiter = $this->limiter();

		$this->assertSame( 3, $limiter->remaining_attempts( self::IP ) );

		$first = $limiter->record_failure( self::IP );
		$this->assertTrue( $first['counted'] );
		$this->assertSame( 1, $first['attempts'] );
		$this->assertSame( 2, $first['remaining'] );
		$this->assertFalse( $first['locked'] );

		$limiter->record_failure( self::IP );
		$this->assertSame( 1, $limiter->remaining_attempts( self::IP ) );

		$third = $limiter->record_failure( self::IP );
		$this->assertTrue( $third['locked'] );
		$this->assertSame( 0, $third['remaining'] );
		$this->assertSame( $this->clock->now + 1800, $third['locked_until'] );
		$this->assertSame( 1800, $limiter->lockout_remaining( self::IP ) );
		$this->assertSame( 0, $limiter->remaining_attempts( self::IP ) );
	}

	public function test_lockout_ends_after_its_duration() {
		$limiter = $this->limiter();
		for ( $i = 0; $i < 3; $i++ ) {
			$limiter->record_failure( self::IP );
		}

		$this->clock->advance( 1799 );
		$this->assertSame( 1, $limiter->lockout_remaining( self::IP ) );

		$this->clock->advance( 1 );
		$this->assertSame( 0, $limiter->lockout_remaining( self::IP ) );
		$this->assertSame( 3, $limiter->remaining_attempts( self::IP ), 'A fresh start after the lockout.' );
	}

	public function test_failures_reset_when_the_window_passes() {
		$limiter = $this->limiter();
		$limiter->record_failure( self::IP );
		$limiter->record_failure( self::IP );

		$this->clock->advance( 601 );

		$result = $limiter->record_failure( self::IP );
		$this->assertSame( 1, $result['attempts'] );
		$this->assertFalse( $result['locked'] );
	}

	public function test_window_is_measured_from_the_first_failure() {
		$limiter = $this->limiter();
		$limiter->record_failure( self::IP );
		$this->clock->advance( 500 );
		$limiter->record_failure( self::IP );
		$this->clock->advance( 101 );

		// 601 seconds after the first failure the window has passed, even though the second was recent.
		$this->assertSame( 3, $limiter->remaining_attempts( self::IP ) );
	}

	public function test_failure_while_locked_stays_locked_and_does_not_extend() {
		$limiter = $this->limiter();
		for ( $i = 0; $i < 3; $i++ ) {
			$limiter->record_failure( self::IP );
		}
		$this->clock->advance( 100 );

		$result = $limiter->record_failure( self::IP );
		$this->assertTrue( $result['locked'] );
		$this->assertSame( 1700, $limiter->lockout_remaining( self::IP ) );
	}

	public function test_successful_login_clears_failures() {
		$limiter = $this->limiter();
		$limiter->record_failure( self::IP );
		$limiter->record_failure( self::IP );
		$limiter->clear_failures( self::IP );

		$this->assertSame( 3, $limiter->remaining_attempts( self::IP ) );
	}

	public function test_unlock_lifts_a_lockout() {
		$limiter = $this->limiter();
		for ( $i = 0; $i < 3; $i++ ) {
			$limiter->record_failure( self::IP );
		}
		$limiter->unlock( self::IP );

		$this->assertSame( 0, $limiter->lockout_remaining( self::IP ) );
		$this->assertSame( 3, $limiter->remaining_attempts( self::IP ) );
	}

	public function test_addresses_are_counted_separately() {
		$limiter = $this->limiter();
		for ( $i = 0; $i < 3; $i++ ) {
			$limiter->record_failure( self::IP );
		}
		$this->assertSame( 0, $limiter->lockout_remaining( '203.0.113.6' ) );
		$this->assertSame( 3, $limiter->remaining_attempts( '203.0.113.6' ) );
	}

	public function test_ipv6_neighbours_share_a_counter() {
		$limiter = $this->limiter();
		$limiter->record_failure( '2001:db8:5:6::1' );
		$limiter->record_failure( '2001:db8:5:6::2' );
		$result = $limiter->record_failure( '2001:db8:5:6:ffff::3' );

		$this->assertTrue( $result['locked'] );
		$this->assertGreaterThan( 0, $limiter->lockout_remaining( '2001:db8:5:6::abcd' ) );
		$this->assertSame( 0, $limiter->lockout_remaining( '2001:db8:5:7::1' ) );
	}

	public function test_allowlisted_addresses_are_never_counted() {
		$limiter = $this->limiter( array( 'allowlist' => array( '203.0.113.0/24' ) ) );
		for ( $i = 0; $i < 10; $i++ ) {
			$result = $limiter->record_failure( self::IP );
		}
		$this->assertFalse( $result['counted'] );
		$this->assertSame( 0, $limiter->lockout_remaining( self::IP ) );
		$this->assertSame( array(), $this->store->items );
	}

	public function test_disabled_limiter_does_nothing() {
		$limiter = $this->limiter( array( 'limit_enabled' => false ) );
		for ( $i = 0; $i < 10; $i++ ) {
			$limiter->record_failure( self::IP );
		}
		$this->assertSame( 0, $limiter->lockout_remaining( self::IP ) );
		$this->assertSame( array(), $this->store->items );
	}

	public function test_invalid_address_is_ignored() {
		$limiter = $this->limiter();
		$result  = $limiter->record_failure( '' );
		$this->assertFalse( $result['counted'] );
		$this->assertSame( array(), $this->store->items );
		$limiter->unlock( '' );
		$limiter->clear_failures( 'nope' );
		$this->assertSame( array(), $this->store->items );
	}

	public function test_a_limit_of_one_locks_immediately() {
		$result = $this->limiter( array( 'max_attempts' => 1 ) )->record_failure( self::IP );
		$this->assertTrue( $result['locked'] );
	}

	public function test_keys_do_not_contain_the_address() {
		$this->limiter()->record_failure( self::IP );
		foreach ( array_keys( $this->store->items ) as $key ) {
			$this->assertStringNotContainsString( self::IP, $key );
			$this->assertLessThanOrEqual( 172, strlen( $key ), 'Transient names are limited to 172 characters.' );
		}
		$this->assertSame( 32, strlen( Limiter::hash( self::IP ) ) );
	}

	public function test_corrupt_stored_values_are_treated_as_empty() {
		$key                       = Limiter::hash( self::IP );
		$this->store->items['wpclp_l_' . $key] = array(
			'value'   => 'garbage',
			'expires' => $this->clock->now + 100,
		);
		$this->store->items['wpclp_f_' . $key] = array(
			'value'   => array( 'count' => 'x' ),
			'expires' => $this->clock->now + 100,
		);
		$limiter = $this->limiter();
		$this->assertSame( 0, $limiter->lockout_remaining( self::IP ) );
		$this->assertSame( 3, $limiter->remaining_attempts( self::IP ) );
	}
}

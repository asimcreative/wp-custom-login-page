<?php
/**
 * Lockout log tests.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage\Tests\Unit;

use AsimSaleem\CustomLoginPage\LockoutLog;
use PHPUnit\Framework\TestCase;

final class LockoutLogTest extends TestCase {

	public function test_adds_newest_first() {
		$log = LockoutLog::add( array(), '203.0.113.5', 'admin', 100, 1300 );
		$log = LockoutLog::add( $log, '198.51.100.7', 'editor', 200, 1400 );

		$this->assertSame( '198.51.100.7', $log[0]['ip'] );
		$this->assertSame( '203.0.113.5', $log[1]['ip'] );
		$this->assertSame( 'admin', $log[1]['username'] );
	}

	public function test_is_capped() {
		$log = array();
		for ( $i = 0; $i < LockoutLog::MAX_ENTRIES + 10; $i++ ) {
			$log = LockoutLog::add( $log, '10.0.0.' . ( $i % 200 ), 'u', $i, $i + 10 );
		}
		$this->assertCount( LockoutLog::MAX_ENTRIES, $log );
		$this->assertSame( LockoutLog::MAX_ENTRIES + 9, $log[0]['time'] );
	}

	public function test_active_lists_running_lockouts_once_per_address() {
		$log = LockoutLog::add( array(), '203.0.113.5', 'admin', 100, 500 );
		$log = LockoutLog::add( $log, '198.51.100.7', 'admin', 150, 300 );
		$log = LockoutLog::add( $log, '203.0.113.5', 'root', 600, 1600 );

		$active = LockoutLog::active( $log, 400 );
		$this->assertCount( 1, $active );
		$this->assertSame( 'root', $active[0]['username'] );
		$this->assertSame( array(), LockoutLog::active( $log, 2000 ) );
	}

	public function test_end_marks_the_lockout_as_over() {
		$log = LockoutLog::add( array(), '203.0.113.5', 'admin', 100, 1300 );
		$log = LockoutLog::end( $log, '203.0.113.5', 200 );

		$this->assertSame( array(), LockoutLog::active( $log, 200 ) );
		$this->assertCount( 1, $log, 'History is kept.' );
		$this->assertSame( 200, $log[0]['until'] );
	}

	public function test_usernames_are_cleaned() {
		$log = LockoutLog::add( array(), '203.0.113.5', "<script>x</script>\n" . str_repeat( 'a', 100 ), 1, 2 );
		$this->assertStringNotContainsString( '<', $log[0]['username'] );
		$this->assertStringNotContainsString( "\n", $log[0]['username'] );
		$this->assertSame( 60, strlen( $log[0]['username'] ) );
		$this->assertSame( '', LockoutLog::add( array(), '203.0.113.5', array( 'x' ), 1, 2 )[0]['username'] );
	}

	public function test_normalize_drops_junk() {
		$stored = array(
			'junk',
			array( 'ip' => 'not-an-ip', 'time' => 1, 'until' => 2 ),
			array( 'ip' => '203.0.113.5' ),
			array( 'ip' => '203.0.113.5', 'time' => '5', 'until' => '9' ),
		);
		$this->assertSame(
			array(
				array(
					'ip'       => '203.0.113.5',
					'username' => '',
					'time'     => 5,
					'until'    => 9,
				),
			),
			LockoutLog::normalize( $stored )
		);
		$this->assertSame( array(), LockoutLog::normalize( false ) );
	}
}

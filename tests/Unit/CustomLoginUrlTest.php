<?php
/**
 * CustomLoginUrl tests, with small WordPress stand-ins.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage\Tests\Unit;

use AsimSaleem\CustomLoginPage\CustomLoginUrl;
use AsimSaleem\CustomLoginPage\Settings;
use PHPUnit\Framework\TestCase;

final class CustomLoginUrlTest extends TestCase {

	protected function setUp(): void {
		require_once dirname( __DIR__ ) . '/stubs/wp-stubs.php';
		wpclp_test_reset();
		$GLOBALS['wpclp_test_home']                           = 'https://example.com';
		$GLOBALS['wpclp_test_options']['permalink_structure'] = '/%postname%/';
	}

	private function feature( $slug = 'team-door' ) {
		return new CustomLoginUrl( Settings::sanitize( array( 'login_slug' => $slug ) ) );
	}

	public function test_active_only_with_a_slug_on_single_sites() {
		$this->assertFalse( CustomLoginUrl::active( Settings::defaults() ) );
		$this->assertTrue( CustomLoginUrl::active( Settings::sanitize( array( 'login_slug' => 'team-door' ) ) ) );

		$GLOBALS['wpclp_test_multisite'] = true;
		$this->assertFalse( CustomLoginUrl::supported() );
		$this->assertFalse( CustomLoginUrl::active( Settings::sanitize( array( 'login_slug' => 'team-door' ) ) ) );
	}

	public function test_inactive_feature_registers_nothing() {
		( new CustomLoginUrl( Settings::defaults() ) )->register();
		$this->assertSame( array(), $GLOBALS['wpclp_test_hooks'] );
	}

	public function test_login_url_follows_the_permalink_structure() {
		$this->assertSame( 'https://example.com/team-door/', $this->feature()->login_url() );

		$GLOBALS['wpclp_test_options']['permalink_structure'] = '/%year%/%postname%';
		$this->assertSame( 'https://example.com/team-door', $this->feature()->login_url() );

		$GLOBALS['wpclp_test_options']['permalink_structure'] = '';
		$this->assertSame( 'https://example.com/?team-door', $this->feature()->login_url() );
	}

	public function test_login_url_in_a_subdirectory() {
		$GLOBALS['wpclp_test_home'] = 'https://example.com/shop';
		$this->assertSame( 'https://example.com/shop/team-door/', $this->feature()->login_url() );
	}

	public function test_filter_url_rewrites_core_links() {
		$feature = $this->feature();

		$this->assertSame( 'https://example.com/team-door/', $feature->filter_url( 'https://example.com/wp-login.php' ) );
		$this->assertSame(
			'https://example.com/team-door/?action=logout&_wpnonce=abc',
			$feature->filter_url( 'https://example.com/wp-login.php?action=logout&_wpnonce=abc' )
		);
		$this->assertSame( 'https://example.com/wp-admin/', $feature->filter_url( 'https://example.com/wp-admin/' ) );
		$this->assertSame(
			'https://example.com/wp-login.php?action=postpass',
			$feature->filter_url( 'https://example.com/wp-login.php?action=postpass' )
		);
	}

	public function test_filter_url_keeps_https() {
		$GLOBALS['wpclp_test_home'] = 'http://example.com';
		$this->assertSame( 'https://example.com/team-door/', $this->feature()->filter_url( 'https://example.com/wp-login.php' ) );
	}

	public function test_filter_url_is_idempotent() {
		$feature = $this->feature();
		$once    = $feature->filter_url( 'https://example.com/wp-login.php?action=rp&key=k&login=ali' );
		$this->assertSame( $once, $feature->filter_url( $once ) );
	}

	public function test_filter_url_ignores_non_strings() {
		$this->assertNull( $this->feature()->filter_url( null ) );
	}
}

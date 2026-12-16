<?php
/**
 * IP helper tests.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage\Tests\Unit;

use AsimSaleem\CustomLoginPage\Ip;
use PHPUnit\Framework\TestCase;

final class IpTest extends TestCase {

	public function test_validates_addresses() {
		$this->assertTrue( Ip::is_valid( '203.0.113.5' ) );
		$this->assertTrue( Ip::is_valid( '2001:db8::1' ) );
		$this->assertFalse( Ip::is_valid( '203.0.113.256' ) );
		$this->assertFalse( Ip::is_valid( 'localhost' ) );
		$this->assertFalse( Ip::is_valid( null ) );
	}

	public function test_validates_ranges() {
		$this->assertTrue( Ip::is_valid_range( '203.0.113.0/24' ) );
		$this->assertTrue( Ip::is_valid_range( '203.0.113.7' ) );
		$this->assertTrue( Ip::is_valid_range( '2001:db8::/32' ) );
		$this->assertTrue( Ip::is_valid_range( '0.0.0.0/0' ) );
		$this->assertFalse( Ip::is_valid_range( '203.0.113.0/33' ) );
		$this->assertFalse( Ip::is_valid_range( '2001:db8::/129' ) );
		$this->assertFalse( Ip::is_valid_range( '203.0.113.0/' ) );
		$this->assertFalse( Ip::is_valid_range( '203.0.113.0/24/8' ) );
		$this->assertFalse( Ip::is_valid_range( '203.0.113.0/-1' ) );
		$this->assertFalse( Ip::is_valid_range( 'example.com/24' ) );
	}

	/**
	 * @dataProvider range_cases
	 */
	public function test_in_range( $ip, $range, $expected ) {
		$this->assertSame( $expected, Ip::in_range( $ip, $range ) );
	}

	public function range_cases() {
		return array(
			'exact match'              => array( '203.0.113.5', '203.0.113.5', true ),
			'exact mismatch'           => array( '203.0.113.6', '203.0.113.5', false ),
			'inside /24'               => array( '203.0.113.200', '203.0.113.0/24', true ),
			'outside /24'              => array( '203.0.114.1', '203.0.113.0/24', false ),
			'odd prefix inside'        => array( '10.0.0.130', '10.0.0.128/25', true ),
			'odd prefix outside'       => array( '10.0.0.127', '10.0.0.128/25', false ),
			'prefix /0 matches all'    => array( '198.51.100.1', '0.0.0.0/0', true ),
			'ipv6 inside'              => array( '2001:db8:abcd::1', '2001:db8::/32', true ),
			'ipv6 outside'             => array( '2001:db9::1', '2001:db8::/32', false ),
			'ipv6 exact (compressed)'  => array( '2001:0db8:0000:0000:0000:0000:0000:0001', '2001:db8::1', true ),
			'ipv4 never matches ipv6'  => array( '203.0.113.5', '::/0', false ),
			'invalid ip'               => array( 'nope', '0.0.0.0/0', false ),
			'invalid range'            => array( '203.0.113.5', '203.0.113.0/40', false ),
		);
	}

	public function test_matches_any() {
		$list = array( '198.51.100.0/24', '2001:db8::/48' );
		$this->assertTrue( Ip::matches_any( '198.51.100.20', $list ) );
		$this->assertTrue( Ip::matches_any( '2001:db8:0:1::5', $list ) );
		$this->assertFalse( Ip::matches_any( '203.0.113.1', $list ) );
		$this->assertFalse( Ip::matches_any( '203.0.113.1', array() ) );
	}

	public function test_resolve_uses_remote_addr_by_default() {
		$server = array(
			'REMOTE_ADDR'          => '203.0.113.5',
			'HTTP_X_FORWARDED_FOR' => '198.51.100.9',
		);
		$this->assertSame( '203.0.113.5', Ip::resolve( $server ) );
		$this->assertSame( '203.0.113.5', Ip::resolve( $server, 'REMOTE_ADDR' ) );
	}

	public function test_resolve_reads_the_chosen_proxy_header() {
		$server = array(
			'REMOTE_ADDR'           => '172.16.0.1',
			'HTTP_CF_CONNECTING_IP' => '198.51.100.9',
			'HTTP_X_FORWARDED_FOR'  => 'unknown, 198.51.100.10:8080, 172.16.0.1',
			'HTTP_X_REAL_IP'        => '[2001:db8::7]:443',
		);
		$this->assertSame( '198.51.100.9', Ip::resolve( $server, 'HTTP_CF_CONNECTING_IP' ) );
		$this->assertSame( '198.51.100.10', Ip::resolve( $server, 'HTTP_X_FORWARDED_FOR' ) );
		$this->assertSame( '2001:db8::7', Ip::resolve( $server, 'HTTP_X_REAL_IP' ) );
	}

	public function test_resolve_falls_back_when_the_header_is_missing_or_junk() {
		$this->assertSame( '172.16.0.1', Ip::resolve( array( 'REMOTE_ADDR' => '172.16.0.1' ), 'HTTP_X_REAL_IP' ) );
		$this->assertSame(
			'172.16.0.1',
			Ip::resolve(
				array(
					'REMOTE_ADDR'    => '172.16.0.1',
					'HTTP_X_REAL_IP' => '<script>',
				),
				'HTTP_X_REAL_IP'
			)
		);
		$this->assertSame( '', Ip::resolve( array() ) );
		$this->assertSame( '', Ip::resolve( array( 'REMOTE_ADDR' => 'garbage' ) ) );
	}

	public function test_bucket_groups_ipv6_by_64() {
		$this->assertSame( '203.0.113.5', Ip::bucket( '203.0.113.5' ) );
		$this->assertSame( '2001:db8:1:2::/64', Ip::bucket( '2001:db8:1:2:aaaa:bbbb:cccc:dddd' ) );
		$this->assertSame( Ip::bucket( '2001:db8:1:2::1' ), Ip::bucket( '2001:db8:1:2:ffff::9' ) );
		$this->assertNotSame( Ip::bucket( '2001:db8:1:2::1' ), Ip::bucket( '2001:db8:1:3::1' ) );
		$this->assertSame( '', Ip::bucket( 'nope' ) );
	}
}

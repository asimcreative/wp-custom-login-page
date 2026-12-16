<?php
/**
 * Settings sanitizer tests.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage\Tests\Unit;

use AsimSaleem\CustomLoginPage\Settings;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase {

	public function test_non_array_input_returns_defaults() {
		$this->assertSame( Settings::defaults(), Settings::sanitize( null ) );
		$this->assertSame( Settings::defaults(), Settings::from_storage( 'x' ) );
		$this->assertSame( Settings::defaults(), Settings::from_storage( false ) );
	}

	public function test_defaults_are_safe() {
		$defaults = Settings::defaults();
		$this->assertSame( '', $defaults['login_slug'], 'The custom login URL must be opt-in.' );
		$this->assertTrue( $defaults['limit_enabled'] );
		$this->assertSame( 5, $defaults['max_attempts'] );
		$this->assertSame( 'REMOTE_ADDR', $defaults['ip_source'] );
		$this->assertSame( array(), $defaults['trusted_proxies'] );
		$this->assertTrue( $defaults['generic_errors'] );
	}

	public function test_defaults_survive_a_round_trip() {
		$this->assertSame( Settings::defaults(), Settings::from_storage( Settings::defaults() ) );
	}

	public function test_from_storage_fills_missing_keys_with_defaults() {
		$settings = Settings::from_storage( array( 'button_color' => '#008000' ) );
		$this->assertSame( '#008000', $settings['button_color'] );
		$this->assertTrue( $settings['limit_enabled'] );
		$this->assertTrue( $settings['hide_wp_admin'] );
	}

	public function test_missing_checkboxes_are_false_in_form_input() {
		$clean = Settings::sanitize( array() );
		$this->assertFalse( $clean['limit_enabled'] );
		$this->assertFalse( $clean['generic_errors'] );
		$this->assertFalse( $clean['hide_language_switcher'] );
	}

	/**
	 * @dataProvider color_cases
	 */
	public function test_color( $raw, $expected ) {
		$this->assertSame( $expected, Settings::color( $raw ) );
	}

	public function color_cases() {
		return array(
			'six digits'          => array( '#01411C', '#01411c' ),
			'three digits'        => array( '#0a3', '#00aa33' ),
			'spaces'              => array( '  #ffffff ', '#ffffff' ),
			'empty keeps default' => array( '', '' ),
			'no hash'             => array( 'ffffff', '' ),
			'named colour'        => array( 'red', '' ),
			'css injection'       => array( '#fff;}body{display:none', '' ),
			'eight digits'        => array( '#ffffff80', '' ),
			'not a string'        => array( 123, '' ),
		);
	}

	/**
	 * @dataProvider url_cases
	 */
	public function test_url( $raw, $expected ) {
		$this->assertSame( $expected, Settings::url( $raw ) );
	}

	public function url_cases() {
		return array(
			'https'             => array( 'https://example.com/', 'https://example.com/' ),
			'http'              => array( 'http://example.com/shop', 'http://example.com/shop' ),
			'root relative'     => array( '/contact/', '/contact/' ),
			'root'              => array( '/', '/' ),
			'protocol relative' => array( '//evil.example', '' ),
			'javascript'        => array( 'javascript:alert(1)', '' ),
			'data'              => array( 'data:text/html,hi', '' ),
			'quotes'            => array( 'https://example.com/"onmouseover="x', '' ),
			'spaces'            => array( 'https://example.com/a b', '' ),
			'empty'             => array( '', '' ),
		);
	}

	public function test_text_strips_tags_and_whitespace() {
		$this->assertSame( 'Ali Traders', Settings::text( " <b>Ali</b>\n  Traders " ) );
		$this->assertSame( 200, mb_strlen( Settings::text( str_repeat( 'ب', 300 ) ) ) );
		$this->assertSame( '', Settings::text( array( 'x' ) ) );
	}

	public function test_numbers_are_clamped() {
		$clean = Settings::sanitize(
			array(
				'logo_width'      => '5',
				'logo_height'     => '9999',
				'form_radius'     => '-4',
				'max_attempts'    => '0',
				'window_minutes'  => '100000',
				'lockout_minutes' => 'abc',
				'logo_id'         => '-3',
			)
		);
		$this->assertSame( Settings::LOGO_MIN, $clean['logo_width'] );
		$this->assertSame( Settings::LOGO_MAX, $clean['logo_height'] );
		$this->assertSame( 0, $clean['form_radius'] );
		$this->assertSame( 1, $clean['max_attempts'] );
		$this->assertSame( Settings::WINDOW_MAX, $clean['window_minutes'] );
		$this->assertSame( 20, $clean['lockout_minutes'] );
		$this->assertSame( 0, $clean['logo_id'] );
	}

	public function test_choices_fall_back_to_defaults() {
		$clean = Settings::sanitize(
			array(
				'background_size' => 'contain',
				'ip_source'       => 'HTTP_CF_CONNECTING_IP',
			)
		);
		$this->assertSame( 'contain', $clean['background_size'] );
		$this->assertSame( 'HTTP_CF_CONNECTING_IP', $clean['ip_source'] );

		$clean = Settings::sanitize(
			array(
				'background_size' => 'stretch',
				'ip_source'       => 'HTTP_X_ANYTHING',
			)
		);
		$this->assertSame( 'cover', $clean['background_size'] );
		$this->assertSame( 'REMOTE_ADDR', $clean['ip_source'] );
	}

	public function test_login_slug_is_normalised_or_dropped() {
		$this->assertSame( 'team-door', Settings::sanitize( array( 'login_slug' => ' Team Door ' ) )['login_slug'] );
		$this->assertSame( '', Settings::sanitize( array( 'login_slug' => 'wp-admin' ) )['login_slug'] );
		$this->assertTrue( Settings::has_custom_login_url( Settings::sanitize( array( 'login_slug' => 'team-door' ) ) ) );
		$this->assertFalse( Settings::has_custom_login_url( Settings::defaults() ) );
	}

	public function test_allowlist_from_textarea() {
		$clean = Settings::sanitize(
			array(
				'allowlist' => "203.0.113.10\n\n198.51.100.0/24, 2001:DB8::/32\nnot-an-ip\n203.0.113.10\n10.0.0.0/99",
			)
		);
		$this->assertSame( array( '203.0.113.10', '198.51.100.0/24', '2001:db8::/32' ), $clean['allowlist'] );
	}

	public function test_trusted_proxies_from_textarea() {
		$clean = Settings::sanitize( array( 'trusted_proxies' => "10.0.0.0/8\nnope\n2001:DB8::/32" ) );
		$this->assertSame( array( '10.0.0.0/8', '2001:db8::/32' ), $clean['trusted_proxies'] );
		$this->assertSame( array(), Settings::sanitize( array() )['trusted_proxies'] );
	}

	public function test_allowlist_is_capped() {
		$ips = array();
		for ( $i = 0; $i < 150; $i++ ) {
			$ips[] = '10.0.' . intdiv( $i, 250 ) . '.' . ( $i % 250 );
		}
		$this->assertCount( Settings::ALLOWLIST_MAX, Settings::allowlist( $ips ) );
		$this->assertSame( array(), Settings::allowlist( 42 ) );
	}

	public function test_custom_css_is_cleaned() {
		$clean = Settings::sanitize( array( 'custom_css' => "body{color:red}</style><script>alert(1)</script>" ) );
		$this->assertStringNotContainsString( '<', $clean['custom_css'] );
	}

	public function test_full_form_round_trip() {
		$input = array(
			'logo_id'                => '12',
			'logo_width'             => '120',
			'logo_height'            => '60',
			'logo_url'               => 'https://example.com/',
			'logo_title'             => 'Karachi Traders',
			'background_color'       => '#F5F5F4',
			'background_image_id'    => '7',
			'background_size'        => 'repeat',
			'form_background'        => '#ffffff',
			'form_text_color'        => '#1c1917',
			'link_color'             => '#01411c',
			'button_color'           => '#01411c',
			'button_text_color'      => '#fff',
			'form_radius'            => '8',
			'custom_css'             => '.login form { box-shadow: none; }',
			'hide_language_switcher' => '1',
			'hide_back_link'         => '1',
			'generic_errors'         => '1',
			'login_slug'             => 'team-door',
			'hide_wp_admin'          => '1',
			'limit_enabled'          => '1',
			'max_attempts'           => '3',
			'window_minutes'         => '10',
			'lockout_minutes'        => '60',
			'ip_source'              => 'HTTP_X_FORWARDED_FOR',
			'allowlist'              => '203.0.113.10',
		);
		$clean = Settings::sanitize( $input );

		$this->assertSame( 12, $clean['logo_id'] );
		$this->assertSame( '#f5f5f4', $clean['background_color'] );
		$this->assertSame( '#ffffff', $clean['button_text_color'] );
		$this->assertSame( 'repeat', $clean['background_size'] );
		$this->assertTrue( $clean['hide_back_link'] );
		$this->assertSame( 3, $clean['max_attempts'] );
		$this->assertSame( array( '203.0.113.10' ), $clean['allowlist'] );

		// Sanitizing a clean array changes nothing.
		$this->assertSame( $clean, Settings::sanitize( $clean ) );
		$this->assertSame( array_keys( Settings::defaults() ), array_keys( $clean ) );
	}
}

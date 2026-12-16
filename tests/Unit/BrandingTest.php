<?php
/**
 * Branding tests, with small WordPress stand-ins.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage\Tests\Unit;

use AsimSaleem\CustomLoginPage\Branding;
use AsimSaleem\CustomLoginPage\Settings;
use PHPUnit\Framework\TestCase;

final class BrandingTest extends TestCase {

	protected function setUp(): void {
		require_once dirname( __DIR__ ) . '/stubs/wp-stubs.php';
		wpclp_test_reset();
		$GLOBALS['wpclp_test_home'] = 'https://example.com';
	}

	private function branding( array $input = array() ) {
		return new Branding( array_merge( Settings::defaults(), $input ) );
	}

	public function test_logo_links_home_instead_of_wordpress_org() {
		$this->assertSame( 'https://example.com/', $this->branding()->header_url( 'https://wordpress.org/' ) );
	}

	public function test_logo_link_can_be_absolute_or_site_relative() {
		$this->assertSame( 'https://shop.example.com/', $this->branding( array( 'logo_url' => 'https://shop.example.com/' ) )->header_url() );
		$this->assertSame( 'https://example.com/contact/', $this->branding( array( 'logo_url' => '/contact/' ) )->header_url() );
	}

	public function test_logo_text_falls_back_to_the_site_name() {
		$this->assertSame( 'Karachi Traders', $this->branding()->header_text( 'Powered by WordPress' ) );
		$this->assertSame( 'Back to the shop', $this->branding( array( 'logo_title' => 'Back to the shop' ) )->header_text() );
	}

	public function test_body_class_marks_a_custom_logo() {
		$this->assertSame( array( 'login', 'wpclp' ), $this->branding()->body_class( array( 'login' ) ) );
		$this->assertSame( array( 'login', 'wpclp', 'wpclp-has-logo' ), $this->branding( array( 'logo_id' => 42 ) )->body_class( array( 'login' ) ) );
	}

	public function test_missing_attachment_means_no_logo() {
		$this->assertSame( '', Branding::image_url( 0 ) );
		$this->assertSame( '', Branding::image_url( 7 ) );
		$this->assertNotContains( 'wpclp-has-logo', $this->branding( array( 'logo_id' => 7 ) )->body_class( array() ) );
	}

	public function test_language_switcher_filter_only_when_hidden() {
		$this->branding()->register();
		$this->assertNotContains( 'login_display_language_dropdown', array_column( $GLOBALS['wpclp_test_hooks'], 0 ) );

		wpclp_test_reset();
		$this->branding( array( 'hide_language_switcher' => true ) )->register();
		$this->assertContains( 'login_display_language_dropdown', array_column( $GLOBALS['wpclp_test_hooks'], 0 ) );
	}
}

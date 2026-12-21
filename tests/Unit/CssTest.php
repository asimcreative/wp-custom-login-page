<?php
/**
 * CSS builder tests.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage\Tests\Unit;

use AsimSaleem\CustomLoginPage\Css;
use AsimSaleem\CustomLoginPage\Settings;
use PHPUnit\Framework\TestCase;

final class CssTest extends TestCase {

	public function test_defaults_print_nothing() {
		$this->assertSame( array(), Css::variables( Settings::defaults() ) );
		$this->assertSame( '', Css::inline( Settings::defaults() ) );
	}

	public function test_only_changed_colours_become_variables() {
		$settings                 = Settings::defaults();
		$settings['button_color'] = '#01411c';
		$settings['link_color']   = '#0a3';

		$vars = Css::variables( $settings );

		$this->assertSame( '#01411c', $vars['--wpclp-button'] );
		$this->assertSame( '#00aa33', $vars['--wpclp-link'] );
		$this->assertSame( 'color-mix(in srgb, #01411c 85%, #000)', $vars['--wpclp-button-hover'] );
		$this->assertArrayNotHasKey( '--wpclp-bg', $vars );
		$this->assertArrayNotHasKey( '--wpclp-logo', $vars );
	}

	public function test_invalid_colours_are_ignored() {
		$settings                     = Settings::defaults();
		$settings['background_color'] = 'red;}body{display:none';
		$this->assertSame( array(), Css::variables( $settings ) );
	}

	public function test_logo_variables_need_a_logo_url() {
		$settings                = Settings::defaults();
		$settings['logo_width']  = 200;
		$settings['logo_height'] = 80;

		$this->assertArrayNotHasKey( '--wpclp-logo-w', Css::variables( $settings ) );

		$vars = Css::variables( $settings, 'https://example.com/wp-content/uploads/logo.png' );
		$this->assertSame( 'url("https://example.com/wp-content/uploads/logo.png")', $vars['--wpclp-logo'] );
		$this->assertSame( '200px', $vars['--wpclp-logo-w'] );
		$this->assertSame( '80px', $vars['--wpclp-logo-h'] );
	}

	/**
	 * @dataProvider background_cases
	 */
	public function test_background_modes( $mode, $size, $repeat ) {
		$settings                    = Settings::defaults();
		$settings['background_size'] = $mode;

		$vars = Css::variables( $settings, '', '/wp-content/uploads/bg.jpg' );

		$this->assertSame( 'url("/wp-content/uploads/bg.jpg")', $vars['--wpclp-bg-image'] );
		$this->assertSame( $size, $vars['--wpclp-bg-size'] );
		$this->assertSame( $repeat, $vars['--wpclp-bg-repeat'] );
	}

	public function background_cases() {
		return array(
			'cover'   => array( 'cover', 'cover', 'no-repeat' ),
			'contain' => array( 'contain', 'contain', 'no-repeat' ),
			'repeat'  => array( 'repeat', 'auto', 'repeat' ),
			'unknown' => array( 'stretch', 'cover', 'no-repeat' ),
		);
	}

	public function test_radius() {
		$settings                = Settings::defaults();
		$settings['form_radius'] = 12;
		$this->assertSame( '12px', Css::variables( $settings )['--wpclp-radius'] );
	}

	/**
	 * @dataProvider css_url_cases
	 */
	public function test_css_url( $raw, $expected ) {
		$this->assertSame( $expected, Css::css_url( $raw ) );
	}

	public function css_url_cases() {
		return array(
			'https'           => array( 'https://example.com/a.png', 'url("https://example.com/a.png")' ),
			'relative'        => array( '/wp-content/a.png', 'url("/wp-content/a.png")' ),
			'quote escaped'   => array( 'https://example.com/a".png', 'url("https://example.com/a\".png")' ),
			'backslash'       => array( 'https://example.com/a\\b.png', 'url("https://example.com/a\\\\b.png")' ),
			'newline removed' => array( "https://example.com/a\n}.png", 'url("https://example.com/a}.png")' ),
			'tag removed'     => array( 'https://example.com/</style>.png', 'url("https://example.com//style.png")' ),
			'javascript'      => array( 'javascript:alert(1)', '' ),
			'data uri'        => array( 'data:image/png;base64,AAA', '' ),
			'protocol rel.'   => array( '//example.com/a.png', '' ),
			'empty'           => array( '', '' ),
			'not a string'    => array( null, '' ),
		);
	}

	public function test_root_rule() {
		$this->assertSame( '', Css::root_rule( array() ) );
		$this->assertSame(
			":root {\n\t--wpclp-bg: #ffffff;\n\t--wpclp-link: #000000;\n}",
			Css::root_rule(
				array(
					'--wpclp-bg'   => '#ffffff',
					'--wpclp-link' => '#000000',
				)
			)
		);
	}

	public function test_inline_combines_variables_toggles_and_custom_css() {
		$settings                     = Settings::defaults();
		$settings['background_color'] = '#f5f5f4';
		$settings['hide_back_link']   = true;
		$settings['custom_css']       = '.login form { box-shadow: none; }';

		$css = Css::inline( $settings );

		$this->assertStringStartsWith( ":root {\n\t--wpclp-bg: #f5f5f4;\n}", $css );
		$this->assertStringContainsString( '.login #backtoblog { display: none; }', $css );
		$this->assertStringEndsWith( "/* Custom CSS */\n.login form { box-shadow: none; }", $css );
	}

	public function test_custom_css_cannot_close_the_style_element() {
		$css = Css::sanitize_custom_css( "a{color:red}</style><script>alert(1)</script>\r\nb{}" );
		$this->assertStringNotContainsString( '<', $css );
		$this->assertStringNotContainsString( "\r", $css );
		$this->assertStringContainsString( 'a{color:red}', $css );
		$this->assertStringContainsString( "\nb{}", $css );
	}

	public function test_custom_css_keeps_child_combinators() {
		$this->assertSame( '#login > h1 a { outline: 0; }', Css::sanitize_custom_css( '#login > h1 a { outline: 0; }' ) );
	}

	public function test_custom_css_keeps_valid_modern_css() {
		$css = "html { scroll-behavior: smooth; overscroll-behavior: none; }\n@media (400px <= width < 900px) { .login { margin: 0; } }";
		$this->assertSame( $css, Css::sanitize_custom_css( $css ) );
	}

	public function test_custom_css_cannot_be_reassembled_from_removed_parts() {
		$this->assertStringNotContainsString( '</', Css::sanitize_custom_css( 'a{}<-moz-binding:/style><script>' ) );
		$this->assertStringNotContainsString( '</', Css::sanitize_custom_css( 'a{}<</style>' ) );
		$this->assertStringNotContainsString( 'javascript:', Css::sanitize_custom_css( 'a{background:url(java<script:alert(1))}' ) );
		$this->assertStringNotContainsString( 'expression(', Css::sanitize_custom_css( 'a{width:expresexpression(sion(1)}' ) );
	}

	public function test_custom_css_drops_script_vectors() {
		$css = Css::sanitize_custom_css( 'a{width:expression(alert(1));background:url(javascript:alert(1));behavior: url(x.htc);-moz-binding: url(x)}' );
		$this->assertStringNotContainsStringIgnoringCase( 'expression(', $css );
		$this->assertStringNotContainsStringIgnoringCase( 'javascript:', $css );
		$this->assertStringNotContainsStringIgnoringCase( 'behavior:', $css );
		$this->assertStringNotContainsStringIgnoringCase( '-moz-binding:', $css );
	}

	public function test_custom_css_is_capped_without_breaking_characters() {
		$css = Css::sanitize_custom_css( str_repeat( 'ب', Settings::CSS_MAX_LENGTH ) );
		$this->assertLessThanOrEqual( Settings::CSS_MAX_LENGTH, strlen( $css ) );
		$this->assertTrue( mb_check_encoding( $css, 'UTF-8' ) );
		$this->assertSame( '', Css::sanitize_custom_css( array() ) );
	}
}

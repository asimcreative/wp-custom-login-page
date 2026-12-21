<?php
/**
 * Custom login URL rule tests.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage\Tests\Unit;

use AsimSaleem\CustomLoginPage\LoginUrl;
use PHPUnit\Framework\TestCase;

final class LoginUrlTest extends TestCase {

	/**
	 * @dataProvider slug_cases
	 */
	public function test_sanitize_slug( $raw, $expected ) {
		$this->assertSame( $expected, LoginUrl::sanitize_slug( $raw ) );
	}

	public function slug_cases() {
		return array(
			'plain'                 => array( 'team-door', 'team-door' ),
			'uppercase and spaces'  => array( '  My Secret Door ', 'my-secret-door' ),
			'slashes trimmed'       => array( '/office-login/', 'office-login' ),
			'dots become dashes'    => array( 'staff.portal', 'staff-portal' ),
			'junk removed'          => array( 'a<b>c"d\'e', 'abcde' ),
			'doubled dashes'        => array( 'a---b--c', 'a-b-c' ),
			'urdu letters dropped'  => array( 'داخلہ-door', 'door' ),
			'underscores kept'      => array( 'my_login_2026', 'my_login_2026' ),
			'too short'             => array( 'ab', '' ),
			'too long'              => array( str_repeat( 'a', 51 ), '' ),
			'reserved login'        => array( 'login', '' ),
			'reserved wp-admin'     => array( 'WP-Admin', '' ),
			'reserved wp-login.php' => array( 'wp-login.php', '' ),
			'empty'                 => array( '', '' ),
			'not a string'          => array( array( 'x' ), '' ),
		);
	}

	public function test_slug_problem_explains_rejections() {
		$this->assertSame( '', LoginUrl::slug_problem( '' ) );
		$this->assertSame( '', LoginUrl::slug_problem( 'team-door' ) );
		$this->assertSame( 'too_short', LoginUrl::slug_problem( 'ab' ) );
		$this->assertSame( 'too_short', LoginUrl::slug_problem( '!!a!!' ) );
		$this->assertSame( 'too_long', LoginUrl::slug_problem( str_repeat( 'x', 60 ) ) );
		$this->assertSame( 'reserved', LoginUrl::slug_problem( 'dashboard' ) );
	}

	public function test_request_path() {
		$this->assertSame( '/team-door', LoginUrl::request_path( '/team-door/?x=1#top' ) );
		$this->assertSame( '/', LoginUrl::request_path( '/' ) );
		$this->assertSame( '/', LoginUrl::request_path( '' ) );
		$this->assertSame( '/blog/team-door', LoginUrl::request_path( '//blog//Team-Door/' ) );
		$this->assertSame( '/team-door', LoginUrl::request_path( '/team%2ddoor' ) );
		$this->assertSame( '/wp-login.php', LoginUrl::request_path( 'https://example.com/wp-login.php?action=lostpassword' ) );
	}

	/**
	 * @dataProvider custom_request_cases
	 */
	public function test_is_custom_login_request( $uri, $home_path, $query, $expected ) {
		$this->assertSame( $expected, LoginUrl::is_custom_login_request( $uri, $home_path, 'team-door', $query ) );
	}

	public function custom_request_cases() {
		return array(
			'pretty'                   => array( '/team-door/', '', array(), true ),
			'pretty no slash'          => array( '/team-door', '', array(), true ),
			'pretty with query'        => array( '/team-door/?action=lostpassword', '', array( 'action' => 'lostpassword' ), true ),
			'case insensitive'         => array( '/Team-Door/', '', array(), true ),
			'subdirectory install'     => array( '/blog/team-door/', '/blog', array(), true ),
			'subdirectory wrong place' => array( '/team-door/', '/blog', array(), false ),
			'plain permalinks'         => array( '/?team-door', '', array( 'team-door' => '' ), true ),
			'plain via index.php'      => array( '/index.php?team-door', '', array( 'team-door' => '' ), true ),
			'plain in subdirectory'    => array( '/blog/?team-door', '/blog/', array( 'team-door' => '' ), true ),
			'query with a value'       => array( '/?team-door=1', '', array( 'team-door' => '1' ), false ),
			'query on another page'    => array( '/about/?team-door', '', array( 'team-door' => '' ), false ),
			'longer path'              => array( '/team-door/extra', '', array(), false ),
			'prefix only'              => array( '/team-doorway', '', array(), false ),
			'home page'                => array( '/', '', array(), false ),
		);
	}

	public function test_empty_slug_never_matches() {
		$this->assertFalse( LoginUrl::is_custom_login_request( '/', '', '', array( '' => '' ) ) );
	}

	public function test_blocked_file() {
		$this->assertSame( 'wp-login.php', LoginUrl::blocked_file( '/wp-login.php' ) );
		$this->assertSame( 'wp-login.php', LoginUrl::blocked_file( '/blog/WP-LOGIN.PHP?action=register' ) );
		$this->assertSame( 'wp-register.php', LoginUrl::blocked_file( '/wp-register.php' ) );
		$this->assertSame( 'wp-signup.php', LoginUrl::blocked_file( '/wp-signup.php', false ) );
		$this->assertSame( '', LoginUrl::blocked_file( '/wp-signup.php', true ) );
		$this->assertSame( '', LoginUrl::blocked_file( '/wp-activate.php?key=x', true ) );
		$this->assertSame( '', LoginUrl::blocked_file( '/wp-admin/' ) );
		$this->assertSame( '', LoginUrl::blocked_file( '/my-wp-login.php-guide/' ) );
	}

	public function test_blocked_file_catches_path_info_after_the_file() {
		$this->assertSame( 'wp-login.php', LoginUrl::blocked_file( '/wp-login.php/x' ) );
		$this->assertSame( 'wp-login.php', LoginUrl::blocked_file( '/blog/wp-login.php/x/?action=lostpassword' ) );
		$this->assertSame( 'wp-register.php', LoginUrl::blocked_file( '/wp-register.php/a/b' ) );
		$this->assertSame( 'wp-login.php', LoginUrl::blocked_file( '/wp-login.php%2Fx' ) );
		$this->assertSame( '', LoginUrl::blocked_file( '/wp-signup.php/x', true ) );
	}

	public function test_direct_access_allowed_only_for_protected_posts() {
		$this->assertTrue( LoginUrl::direct_access_allowed( array( 'action' => 'postpass' ) ) );
		$this->assertFalse( LoginUrl::direct_access_allowed( array( 'action' => 'lostpassword' ) ) );
		$this->assertFalse( LoginUrl::direct_access_allowed( array() ) );
	}

	public function test_direct_access_is_refused_when_wp_login_would_run_another_action() {
		$postpass = array( 'action' => 'postpass' );

		$this->assertTrue( LoginUrl::direct_access_allowed( $postpass, array( 'post_password' => 'secret' ) ) );
		$this->assertFalse( LoginUrl::direct_access_allowed( $postpass, array( 'action' => 'login' ) ) );
		$this->assertFalse( LoginUrl::direct_access_allowed( $postpass + array( 'key' => 'x' ) ) );
		$this->assertFalse( LoginUrl::direct_access_allowed( $postpass + array( 'checkemail' => 'confirm' ) ) );
	}

	public function test_build() {
		$this->assertSame( 'https://example.com/team-door/', LoginUrl::build( 'https://example.com/', 'team-door' ) );
		$this->assertSame( 'https://example.com/team-door', LoginUrl::build( 'https://example.com', 'team-door', true, false ) );
		$this->assertSame( 'https://example.com/blog/?team-door', LoginUrl::build( 'https://example.com/blog/', 'team-door', false ) );
	}

	/**
	 * @dataProvider rewrite_cases
	 */
	public function test_rewrite( $url, $login_url, $expected ) {
		$this->assertSame( $expected, LoginUrl::rewrite( $url, $login_url ) );
	}

	public function rewrite_cases() {
		$pretty = 'https://example.com/team-door/';
		$plain  = 'https://example.com/?team-door';

		return array(
			'bare'                  => array( 'https://example.com/wp-login.php', $pretty, $pretty ),
			'with query'            => array( 'https://example.com/wp-login.php?action=lostpassword', $pretty, $pretty . '?action=lostpassword' ),
			'plain permalinks'      => array( 'https://example.com/wp-login.php?action=rp&key=abc&login=ali', $plain, $plain . '&action=rp&key=abc&login=ali' ),
			'fragment kept'         => array( 'https://example.com/wp-login.php?checkemail=confirm#login', $pretty, $pretty . '?checkemail=confirm#login' ),
			'relative url'          => array( '/wp-login.php?loggedout=true', $pretty, $pretty . '?loggedout=true' ),
			'host is case blind'    => array( 'https://EXAMPLE.com/wp-login.php', $pretty, $pretty ),
			'postpass untouched'    => array( 'https://example.com/wp-login.php?action=postpass', $pretty, 'https://example.com/wp-login.php?action=postpass' ),
			'other host untouched'  => array( 'https://other.example.org/wp-login.php', $pretty, 'https://other.example.org/wp-login.php' ),
			'other file untouched'  => array( 'https://example.com/wp-admin/', $pretty, 'https://example.com/wp-admin/' ),
			'lookalike untouched'   => array( 'https://example.com/guide/?file=wp-login.php', $pretty, 'https://example.com/guide/?file=wp-login.php' ),
			'redirect_to preserved' => array(
				'https://example.com/wp-login.php?redirect_to=https%3A%2F%2Fexample.com%2Fwp-admin%2F&reauth=1',
				$pretty,
				$pretty . '?redirect_to=https%3A%2F%2Fexample.com%2Fwp-admin%2F&reauth=1',
			),
		);
	}
}

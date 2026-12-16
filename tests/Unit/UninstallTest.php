<?php
/**
 * Checks that uninstall.php removes everything the plugin stores.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage\Tests\Unit;

use AsimSaleem\CustomLoginPage\LockoutLog;
use AsimSaleem\CustomLoginPage\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Records the queries uninstall.php runs.
 */
final class FakeWpdb {
	public $options  = 'wp_options';
	public $sitemeta = 'wp_sitemeta';
	public $queries  = array();

	public function esc_like( $text ) {
		return addcslashes( $text, '_%\\' );
	}

	public function prepare( $query, ...$args ) {
		return vsprintf( str_replace( '%s', "'%s'", $query ), $args );
	}

	public function query( $sql ) {
		$this->queries[] = $GLOBALS['wpclp_test_blog'] . ':' . $sql;
		return 0;
	}
}

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class UninstallTest extends TestCase {

	protected function setUp(): void {
		require_once dirname( __DIR__ ) . '/stubs/wp-stubs.php';
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'wp-custom-login-page/wp-custom-login-page.php' );
		}
		wpclp_test_reset();
		$GLOBALS['wpdb'] = new FakeWpdb();
	}

	public function test_single_site_removes_options_and_transients() {
		require dirname( __DIR__, 2 ) . '/uninstall.php';

		$this->assertSame( array( '0:' . Settings::OPTION, '0:' . LockoutLog::OPTION ), $GLOBALS['wpclp_test_deleted'] );
		$this->assertCount( 1, $GLOBALS['wpdb']->queries );
		$this->assertStringContainsString( "LIKE '\\_transient\\_wpclp\\_%'", $GLOBALS['wpdb']->queries[0] );
		$this->assertStringContainsString( "LIKE '\\_transient\\_timeout\\_wpclp\\_%'", $GLOBALS['wpdb']->queries[0] );
		$this->assertStringContainsString( 'DELETE FROM wp_options', $GLOBALS['wpdb']->queries[0] );
	}

	public function test_multisite_cleans_every_site_and_the_network() {
		$GLOBALS['wpclp_test_multisite'] = true;
		require dirname( __DIR__, 2 ) . '/uninstall.php';

		$this->assertSame(
			array(
				'1:' . Settings::OPTION,
				'1:' . LockoutLog::OPTION,
				'2:' . Settings::OPTION,
				'2:' . LockoutLog::OPTION,
			),
			$GLOBALS['wpclp_test_deleted']
		);
		$this->assertCount( 3, $GLOBALS['wpdb']->queries );
		$this->assertStringStartsWith( '0:DELETE FROM wp_sitemeta', $GLOBALS['wpdb']->queries[2] );
		$this->assertStringContainsString( "'\\_site\\_transient\\_wpclp\\_%'", $GLOBALS['wpdb']->queries[2] );
	}

	public function test_option_names_match_the_classes() {
		$source = file_get_contents( dirname( __DIR__, 2 ) . '/uninstall.php' );
		$this->assertStringContainsString( "'" . Settings::OPTION . "'", $source );
		$this->assertStringContainsString( "'" . LockoutLog::OPTION . "'", $source );
	}
}

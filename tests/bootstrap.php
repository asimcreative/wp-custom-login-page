<?php
/**
 * PHPUnit bootstrap.
 *
 * The logic worth testing (settings, CSS output, login URL rules, IP
 * handling and the attempt limiter) lives in classes that do not call
 * WordPress, so the WordPress test suite is not needed. ABSPATH is defined
 * so the "defined( 'ABSPATH' ) || exit;" guard in each class file passes.
 *
 * @package AsimSaleem\CustomLoginPage
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

require dirname( __DIR__ ) . '/vendor/autoload.php';

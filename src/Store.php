<?php
/**
 * Key/value storage with expiry, used by the attempt limiter.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage;

defined( 'ABSPATH' ) || exit;

/**
 * Implemented with transients in WordPress and with an array in tests.
 */
interface Store {

	/**
	 * Read a value.
	 *
	 * @param string $key Key.
	 * @return mixed Value, or null when missing or expired.
	 */
	public function get( $key );

	/**
	 * Write a value.
	 *
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 * @param int    $ttl   Seconds until it expires (at least 1).
	 * @return void
	 */
	public function set( $key, $value, $ttl );

	/**
	 * Remove a value.
	 *
	 * @param string $key Key.
	 * @return void
	 */
	public function delete( $key );
}

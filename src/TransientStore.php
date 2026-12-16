<?php
/**
 * Store backed by transients.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage;

defined( 'ABSPATH' ) || exit;

/**
 * Transients expire on their own and use the object cache when one is
 * installed, so failed attempts never pile up in the options table. On a
 * multisite network the counters are shared by every site (site
 * transients), because an attacker hitting one site hits them all.
 */
final class TransientStore implements Store {

	/**
	 * Read a value.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public function get( $key ) {
		$value = is_multisite() ? get_site_transient( $key ) : get_transient( $key );
		return false === $value ? null : $value;
	}

	/**
	 * Write a value.
	 *
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 * @param int    $ttl   Seconds.
	 * @return void
	 */
	public function set( $key, $value, $ttl ) {
		$ttl = max( 1, (int) $ttl );
		if ( is_multisite() ) {
			set_site_transient( $key, $value, $ttl );
		} else {
			set_transient( $key, $value, $ttl );
		}
	}

	/**
	 * Remove a value.
	 *
	 * @param string $key Key.
	 * @return void
	 */
	public function delete( $key ) {
		if ( is_multisite() ) {
			delete_site_transient( $key );
		} else {
			delete_transient( $key );
		}
	}
}

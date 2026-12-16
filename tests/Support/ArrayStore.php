<?php
/**
 * In-memory Store with expiry for tests.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage\Tests\Support;

use AsimSaleem\CustomLoginPage\Store;

final class ArrayStore implements Store {

	/**
	 * Key => array{value: mixed, expires: int}.
	 *
	 * @var array
	 */
	public $items = array();

	/**
	 * Clock.
	 *
	 * @var FakeClock
	 */
	private $clock;

	public function __construct( FakeClock $clock ) {
		$this->clock = $clock;
	}

	public function get( $key ) {
		if ( ! isset( $this->items[ $key ] ) ) {
			return null;
		}
		if ( $this->items[ $key ]['expires'] <= $this->clock->now ) {
			unset( $this->items[ $key ] );
			return null;
		}
		return $this->items[ $key ]['value'];
	}

	public function set( $key, $value, $ttl ) {
		$this->items[ $key ] = array(
			'value'   => $value,
			'expires' => $this->clock->now + max( 1, (int) $ttl ),
		);
	}

	public function delete( $key ) {
		unset( $this->items[ $key ] );
	}
}

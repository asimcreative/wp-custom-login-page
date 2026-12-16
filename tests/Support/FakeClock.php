<?php
/**
 * Controllable clock for tests.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage\Tests\Support;

final class FakeClock {

	/**
	 * Current Unix time.
	 *
	 * @var int
	 */
	public $now;

	public function __construct( $now = 1797379200 ) {
		$this->now = $now;
	}

	public function __invoke() {
		return $this->now;
	}

	public function advance( $seconds ) {
		$this->now += $seconds;
	}
}

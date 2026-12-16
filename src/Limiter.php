<?php
/**
 * Failed login counter and lockout.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage;

defined( 'ABSPATH' ) || exit;

/**
 * Plain PHP. Counts failed logins per address (IPv6 per /64) inside a
 * window that starts at the first failure; reaching the limit locks the
 * address out for a while. Allowlisted addresses are never counted or
 * locked.
 */
final class Limiter {

	const PREFIX_FAILURES = 'wpclp_f_';
	const PREFIX_LOCK     = 'wpclp_l_';

	/**
	 * Storage.
	 *
	 * @var Store
	 */
	private $store;

	/**
	 * Sanitized settings.
	 *
	 * @var array<string, mixed>
	 */
	private $settings;

	/**
	 * Returns the current Unix time.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Constructor.
	 *
	 * @param Store                $store    Storage.
	 * @param array<string, mixed> $settings Sanitized settings.
	 * @param callable|null        $clock    Returns the current Unix time; defaults to time().
	 */
	public function __construct( Store $store, array $settings, $clock = null ) {
		$this->store    = $store;
		$this->settings = $settings;
		$this->clock    = is_callable( $clock ) ? $clock : 'time';
	}

	/**
	 * Whether limits apply to this address at all.
	 *
	 * @param string $ip Address.
	 * @return bool
	 */
	public function applies_to( $ip ) {
		if ( empty( $this->settings['limit_enabled'] ) || '' === Ip::bucket( $ip ) ) {
			return false;
		}
		$allowlist = isset( $this->settings['allowlist'] ) && is_array( $this->settings['allowlist'] ) ? $this->settings['allowlist'] : array();
		return ! Ip::matches_any( $ip, $allowlist );
	}

	/**
	 * Seconds left on a lockout, 0 when the address may try to log in.
	 *
	 * @param string $ip Address.
	 * @return int
	 */
	public function lockout_remaining( $ip ) {
		if ( ! $this->applies_to( $ip ) ) {
			return 0;
		}
		$lock = $this->store->get( self::PREFIX_LOCK . self::hash( $ip ) );
		if ( ! is_array( $lock ) || ! isset( $lock['until'] ) ) {
			return 0;
		}
		return max( 0, (int) $lock['until'] - $this->now() );
	}

	/**
	 * Attempts left before a lockout.
	 *
	 * @param string $ip Address.
	 * @return int
	 */
	public function remaining_attempts( $ip ) {
		$max = (int) $this->settings['max_attempts'];
		if ( ! $this->applies_to( $ip ) ) {
			return $max;
		}
		if ( $this->lockout_remaining( $ip ) > 0 ) {
			return 0;
		}
		$record = $this->current_failures( $ip );
		return max( 0, $max - $record['count'] );
	}

	/**
	 * Count one failed login.
	 *
	 * @param string $ip Address.
	 * @return array{counted: bool, attempts: int, remaining: int, locked: bool, locked_until: int}
	 */
	public function record_failure( $ip ) {
		$max    = (int) $this->settings['max_attempts'];
		$result = array(
			'counted'      => false,
			'attempts'     => 0,
			'remaining'    => $max,
			'locked'       => false,
			'locked_until' => 0,
		);
		if ( ! $this->applies_to( $ip ) ) {
			return $result;
		}

		$now = $this->now();
		$key = self::hash( $ip );

		$until = $now + $this->lockout_remaining( $ip );
		if ( $until > $now ) {
			// Already locked (for example a request that started before the lock).
			$result['counted']      = true;
			$result['remaining']    = 0;
			$result['locked']       = true;
			$result['locked_until'] = $until;
			return $result;
		}

		$record = $this->current_failures( $ip );
		++$record['count'];

		$result['counted']  = true;
		$result['attempts'] = $record['count'];

		if ( $record['count'] >= $max ) {
			$until = $now + $this->lockout_seconds();
			$this->store->set(
				self::PREFIX_LOCK . $key,
				array(
					'until'    => $until,
					'attempts' => $record['count'],
				),
				$this->lockout_seconds()
			);
			$this->store->delete( self::PREFIX_FAILURES . $key );

			$result['remaining']    = 0;
			$result['locked']       = true;
			$result['locked_until'] = $until;
			return $result;
		}

		$window_left = max( 1, $record['first'] + $this->window_seconds() - $now );
		$this->store->set( self::PREFIX_FAILURES . $key, $record, $window_left );

		$result['remaining'] = $max - $record['count'];
		return $result;
	}

	/**
	 * Forget failed attempts after a successful login. A lockout itself is
	 * not lifted: a locked address cannot reach a successful login anyway.
	 *
	 * @param string $ip Address.
	 * @return void
	 */
	public function clear_failures( $ip ) {
		if ( '' !== Ip::bucket( $ip ) ) {
			$this->store->delete( self::PREFIX_FAILURES . self::hash( $ip ) );
		}
	}

	/**
	 * Lift a lockout and forget its failures (the "Unlock" button).
	 *
	 * @param string $ip Address.
	 * @return void
	 */
	public function unlock( $ip ) {
		if ( '' === Ip::bucket( $ip ) ) {
			return;
		}
		$key = self::hash( $ip );
		$this->store->delete( self::PREFIX_LOCK . $key );
		$this->store->delete( self::PREFIX_FAILURES . $key );
	}

	/**
	 * Storage key part for an address: a hash of its bucket, so the raw
	 * address is not used as a key and IPv6 neighbours share one counter.
	 *
	 * @param string $ip Address.
	 * @return string 32 hex characters.
	 */
	public static function hash( $ip ) {
		return substr( hash( 'sha256', Ip::bucket( $ip ) ), 0, 32 );
	}

	/**
	 * Failures inside the current window.
	 *
	 * @param string $ip Address.
	 * @return array{count: int, first: int}
	 */
	private function current_failures( $ip ) {
		$now    = $this->now();
		$record = $this->store->get( self::PREFIX_FAILURES . self::hash( $ip ) );

		if ( ! is_array( $record ) || ! isset( $record['count'], $record['first'] )
			|| (int) $record['first'] + $this->window_seconds() <= $now ) {
			return array(
				'count' => 0,
				'first' => $now,
			);
		}
		return array(
			'count' => (int) $record['count'],
			'first' => (int) $record['first'],
		);
	}

	/**
	 * Window length in seconds.
	 *
	 * @return int
	 */
	private function window_seconds() {
		return 60 * (int) $this->settings['window_minutes'];
	}

	/**
	 * Lockout length in seconds.
	 *
	 * @return int
	 */
	private function lockout_seconds() {
		return 60 * (int) $this->settings['lockout_minutes'];
	}

	/**
	 * Current time.
	 *
	 * @return int
	 */
	private function now() {
		return (int) call_user_func( $this->clock );
	}
}

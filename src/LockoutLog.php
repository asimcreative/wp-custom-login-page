<?php
/**
 * Recent lockouts, shown on the settings screen.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage;

defined( 'ABSPATH' ) || exit;

/**
 * Plain PHP list operations; the list itself is stored in an option.
 */
final class LockoutLog {

	const OPTION      = 'wpclp_lockouts';
	const MAX_ENTRIES = 50;

	/**
	 * Add an entry (newest first) and keep at most MAX_ENTRIES.
	 *
	 * @param mixed  $log      Stored log.
	 * @param string $ip       Address.
	 * @param string $username Username that was tried last.
	 * @param int    $time     When the lockout started.
	 * @param int    $until    When it ends.
	 * @return array<int, array{ip: string, username: string, time: int, until: int}>
	 */
	public static function add( $log, $ip, $username, $time, $until ) {
		$log = self::normalize( $log );
		array_unshift(
			$log,
			array(
				'ip'       => (string) $ip,
				'username' => self::clean_username( $username ),
				'time'     => (int) $time,
				'until'    => (int) $until,
			)
		);
		return array_slice( $log, 0, self::MAX_ENTRIES );
	}

	/**
	 * Entries whose lockout has not ended, one per address (the newest).
	 *
	 * @param mixed $log Stored log.
	 * @param int   $now Current time.
	 * @return array<int, array{ip: string, username: string, time: int, until: int}>
	 */
	public static function active( $log, $now ) {
		$seen   = array();
		$active = array();
		foreach ( self::normalize( $log ) as $entry ) {
			if ( isset( $seen[ $entry['ip'] ] ) ) {
				continue;
			}
			$seen[ $entry['ip'] ] = true;
			if ( $entry['until'] > $now ) {
				$active[] = $entry;
			}
		}
		return $active;
	}

	/**
	 * End the lockout of an address in the log (after an unlock), so it no
	 * longer shows as active. The history line stays.
	 *
	 * @param mixed  $log Stored log.
	 * @param string $ip  Address.
	 * @param int    $now Current time.
	 * @return array<int, array{ip: string, username: string, time: int, until: int}>
	 */
	public static function end( $log, $ip, $now ) {
		$log = self::normalize( $log );
		foreach ( $log as $i => $entry ) {
			if ( $entry['ip'] === $ip && $entry['until'] > $now ) {
				$log[ $i ]['until'] = (int) $now;
			}
		}
		return $log;
	}

	/**
	 * Drop malformed entries from a stored value.
	 *
	 * @param mixed $log Stored log.
	 * @return array<int, array{ip: string, username: string, time: int, until: int}>
	 */
	public static function normalize( $log ) {
		if ( ! is_array( $log ) ) {
			return array();
		}
		$clean = array();
		foreach ( $log as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['ip'], $entry['time'], $entry['until'] ) || ! Ip::is_valid( $entry['ip'] ) ) {
				continue;
			}
			$clean[] = array(
				'ip'       => $entry['ip'],
				'username' => isset( $entry['username'] ) ? self::clean_username( $entry['username'] ) : '',
				'time'     => (int) $entry['time'],
				'until'    => (int) $entry['until'],
			);
		}
		return $clean;
	}

	/**
	 * Usernames come straight from the login form: keep them short and
	 * free of markup and control characters.
	 *
	 * @param mixed $username Raw username.
	 * @return string
	 */
	private static function clean_username( $username ) {
		if ( ! is_scalar( $username ) ) {
			return '';
		}
		$username = preg_replace( '/[\x00-\x1f\x7f<>"\'&]/', '', (string) $username );
		return function_exists( 'mb_substr' ) ? mb_substr( $username, 0, 60 ) : substr( $username, 0, 60 );
	}
}

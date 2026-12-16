<?php
/**
 * Client IP detection and IP range matching.
 *
 * @package AsimSaleem\CustomLoginPage
 */

namespace AsimSaleem\CustomLoginPage;

defined( 'ABSPATH' ) || exit;

/**
 * Plain PHP helpers for IPv4 and IPv6 addresses.
 */
final class Ip {

	/**
	 * Whether a string is a valid IPv4 or IPv6 address.
	 *
	 * @param mixed $ip Value.
	 * @return bool
	 */
	public static function is_valid( $ip ) {
		return is_string( $ip ) && false !== filter_var( $ip, FILTER_VALIDATE_IP );
	}

	/**
	 * Whether a string is an IP address or a CIDR range such as
	 * "203.0.113.0/24" or "2001:db8::/32".
	 *
	 * @param mixed $range Value.
	 * @return bool
	 */
	public static function is_valid_range( $range ) {
		if ( ! is_string( $range ) ) {
			return false;
		}
		$parts = explode( '/', $range );
		if ( count( $parts ) > 2 || ! self::is_valid( $parts[0] ) ) {
			return false;
		}
		if ( 1 === count( $parts ) ) {
			return true;
		}
		$max = false !== strpos( $parts[0], ':' ) ? 128 : 32;
		return 1 === preg_match( '/^\d{1,3}$/', $parts[1] ) && (int) $parts[1] <= $max;
	}

	/**
	 * Whether an address falls inside a range (or equals a single address).
	 *
	 * IPv4 and IPv6 never match each other.
	 *
	 * @param string $ip    Address.
	 * @param string $range Address or CIDR range.
	 * @return bool
	 */
	public static function in_range( $ip, $range ) {
		if ( ! self::is_valid( $ip ) || ! self::is_valid_range( $range ) ) {
			return false;
		}
		$parts   = explode( '/', $range );
		$ip_bin  = inet_pton( $ip );
		$net_bin = inet_pton( $parts[0] );
		if ( false === $ip_bin || false === $net_bin || strlen( $ip_bin ) !== strlen( $net_bin ) ) {
			return false;
		}
		$bits = isset( $parts[1] ) ? (int) $parts[1] : strlen( $ip_bin ) * 8;

		$full_bytes = intdiv( $bits, 8 );
		if ( substr( $ip_bin, 0, $full_bytes ) !== substr( $net_bin, 0, $full_bytes ) ) {
			return false;
		}
		$remainder = $bits % 8;
		if ( 0 === $remainder ) {
			return true;
		}
		$mask = ( 0xff << ( 8 - $remainder ) ) & 0xff;
		return ( ord( $ip_bin[ $full_bytes ] ) & $mask ) === ( ord( $net_bin[ $full_bytes ] ) & $mask );
	}

	/**
	 * Whether an address matches any entry of a list.
	 *
	 * @param string   $ip     Address.
	 * @param string[] $ranges Addresses and CIDR ranges.
	 * @return bool
	 */
	public static function matches_any( $ip, array $ranges ) {
		foreach ( $ranges as $range ) {
			if ( self::in_range( $ip, $range ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The visitor's address.
	 *
	 * REMOTE_ADDR is the only value a client cannot fake, and it is used
	 * unless both of these hold:
	 *
	 * - the site owner picked a proxy header (Cloudflare, X-Forwarded-For,
	 *   X-Real-IP), and
	 * - REMOTE_ADDR is one of the trusted proxies the site owner listed.
	 *
	 * Without the second check anyone who reaches the server directly could
	 * send a new fake address with every request and never be locked out,
	 * or pose as an allowlisted address.
	 *
	 * X-Forwarded-For is "client, proxy1, proxy2" and every proxy appends
	 * the address it received the request from, but the client can send the
	 * header with any value already in it. The list is therefore read from
	 * the right: trusted proxies are skipped and the first address that is
	 * not a trusted proxy is the visitor. Falls back to REMOTE_ADDR when the
	 * header is missing or invalid.
	 *
	 * @param array    $server  $_SERVER (or a test array).
	 * @param string   $source  Key to read, one of Settings::IP_SOURCES.
	 * @param string[] $trusted Trusted proxy addresses and CIDR ranges.
	 * @return string Address, or "" when none is valid.
	 */
	public static function resolve( array $server, $source = 'REMOTE_ADDR', array $trusted = array() ) {
		$remote = isset( $server['REMOTE_ADDR'] ) && is_string( $server['REMOTE_ADDR'] ) ? trim( $server['REMOTE_ADDR'] ) : '';
		if ( ! self::is_valid( $remote ) ) {
			return '';
		}

		if ( 'REMOTE_ADDR' === $source || empty( $server[ $source ] ) || ! is_string( $server[ $source ] ) || ! self::matches_any( $remote, $trusted ) ) {
			return $remote;
		}

		if ( 'HTTP_X_FORWARDED_FOR' !== $source ) {
			$candidate = self::strip_port( trim( $server[ $source ] ) );
			return self::is_valid( $candidate ) ? $candidate : $remote;
		}

		$client = $remote;
		foreach ( array_reverse( explode( ',', $server[ $source ] ) ) as $candidate ) {
			$candidate = self::strip_port( trim( $candidate ) );
			if ( ! self::is_valid( $candidate ) ) {
				// Anything left of junk cannot be trusted.
				break;
			}
			$client = $candidate;
			if ( ! self::matches_any( $candidate, $trusted ) ) {
				break;
			}
		}
		return $client;
	}

	/**
	 * The unit an attacker is counted by.
	 *
	 * IPv4 addresses count on their own. A single IPv6 customer usually gets
	 * a whole /64, so counting each IPv6 address separately would let one
	 * attacker rotate through billions of addresses; they are grouped by
	 * their /64 network instead.
	 *
	 * @param string $ip Address.
	 * @return string
	 */
	public static function bucket( $ip ) {
		if ( ! self::is_valid( $ip ) ) {
			return '';
		}
		if ( false === strpos( $ip, ':' ) ) {
			return $ip;
		}
		$bin = inet_pton( $ip );
		if ( false === $bin || 16 !== strlen( $bin ) ) {
			return $ip;
		}
		$network = inet_ntop( substr( $bin, 0, 8 ) . str_repeat( "\0", 8 ) );
		return $network . '/64';
	}

	/**
	 * Remove a port from "203.0.113.5:443" or "[2001:db8::1]:443".
	 *
	 * @param string $value Address, maybe with a port.
	 * @return string
	 */
	private static function strip_port( $value ) {
		if ( preg_match( '/^\[([^\]]+)\](?::\d+)?$/', $value, $m ) ) {
			return $m[1];
		}
		if ( preg_match( '/^(\d{1,3}(?:\.\d{1,3}){3}):\d+$/', $value, $m ) ) {
			return $m[1];
		}
		return $value;
	}
}

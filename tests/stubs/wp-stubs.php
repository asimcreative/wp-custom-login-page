<?php
/**
 * Minimal WordPress stand-ins for the tests that exercise the WordPress
 * glue classes (LoginGuard, uninstall.php). State lives in $GLOBALS so each
 * test can reset and inspect it.
 *
 * @package AsimSaleem\CustomLoginPage
 */

// phpcs:ignoreFile

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $errors     = array();
		public $error_data = array();

		public function __construct( $code = '', $message = '', $data = '' ) {
			if ( '' !== $code ) {
				$this->add( $code, $message, $data );
			}
		}

		public function add( $code, $message, $data = '' ) {
			$this->errors[ $code ][] = $message;
			if ( '' !== $data ) {
				$this->error_data[ $code ] = $data;
			}
		}

		public function remove( $code ) {
			unset( $this->errors[ $code ], $this->error_data[ $code ] );
		}

		public function get_error_codes() {
			return array_keys( $this->errors );
		}

		public function get_error_code() {
			$codes = $this->get_error_codes();
			return $codes ? $codes[0] : '';
		}

		public function get_error_messages( $code = '' ) {
			if ( '' === $code ) {
				$all = array();
				foreach ( $this->errors as $messages ) {
					$all = array_merge( $all, $messages );
				}
				return $all;
			}
			return isset( $this->errors[ $code ] ) ? $this->errors[ $code ] : array();
		}

		public function get_error_data( $code = '' ) {
			return isset( $this->error_data[ $code ] ) ? $this->error_data[ $code ] : null;
		}
	}
}

if ( ! class_exists( 'WP_User' ) ) {
	class WP_User {
		public $ID = 0;

		public function __construct( $id = 0 ) {
			$this->ID = $id;
		}
	}
}

function wpclp_test_reset() {
	$GLOBALS['wpclp_test_options']   = array();
	$GLOBALS['wpclp_test_actions']   = array();
	$GLOBALS['wpclp_test_hooks']     = array();
	$GLOBALS['wpclp_test_filters']   = array();
	$GLOBALS['wpclp_test_deleted']   = array();
	$GLOBALS['wpclp_test_blog']      = 0;
	$GLOBALS['wpclp_test_multisite'] = false;
}

if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
		$GLOBALS['wpclp_test_hooks'][] = array( $hook, $callback, $priority, $args );
		return true;
	}
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
		return add_filter( $hook, $callback, $priority, $args );
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value, ...$args ) {
		if ( isset( $GLOBALS['wpclp_test_filters'][ $hook ] ) ) {
			return call_user_func( $GLOBALS['wpclp_test_filters'][ $hook ], $value, ...$args );
		}
		return $value;
	}
}

if ( ! function_exists( 'do_action' ) ) {
	function do_action( $hook, ...$args ) {
		$GLOBALS['wpclp_test_actions'][] = array_merge( array( $hook ), $args );
	}
}

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		return $text;
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = 'default' ) {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( '_n' ) ) {
	function _n( $single, $plural, $number, $domain = 'default' ) {
		return 1 === (int) $number ? $single : $plural;
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $text ) {
		return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $text ) ) );
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) {
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $default = false ) {
		return array_key_exists( $name, $GLOBALS['wpclp_test_options'] ) ? $GLOBALS['wpclp_test_options'][ $name ] : $default;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	function update_option( $name, $value, $autoload = null ) {
		$GLOBALS['wpclp_test_options'][ $name ] = $value;
		return true;
	}
}

if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( $name ) {
		$GLOBALS['wpclp_test_deleted'][] = $GLOBALS['wpclp_test_blog'] . ':' . $name;
		unset( $GLOBALS['wpclp_test_options'][ $name ] );
		return true;
	}
}

if ( ! function_exists( 'is_multisite' ) ) {
	function is_multisite() {
		return ! empty( $GLOBALS['wpclp_test_multisite'] );
	}
}

if ( ! function_exists( 'get_sites' ) ) {
	function get_sites( $args = array() ) {
		return array( 1, 2 );
	}
}

if ( ! function_exists( 'switch_to_blog' ) ) {
	function switch_to_blog( $id ) {
		$GLOBALS['wpclp_test_blog'] = (int) $id;
		return true;
	}
}

if ( ! function_exists( 'restore_current_blog' ) ) {
	function restore_current_blog() {
		$GLOBALS['wpclp_test_blog'] = 0;
		return true;
	}
}

if ( ! function_exists( 'home_url' ) ) {
	function home_url( $path = '', $scheme = null ) {
		$home = isset( $GLOBALS['wpclp_test_home'] ) ? $GLOBALS['wpclp_test_home'] : 'https://example.com';
		if ( 'https' === $scheme ) {
			$home = preg_replace( '#^http://#', 'https://', $home );
		}
		return rtrim( $home, '/' ) . '/' . ltrim( $path, '/' );
	}
}

if ( ! function_exists( 'get_bloginfo' ) ) {
	function get_bloginfo( $show = '', $filter = 'raw' ) {
		return 'name' === $show ? 'Karachi Traders' : '';
	}
}

if ( ! function_exists( 'wp_get_attachment_image_url' ) ) {
	function wp_get_attachment_image_url( $id, $size = 'thumbnail' ) {
		return 42 === $id ? 'https://example.com/wp-content/uploads/logo.png' : false;
	}
}

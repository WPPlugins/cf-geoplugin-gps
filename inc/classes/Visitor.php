<?php
/**
 * Private, short-lived location state for one browser.
 *
 * @package CF_Geoplugin_GPS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CFGP_GPS_Visitor {
	const START_ACTION = 'cf_geoplugin_gps_start';
	const SET_ACTION = 'cf_geoplugin_gps_set';
	const CLEAR_ACTION = 'cf_geoplugin_gps_clear';
	const THROTTLE_PREFIX = 'cfgp_gps_rate_';
	const THROTTLE_BUCKETS = 256;
	const NONCE_BYTES = 24;
	const POSITION_FIELDS = array( 'latitude', 'longitude', 'accuracy', 'altitude', 'altitude_accuracy', 'gps' );

	private static function cookie_name() {
		return '__Host-cfgp_gps_' . get_current_blog_id();
	}

	public static function available() {
		return (int) CFGP_Options::get( 'enable_gps', CFGP_GPS_Init::default_enabled() ) === 1
			&& CFGP_U::service_connected() && self::can_access_state();
	}

	private static function can_access_state() {
		if ( ! is_ssl() || ! self::origin( home_url() ) ) {
			return false;
		}
		if ( ! function_exists( 'sodium_crypto_aead_xchacha20poly1305_ietf_encrypt' ) ) {
			// WordPress bundles sodium_compat for hosts without the sodium extension.
			$compat = ABSPATH . WPINC . '/sodium_compat/autoload.php';
			if ( is_readable( $compat ) ) {
				require_once $compat;
			}
		}
		return function_exists( 'sodium_crypto_aead_xchacha20poly1305_ietf_encrypt' )
			&& function_exists( 'sodium_crypto_aead_xchacha20poly1305_ietf_decrypt' );
	}

	public static function state() {
		return self::available() ? self::read_state() : array();
	}

	private static function read_state() {
		$cookie = $_COOKIE[ self::cookie_name() ] ?? '';
		if ( ! is_string( $cookie ) || strlen( $cookie ) > 640 || ! preg_match( '/^[a-f0-9]+$/D', $cookie )
			|| strlen( $cookie ) <= 2 * self::NONCE_BYTES || strlen( $cookie ) % 2 || ! self::can_access_state() ) {
			return array();
		}

		$sealed = hex2bin( $cookie );
		try {
			$json = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
				substr( $sealed, self::NONCE_BYTES ), self::cookie_name(), substr( $sealed, 0, self::NONCE_BYTES ), self::key()
			);
		} catch ( Exception $error ) {
			return array();
		}
		$state = is_string( $json ) ? json_decode( $json, true ) : null;
		return is_array( $state ) && isset( $state['id'], $state['until'] ) && $state['until'] > time() ? $state : array();
	}

	private static function key() {
		return hash_hmac( 'sha256', 'cfgp-gps/v2|' . home_url() . '|' . get_current_user_id() . '|' . wp_get_session_token(), wp_salt( 'auth' ), true );
	}

	private static function save( $state ) {
		if ( headers_sent() ) {
			return false;
		}
		if ( ! $state ) {
			self::set_cookie( '', 0 );
			return true;
		}

		try {
			$nonce = random_bytes( self::NONCE_BYTES );
			$sealed = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt( wp_json_encode( $state ), self::cookie_name(), $nonce, self::key() );
		} catch ( Exception $error ) {
			return false;
		}
		self::set_cookie( bin2hex( $nonce . $sealed ), max( 0, $state['until'] - time() ) );
		return true;
	}

	private static function set_cookie( $value, $seconds ) {
		// Send SameSite on PHP 7.0–7.2 as well. The name and hex value are generated here.
		header( 'Set-Cookie: ' . self::cookie_name() . '=' . $value . '; Path=/; Max-Age=' . $seconds . '; Secure; HttpOnly; SameSite=Lax', false );
	}

	private static function origin( $url ) {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ( $parts['scheme'] ?? '' ) !== 'https' || empty( $parts['host'] ) ) {
			return '';
		}
		$port = $parts['port'] ?? 443;
		return 'https://' . strtolower( $parts['host'] ) . ( 443 === $port ? '' : ':' . $port );
	}

	public static function private_headers() {
		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
			return true;
		}
		return false;
	}

	private static function allow_post() {
		self::private_headers();
		if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'POST' ) {
			header( 'Allow: POST' );
			wp_send_json_error( null, 405 );
		}
		$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
		if ( ! self::can_access_state() || $origin !== self::origin( home_url() )
			|| ( $_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin' ) !== 'same-origin' ) {
			wp_send_json_error( null, 403 );
		}
		if ( (int) ( $_SERVER['CONTENT_LENGTH'] ?? 0 ) > 1024 ) {
			wp_send_json_error( null, 413 );
		}
	}

	private static function throttle() {
		// Keep a bounded number of short-lived counters. The shard never stores an address or a session ID.
		$period = 2 * MINUTE_IN_SECONDS;
		$window = intdiv( time(), $period );
		$address = $_SERVER['REMOTE_ADDR'] ?? '';
		$hash = hash_hmac( 'sha256', $window . '|' . $address, wp_salt( 'nonce' ) );
		$key = self::THROTTLE_PREFIX . hexdec( substr( $hash, 0, 2 ) );
		$counter = get_transient( $key );
		$count = is_array( $counter ) && $counter[0] === $window ? $counter[1] : 0;
		if ( $count >= 60 ) {
			header( 'Retry-After: ' . ( $period - time() % $period ) );
			wp_send_json_error( null, 429 );
		}
		set_transient( $key, array( $window, $count + 1 ), $period );
	}

	private static function nonce_action( $state ) {
		return self::SET_ACTION . ':' . get_current_blog_id() . ':' . $state['id'];
	}

	public static function start() {
		self::allow_post();
		if ( count( $_POST ) === 2 && ( $_POST['check'] ?? '' ) === '1' ) {
			self::throttle();
			if ( ! self::available() ) {
				wp_send_json_error( null, 403 );
			}
			wp_send_json_success();
		}
		if ( array_keys( $_POST ) !== array( 'action' ) ) {
			wp_send_json_error( null, 400 );
		}
		self::throttle();
		$state = self::read_state();
		if ( ! $state ) {
			if ( ! self::available() ) {
				wp_send_json_error( null, 403 );
			}
			try {
				$state = array( 'id' => bin2hex( random_bytes( 16 ) ), 'until' => time() + 5 * MINUTE_IN_SECONDS );
			} catch ( Exception $error ) {
				wp_send_json_error( null, 503 );
			}
			if ( ! self::save( $state ) ) {
				wp_send_json_error( null, 503 );
			}
		}
		wp_send_json_success( array( 'nonce' => wp_create_nonce( self::nonce_action( $state ) ) ) );
	}

	private static function authorized_state() {
		self::allow_post();
		self::throttle();
		$state = self::read_state();
		$nonce = $_POST['nonce'] ?? '';
		if ( ! $state || ! is_string( $nonce ) || ! preg_match( '/^[a-f0-9]{10}$/D', $nonce )
			|| ! wp_verify_nonce( $nonce, self::nonce_action( $state ) ) ) {
			wp_send_json_error( null, 403 );
		}
		return $state;
	}

	public static function set() {
		$state = self::authorized_state();
		if ( ! self::available() ) {
			wp_send_json_error( null, 403 );
		}
		if ( isset( $state['position'] ) ) {
			wp_send_json_error( null, 409 );
		}
		$data = $_POST['data'] ?? null;
		if ( count( $_POST ) !== 3 || ! is_array( $data ) || array_diff( array_keys( $data ), array( 'latitude', 'longitude', 'accuracy', 'altitude', 'altitude_accuracy' ) )
			|| ! isset( $data['latitude'], $data['longitude'] ) ) {
			wp_send_json_error( null, 400 );
		}
		foreach ( $data as $value ) {
			if ( ! is_string( $value ) ) {
				wp_send_json_error( null, 400 );
			}
		}
		$lat = self::measurement( $data['latitude'], -90, 90 );
		$lng = self::measurement( $data['longitude'], -180, 180 );
		if ( $lat === null || $lng === null ) {
			wp_send_json_error( null, 400 );
		}

		$state['until'] = time() + MINUTE_IN_SECONDS * max( 1, min( 15, (int) CFGP_GPS_SESSION ) );
		$position = array( 'latitude' => $lat, 'longitude' => $lng, 'gps' => 1 );
		foreach ( array( 'accuracy' => 0, 'altitude' => -INF, 'altitude_accuracy' => 0 ) as $field => $minimum ) {
			$value = self::measurement( $data[ $field ] ?? '', $minimum );
			if ( $value !== null && ( $field !== 'altitude_accuracy' || isset( $position['altitude'] ) ) ) {
				$position[ $field ] = $value;
			}
		}
		$state['position'] = $position;
		if ( ! self::save( $state ) ) {
			wp_send_json_error( null, 503 );
		}
		wp_send_json_success( array( 'valid_for' => $state['until'] - time() ) );
	}

	private static function measurement( $value, $minimum, $maximum = INF ) {
		if ( ! is_string( $value ) || strlen( $value ) > 32 || ! preg_match( '/^-?\d+(?:\.\d+)?(?:[eE][+-]?\d{1,3})?$/D', $value ) ) {
			return null;
		}
		$value = (float) $value;
		return is_finite( $value ) && $value >= $minimum && $value <= $maximum ? $value : null;
	}

	public static function clear() {
		self::authorized_state();
		if ( count( $_POST ) !== 2 ) {
			wp_send_json_error( null, 400 );
		}
		if ( ! self::save( array() ) ) {
			wp_send_json_error( null, 503 );
		}
		wp_send_json_success();
	}
}

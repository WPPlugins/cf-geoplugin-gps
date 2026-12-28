<?php
/**
 * Bootstrap the Geo Controller GPS extension.
 *
 * @package CF_Geoplugin_GPS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CFGP_GPS_Init {
	public static function run() {
		// Register defaults before Geo Controller first reads its options, if possible.
		add_filter( 'cfgp/api/default/fields', array( __CLASS__, 'add_legacy_fields' ) );
		add_filter( 'cfgp/api/render/response', array( __CLASS__, 'discard_legacy_position' ), 1 );
		add_filter( 'cfgp/api/results', array( __CLASS__, 'discard_legacy_position' ), 1 );
		add_filter( 'cfgp/api/return', array( __CLASS__, 'discard_legacy_position' ), 1 );
		add_filter( 'cfgp/api/return', array( __CLASS__, 'add_legacy_fields' ), 10 );
		add_filter( 'plugin_locale', array( __CLASS__, 'plugin_locale' ), 10, 2 );
		foreach ( self::legacy_position_fields() as $field => $fallback ) {
			add_filter( 'cfgp/api/return/' . $field, static function ( $value, $data, $default ) use ( $fallback ) {
				return self::is_legacy_position( $data ) ? ( $fallback ?? $default ) : $value;
			}, 1, 3 );
		}
		add_filter( 'cfgp/settings/default', array( __CLASS__, 'settings_defaults' ), 10 );
		add_action( 'plugins_loaded', array( __CLASS__, 'boot' ), 20 );
		add_action( 'init', array( __CLASS__, 'textdomain' ), 0 );
		add_action( 'init', array( __CLASS__, 'remove_legacy_debug' ) );
		add_action( 'admin_init', array( 'CFGP_GPS_Requirements', 'privacy_policy' ) );
	}

	private static function legacy_position_fields() {
		return array_fill_keys( array( 'latitude', 'longitude', 'address', 'country', 'country_code', 'region', 'state', 'district', 'city', 'city_code', 'street', 'street_number' ), null ) + array( 'gps' => 0 );
	}

	private static function is_legacy_position( $data ) {
		return is_array( $data ) && in_array( $data['gps'] ?? null, array( 1, '1', true ), true );
	}

	public static function discard_legacy_position( $data ) {
		// The old cache entry has no copy of the overwritten IP fields. Hide them until it expires naturally.
		return self::is_legacy_position( $data ) ? array_replace( $data, self::legacy_position_fields() ) : $data;
	}

	public static function add_legacy_fields( $data ) {
		return is_array( $data ) ? $data + array_fill_keys( array( 'street', 'street_number', 'city_code', 'state', 'accuracy', 'altitude', 'altitude_accuracy' ), null ) : $data;
	}

	public static function plugin_locale( $locale, $domain ) {
		return $domain === CFGP_GPS_NAME ? apply_filters( 'cfgp_plugin_locale', $locale, $domain ) : $locale;
	}

	public static function default_enabled() {
		// The parent stores network and per-site settings separately.
		if ( is_multisite() && ! ( defined( 'CFGP_NETWORK_ADMIN' ) && CFGP_NETWORK_ADMIN ) ) {
			$network = get_site_option( 'cf-geoplugin', array() );
			return (int) ( $network['enable_gps'] ?? 1 );
		}
		return 1;
	}

	public static function settings_defaults( $settings ) {
		return $settings + array(
			'enable_gps' => self::default_enabled(),
			'enable_gps_preloader' => 0,
			'gps_preloader_image_src' => '',
			'gps_google_browser_key' => '',
		);
	}

	public static function remove_legacy_debug() {
		if ( get_option( CFGP_GPS_NAME . '-cleanup' ) !== '1' ) {
			delete_option( CFGP_GPS_NAME . '-debug' );
			update_option( CFGP_GPS_NAME . '-cleanup', '1', false );
		}
	}

	public static function boot() {
		$requirements = new CFGP_GPS_Requirements();
		if ( ! $requirements->passes() ) {
			add_action( 'admin_notices', array( $requirements, 'notice' ) );
			add_action( 'network_admin_notices', array( $requirements, 'notice' ) );
			return;
		}

		require_once CFGP_GPS_CLASS . '/Visitor.php';
		// Keep the extension's include hook for integrations. The parent loads its own classes.
		foreach ( (array) apply_filters( 'cfgp_gps/init/include_classes', array( CFGP_GPS_CLASS . '/GPS.php' ) ) as $file ) {
			if ( is_string( $file ) && is_file( $file ) ) {
				require_once $file;
			}
		}
		if ( class_exists( 'CFGP_GPS', false ) ) {
			CFGP_GPS::instance();
		}
	}

	public static function textdomain() {
		load_plugin_textdomain( CFGP_GPS_NAME, false, dirname( plugin_basename( CFGP_GPS_FILE ) ) . '/languages' );
		// MU loaders can place the same package in a subdirectory of mu-plugins.
		$mu_root = trailingslashit( wp_normalize_path( WPMU_PLUGIN_DIR ) );
		if ( 0 === strpos( wp_normalize_path( CFGP_GPS_FILE ), $mu_root ) ) {
			load_muplugin_textdomain( CFGP_GPS_NAME, dirname( substr( wp_normalize_path( CFGP_GPS_FILE ), strlen( $mu_root ) ) ) . '/languages' );
		}
	}
}

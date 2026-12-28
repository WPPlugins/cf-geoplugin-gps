<?php
/**
 * Extension constants.
 *
 * @author Ivijan-Stefan Stipic
 * @package CF_Geoplugin_GPS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cfgp_gps_version = '2.2.0';
define( 'CFGP_GPS_VERSION', $cfgp_gps_version );
define( 'CFGP_GPS_NAME', 'cf-geoplugin-gps' );
define( 'CFGP_GPS_ROOT', __DIR__ );
define( 'CFGP_GPS_INC', CFGP_GPS_ROOT . '/inc' );
define( 'CFGP_GPS_CLASS', CFGP_GPS_INC . '/classes' );
define( 'CFGP_GPS_URL', untrailingslashit( plugin_dir_url( CFGP_GPS_FILE ) ) );
define( 'CFGP_GPS_ASSETS', CFGP_GPS_URL . '/assets' );
define( 'CFGP_GPS_JS', CFGP_GPS_ASSETS . '/js' );
define( 'CFGP_GPS_TIME', time() );
define( 'CFGP_GPS_MULTISITE', is_multisite() );
if ( ! defined( 'CFGP_GPS_SESSION' ) ) {
	define( 'CFGP_GPS_SESSION', 15 );
}

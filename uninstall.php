<?php
/**
 * Remove only Geo Controller GPS extension options and rate counters.
 *
 * @package CF_Geoplugin_GPS
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$cfgp_gps_owned_settings = array( 'enable_gps', 'enable_gps_preloader', 'gps_preloader_image_src', 'gps_google_browser_key' );
$cfgp_gps_cleanup = static function () use ( $cfgp_gps_owned_settings ) {
	foreach ( array( 'ID', 'activation', 'deactivation', 'debug', 'cleanup' ) as $suffix ) {
		delete_option( 'cf-geoplugin-gps-' . $suffix );
	}
	for ( $bucket = 0; $bucket < 256; ++$bucket ) {
		delete_transient( 'cfgp_gps_rate_' . $bucket );
	}
	$options = get_option( 'cf-geoplugin' );
	if ( is_array( $options ) && array_intersect_key( $options, array_flip( $cfgp_gps_owned_settings ) ) ) {
		update_option( 'cf-geoplugin', array_diff_key( $options, array_flip( $cfgp_gps_owned_settings ) ) );
	}
};

if ( ! is_multisite() ) {
	$cfgp_gps_cleanup();
	return;
}

$cfgp_gps_network_offset = 0;
do {
	$cfgp_gps_networks = get_networks( array( 'fields' => 'ids', 'number' => 100, 'offset' => $cfgp_gps_network_offset, 'orderby' => 'id' ) );
	foreach ( $cfgp_gps_networks as $cfgp_gps_network_id ) {
		$options = get_network_option( $cfgp_gps_network_id, 'cf-geoplugin' );
		if ( is_array( $options ) && array_intersect_key( $options, array_flip( $cfgp_gps_owned_settings ) ) ) {
			update_network_option( $cfgp_gps_network_id, 'cf-geoplugin', array_diff_key( $options, array_flip( $cfgp_gps_owned_settings ) ) );
		}
	}
	$cfgp_gps_network_offset += count( $cfgp_gps_networks );
} while ( count( $cfgp_gps_networks ) === 100 );

$cfgp_gps_offset = 0;
do {
	$cfgp_gps_sites = get_sites( array( 'fields' => 'ids', 'number' => 100, 'offset' => $cfgp_gps_offset, 'orderby' => 'id' ) );
	foreach ( $cfgp_gps_sites as $cfgp_gps_blog_id ) {
		switch_to_blog( $cfgp_gps_blog_id );
		$cfgp_gps_cleanup();
		restore_current_blog();
	}
	$cfgp_gps_offset += count( $cfgp_gps_sites );
} while ( count( $cfgp_gps_sites ) === 100 );

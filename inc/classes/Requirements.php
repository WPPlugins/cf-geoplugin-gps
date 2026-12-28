<?php
/**
 * Requirements and suggested privacy policy text.
 *
 * @author Ivijan-Stefan Stipic
 * @package CF_Geoplugin_GPS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CFGP_GPS_Requirements {
	const PARENT_VERSION = '9.1.0';

	public function passes() {
		return version_compare( PHP_VERSION, '7.0', '>=' )
			&& version_compare( get_bloginfo( 'version' ), '6.0', '>=' )
			&& defined( 'CFGP_VERSION' ) && version_compare( CFGP_VERSION, self::PARENT_VERSION, '>=' )
			&& did_action( 'cfgp/init/run' )
			&& is_callable( array( 'CFGP_U', 'api' ) )
			&& is_callable( array( 'CFGP_U', 'service_connected' ) )
			&& is_callable( array( 'CFGP_Options', 'get' ) );
	}

	public function notice() {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'plugins-network' ), true ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html__( 'Geo Controller GPS extension requires an active Geo Controller 9.1.0 or later, WordPress 6.0 or later, and PHP 7.0 or later.', 'cf-geoplugin-gps' )
		);
	}

	public static function privacy_policy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$paragraphs = array(
			__( 'If you choose to use your device location, your browser asks for location permission. If you allow it, this site receives your coordinates and available altitude and accuracy measurements. It keeps them in an encrypted, same-site browser cookie for up to 15 minutes to improve the location used for your visit. Your browser may use its own services to determine your location.', 'cf-geoplugin-gps' ),
			__( 'If the site offers Google reverse geocoding, choosing to use your device location also authorizes your browser to send latitude and longitude to Google Maps to find your address. Google also receives network and browser request information. Address fields are used and kept in memory on the current page. GeoAPI continues to use IP-based data.', 'cf-geoplugin-gps' ),
			sprintf(
				/* translators: %1$s: Google Privacy Policy URL. %2$s: Google Maps terms URL. */
				__( 'See the <a href="%1$s">Google Privacy Policy</a> and <a href="%2$s">Google Maps terms</a>. For IP location processing, see the separate Geo Controller privacy information for this site.', 'cf-geoplugin-gps' ),
				esc_url( 'https://policies.google.com/privacy' ),
				esc_url( 'https://maps.google.com/help/terms_maps.html' )
			),
		);
		wp_add_privacy_policy_content(
			__( 'Geo Controller GPS extension', 'cf-geoplugin-gps' ),
			wp_kses_post( wpautop( implode( "\n\n", $paragraphs ) ) )
		);
	}
}

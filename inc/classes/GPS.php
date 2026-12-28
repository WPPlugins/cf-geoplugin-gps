<?php
/**
 * Geo Controller GPS extension integrations and front-end controls.
 *
 * @author Ivijan-Stefan Stipic
 * @package CF_Geoplugin_GPS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CFGP_GPS {
	private $blog_id;
	private $state;
	private $private_response = false;
	const ADDRESS_FIELDS = array( 'address', 'country', 'country_code', 'region', 'region_code', 'state', 'district', 'city', 'city_code', 'postcode', 'street', 'street_number' );

	private function __construct() {
		$this->blog_id = get_current_blog_id();
		$this->state = CFGP_GPS_Visitor::state();
		if ( isset( $this->state['position'] ) && ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}

		add_filter( 'cfgp/settings', array( $this, 'settings' ), 20 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_footer', array( $this, 'controls' ), -1 );
		add_action( 'send_headers', array( $this, 'send_headers' ), 100 );
		add_filter( 'cfgp/api/return', array( $this, 'merge_position' ), 20 );
		add_filter( 'do_shortcode_tag', array( $this, 'shortcode_position' ), 20, 4 );
		add_filter( 'cfgp/shortcodes/cache/exclude', array( $this, 'exclude_cached_shortcode' ), 20, 2 );

		foreach ( CFGP_GPS_Visitor::POSITION_FIELDS as $field ) {
			add_filter( 'cfgp/api/return/' . $field, function ( $value ) use ( $field ) {
				return $this->device_position()[ $field ] ?? $value;
			}, 20 );
		}
		$actions = array(
			CFGP_GPS_Visitor::START_ACTION => 'start',
			CFGP_GPS_Visitor::SET_ACTION => 'set',
			CFGP_GPS_Visitor::CLEAR_ACTION => 'clear',
		);
		foreach ( $actions as $action => $method ) {
			add_action( 'wp_ajax_' . $action, array( 'CFGP_GPS_Visitor', $method ) );
			add_action( 'wp_ajax_nopriv_' . $action, array( 'CFGP_GPS_Visitor', $method ) );
		}
	}

	public function send_headers() {
		if ( isset( $this->state['position'] ) ) {
			$this->private_response = CFGP_GPS_Visitor::private_headers();
		}
	}

	private function is_public_page() {
		return get_current_blog_id() === $this->blog_id
			&& ( $_SERVER['REQUEST_METHOD'] ?? '' ) === 'GET'
			&& ! is_admin() && ! wp_doing_ajax()
			&& ! ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			&& ! is_feed() && ! is_trackback() && ! is_embed()
			&& ! ( function_exists( 'is_cart' ) && is_cart() )
			&& ! ( function_exists( 'is_checkout' ) && is_checkout() )
			&& ! ( function_exists( 'is_account_page' ) && is_account_page() );
	}

	/** Return the device fields applied to the current visitor's public page. */
	public function device_position() {
		// Keep early routing, Defender, menu restriction and other non-page consumers on IP data.
		if ( ! $this->private_response || ! isset( $this->state['position'] ) || $this->state['until'] <= time() || ! did_action( 'template_redirect' ) || doing_action( 'template_redirect' )
			|| ! $this->is_public_page() || doing_filter( 'wp_get_nav_menu_items' ) || ! CFGP_GPS_Visitor::available() ) {
			return array();
		}
		return $this->state['position'];
	}

	public function merge_position( $data ) {
		$position = $this->device_position();
		return $position && is_array( $data ) ? array_replace( $data, $position ) : $data;
	}

	public function shortcode_position( $output, $tag, $attributes, $match = array() ) {
		if ( ! did_action( 'template_redirect' ) || doing_action( 'template_redirect' )
			|| ! $this->is_public_page() || ! CFGP_GPS_Visitor::available() ) {
			return $output;
		}

		global $shortcode_tags;
		$callback = $shortcode_tags[ $tag ] ?? null;
		$attributes = (array) $attributes;
		if ( ! is_array( $callback ) || ! empty( $attributes['ip'] ) || ! empty( $attributes['include'] ) || ! empty( $attributes['exclude'] ) ) {
			return $output;
		}

		if ( $callback[0] instanceof CFGP_Shortcodes_Automat && 0 === strpos( $tag, 'cfgeo_' ) ) {
			$field = substr( $tag, 6 );
			$position = $this->device_position();
			if ( isset( $position[ $field ] ) ) {
				$output = esc_html( (string) $position[ $field ] );
			}
		} elseif ( $callback[0] instanceof CFGP_Shortcodes && $callback[1] === 'cf_geoplugin' && '' === trim( $match[5] ?? '' ) ) {
			$field = $attributes['return'] ?? '';
		} else {
			return $output;
		}

		if ( in_array( $field, CFGP_GPS_Visitor::POSITION_FIELDS, true ) || ( in_array( $field, self::ADDRESS_FIELDS, true ) && $this->browser_key() ) ) {
			return '<span data-cfgp-gps-field="' . esc_attr( $field ) . '">' . $output . '</span>';
		}
		return $output;
	}

	public function exclude_cached_shortcode( $exclude, $tag ) {
		if ( $this->device_position() ) {
			// Parent shortcode fragments can include rendered nested GPS shortcodes.
			$exclude[] = str_replace( array( 'cfgeo_', 'cfgp_', 'geo_' ), '', $tag );
		}
		return $exclude;
	}

	private function map_key() {
		$key = CFGP_Options::get( 'map_api_key', '' );
		return is_string( $key ) && preg_match( '/^AIza[a-zA-Z0-9_-]{35}$/D', trim( $key ) ) ? trim( $key ) : '';
	}

	private function key_confirmation( $key ) {
		return 'sha256-' . hash( 'sha256', $key );
	}

	private function browser_key() {
		$key = $this->map_key();
		return $key && CFGP_Options::get( 'gps_google_browser_key', '' ) === $this->key_confirmation( $key ) ? $key : '';
	}

	public function settings( $options ) {
		$key = $this->map_key();
		$choices = array( 'disabled' => __( 'Disable', 'cf-geoplugin-gps' ) );
		if ( $key ) {
			$choices[ $this->key_confirmation( $key ) ] = __( 'Use the current website-restricted key', 'cf-geoplugin-gps' );
		}
		foreach ( $options as &$tab ) {
			if ( ( $tab['id'] ?? '' ) !== 'general' || ! isset( $tab['sections'] ) || ! is_array( $tab['sections'] ) ) {
				continue;
			}
			$tab['sections'][] = array(
				'id' => 'gps-settings',
				'title' => __( 'GPS Extension Settings', 'cf-geoplugin-gps' ),
				'inputs' => array(
					array(
						'name' => 'enable_gps',
						'label' => __( 'Enable GPS', 'cf-geoplugin-gps' ),
						'desc' => __( 'Enable device-based location correction to improve the accuracy of GeoAPI geolocation data.', 'cf-geoplugin-gps' ),
						'type' => 'radio',
						'options' => array( 1 => __( 'Yes', 'cf-geoplugin-gps' ), 0 => __( 'No', 'cf-geoplugin-gps' ) ),
						'default' => CFGP_GPS_Init::default_enabled(),
					),
					array(
						'name' => 'gps_google_browser_key',
						'label' => __( 'Google reverse geocoding', 'cf-geoplugin-gps' ),
						'desc' => __( 'Save a website-restricted key in the Google Map tab first. Enable billing, Maps JavaScript API, and Geocoding API before authorizing the key for browser use. Confirm again after changing the key.', 'cf-geoplugin-gps' ),
						'type' => 'radio',
						'options' => $choices,
						'default' => 'disabled',
					),
					array(
						'name' => 'enable_gps_preloader',
						'label' => __( 'Enable GPS preloader', 'cf-geoplugin-gps' ),
						'type' => 'radio',
						'options' => array( 1 => __( 'Enable', 'cf-geoplugin-gps' ), 0 => __( 'Disable', 'cf-geoplugin-gps' ) ),
						'default' => 0,
					),
					array(
						'name' => 'gps_preloader_image_src',
						'label' => __( 'Preloader image URL', 'cf-geoplugin-gps' ),
						'type' => 'url',
						'default' => '',
						'attr' => array( 'autocomplete' => 'off', 'placeholder' => $this->get_default_preloader() ),
					),
				),
			);
			break;
		}
		return $options;
	}

	public function enqueue() {
		if ( ! $this->is_public_page() || ! CFGP_GPS_Visitor::available() || ( isset( $this->state['position'] ) && ! $this->private_response ) ) {
			return;
		}
		$handle = CFGP_GPS_NAME . '-gps';
		$key = $this->browser_key();
		$script_stamp = filemtime( CFGP_GPS_ROOT . '/assets/js/cfgp-gps.js' );
		wp_enqueue_script( $handle, CFGP_GPS_JS . '/cfgp-gps.js', array(), CFGP_GPS_VERSION . '-' . $script_stamp, true );
		wp_enqueue_style( $handle, CFGP_GPS_ASSETS . '/css/cfgp-gps.css', array(), CFGP_GPS_VERSION );
		wp_localize_script( $handle, 'CFGEO_GPS', array(
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'position' => $this->device_position(),
			'position_valid_for' => isset( $this->state['position'] ) ? max( 0, $this->state['until'] - time() ) : 0,
			'key' => $key,
			'country_codes' => $key ? array_keys( CFGP_Defaults::COUNTRY_LIST ) : array(),
			'label' => array(
				'unsupported' => __( 'Device location is unavailable in this browser.', 'cf-geoplugin-gps' ),
				'denied' => __( 'Location permission is off. You can change it in your browser settings.', 'cf-geoplugin-gps' ),
				'unavailable' => __( 'Your device could not determine its location. You can try again.', 'cf-geoplugin-gps' ),
				'timeout' => __( 'Finding your device location timed out. You can try again.', 'cf-geoplugin-gps' ),
				'request_error' => __( 'Could not update your device location on this site. You can try again.', 'cf-geoplugin-gps' ),
				'geocoder_error' => __( 'Your device location is active. Google Maps could not find an address.', 'cf-geoplugin-gps' ),
			),
		) );
	}

	public function controls() {
		if ( ! wp_script_is( CFGP_GPS_NAME . '-gps', 'enqueued' ) ) {
			return;
		}
		$active = (bool) $this->device_position();
		$google = (bool) $this->browser_key();
		?>
		<div id="cfgp-gps-controls" hidden>
			<p id="cfgp-gps-sharing" data-cfgp-gps-inactive <?php echo $active ? 'hidden' : ''; ?>><?php esc_html_e( 'Share your device coordinates and any available altitude and accuracy with this site for up to 15 minutes. Your browser will ask for permission.', 'cf-geoplugin-gps' ); ?></p>
			<p data-cfgp-gps-active <?php echo $active ? '' : 'hidden'; ?>><?php esc_html_e( 'This site is using your device location for this visit.', 'cf-geoplugin-gps' ); ?></p>
			<?php if ( $google ) : ?>
				<p id="cfgp-gps-google" data-cfgp-gps-google><?php esc_html_e( 'If you continue, your browser will also send your device coordinates to Google Maps to find your address.', 'cf-geoplugin-gps' ); ?>
					<a href="https://policies.google.com/privacy"><?php esc_html_e( 'Google Privacy Policy', 'cf-geoplugin-gps' ); ?></a></p>
			<?php endif; ?>
			<button type="button" data-cfgp-gps="locate" aria-describedby="<?php echo esc_attr( $google ? 'cfgp-gps-sharing cfgp-gps-google' : 'cfgp-gps-sharing' ); ?>" <?php echo $active && ! $google ? 'hidden' : ''; ?>><?php esc_html_e( 'Use my device location', 'cf-geoplugin-gps' ); ?></button>
			<button type="button" data-cfgp-gps="clear" <?php echo $active ? '' : 'hidden'; ?>><?php esc_html_e( 'Stop using device location', 'cf-geoplugin-gps' ); ?></button>
			<?php if ( $google ) : ?>
				<div id="cfgp-gps-address" hidden>
					<span data-cfgp-gps-address></span>
					<span class="cfgp-gps-attribution" translate="no">Google Maps</span>
				</div>
			<?php endif; ?>
			<p data-cfgp-gps-status role="status"></p>
		</div>
		<?php
		if ( CFGP_Options::get( 'enable_gps_preloader', 0 ) ) {
			$this->append_preloader();
		}
	}

	public function get_default_preloader() {
		return apply_filters( 'cfgp_gps/preloader/default', esc_url( CFGP_GPS_ASSETS . '/images/cf-geoplugin-gps-preloader.gif' ) );
	}

	public function append_preloader() {
		$default = $this->get_default_preloader();
		$preloader = apply_filters( 'cfgp_gps/preloader', CFGP_Options::get( 'gps_preloader_image_src', $default ) );
		if ( apply_filters( 'cfgp_gps/preloader/css/enable', true ) ) {
			$css = '#cf-geoplugin-gps-preloader{position:fixed;inset:0;width:100%;height:100vh;background:#fbfbfb;z-index:9000;opacity:.9}'
				. '#cf-geoplugin-gps-preloader-image-container{position:absolute;margin:0 auto;padding:15px;max-width:800px;top:50%;left:50%;transform:translate(-50%,-50%)}'
				. '#cf-geoplugin-gps-preloader-image{width:auto;max-width:100%;height:auto}';
			echo '<style>' . wp_strip_all_tags( apply_filters( 'cfgp_gps/preloader/css', $css, $preloader, $default ) ) . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Strip markup to keep output inside the style element.
		}
		ob_start();
		?>
		<div id="cf-geoplugin-gps-preloader" class="hidden" hidden aria-hidden="true">
			<div id="cf-geoplugin-gps-preloader-image-container">
				<img id="cf-geoplugin-gps-preloader-image" src="<?php echo esc_url( $preloader ?: $default ); ?>" alt="<?php esc_attr_e( 'Geo Controller GPS Preloader Icon', 'cf-geoplugin-gps' ); ?>">
			</div>
		</div>
		<?php
		echo wp_kses_post( apply_filters( 'cfgp_gps/preloader/html', ob_get_clean(), $preloader, $default ) );
	}

	public static function instance() {
		static $instance;
		if ( ! $instance ) {
			$instance = new self();
		}
		return $instance;
	}
}

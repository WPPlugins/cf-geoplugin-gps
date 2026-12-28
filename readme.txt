=== Geo Controller GPS extension ===
Contributors: ivijanstefan, creativform
Donate link: https://www.buymeacoffee.com/ivijanstefan
Tags: gps, geolocation, cf-geoplugin, geo-controller, geocoding
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.0
Stable tag: 2.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Improve Geo Controller’s visitor geolocation with browser device coordinates and optional Google address lookup.

== Description ==

Geo Controller GPS extension adds an optional device location control on HTTPS pages. With the visitor's permission, the site uses the browser's coordinates for the current visit. Geo Controller provides the IP-based location when device location is unavailable. GPS works with free and paid GeoAPI plans. GeoAPI settings and quotas continue to apply.

Published by [INFINITUM FORM](https://infinitumform.com/). Originally developed by Ivijan-Stefan Stipic.

== Installation ==

1. Install and activate [Geo Controller](https://wordpress.org/plugins/cf-geoplugin/) 9.1.0 or later, then activate Geo Controller GPS extension. On multisite, make Geo Controller available on every site that uses the extension. WordPress 6.5 and later checks the plugin directory dependency when activating regular plugins. For an MU-only parent, load the extension from an MU loader if the Plugins screen cannot recognize the parent. Use normal WordPress MU loader conventions and load the actual parent plugin entry point.
2. Serve the front end and WordPress AJAX endpoint over HTTPS on the same origin. Configure WordPress to recognize HTTPS if it runs behind a reverse proxy. The extension uses Geo Controller's existing GeoAPI geolocation data as its baseline. GeoAPI lookups and GPS correction are enabled by default.
3. On a public page, read the location disclosure and select **Use my device location**. The browser controls permission. If Google address lookup is configured, the same action authorizes the lookup after permission is granted. The current page updates without reloading.
4. To enable optional Google address lookup, enable Maps JavaScript API and Geocoding API and attach billing in the Google Cloud project. Restrict the browser key to your website's HTTPS referrers and limit it to the required APIs. Save it as **Google Map API Key** on the Geo Controller **Google Map** tab. Under **General > GPS Extension Settings**, select **Use the current website-restricted key** and save. Confirm again when changing the key. Keep server/IP-restricted keys on the server. Google billing, restrictions and quota are managed in Google Cloud.
5. In **Geo Controller → Settings → General → GPS Extension Settings**, set **Enable GPS** to **Yes** or **No** and select **Save Changes**. It is enabled by default. On multisite, sites without a saved choice follow the network choice. A saved site choice takes precedence. This section also controls the optional preloader and its image.

If a full-page cache or CDN serves pages before WordPress runs, exclude requests containing the site's __Host-cfgp_gps_ cookie and honor the private, no-store response headers. Exclude the GPS AJAX actions from shared response caching as well. Personalized shortcode and JavaScript output requires these rules to apply at every cache layer.

== External services and privacy ==

**Device location.** The visitor first sees an explanation, then chooses whether to ask their browser for permission. The browser or device may use its own location provider. The site receives latitude, longitude, and available altitude and horizontal and vertical accuracy over HTTPS. It keeps those measurements in an authenticated, encrypted, host-only cookie with a random browser-specific session for up to 15 minutes. **Stop using device location** removes that cookie. The short-lived rate counters contain counts and time windows. GeoAPI receives its normal IP-based requests from the parent plugin and receives no extension GPS coordinates or Google address data.

**Google Maps Platform.** If the administrator has authorized the browser key, the **Use my device location** disclosure explains that the browser will send latitude and longitude to Google. When the visitor chooses to continue and allows location access, the browser loads or reuses Maps JavaScript API and looks up the address automatically. A later page offers the same action for a fresh lookup using the active device location. Requests also carry ordinary connection and browser data, including IP address and website referrer as set by browser policy. The extension keeps the response in the current page's memory and attributes displayed results to Google Maps. The site must provide its own public privacy policy and applicable terms linking to Google's policies when enabling this service.

* [Google Privacy Policy](https://policies.google.com/privacy)
* [Google Maps Additional Terms of Service](https://maps.google.com/help/terms_maps.html)
* [Geocoding policies and attribution](https://developers.google.com/maps/documentation/geocoding/policies)
* [Google Maps API key restrictions](https://developers.google.com/maps/api-security-best-practices)
* [Geo Controller Privacy Policy](https://wpgeocontroller.com/privacy-policy)

== Frequently Asked Questions ==

= Does this require a paid Geo Controller subscription? =

The extension is free and works with free or paid GeoAPI plans. Optional Google reverse geocoding has its own Maps Platform billing and quota. Coordinates work without a Google key.

= What data can existing integrations use? =

GeoAPI supplies the baseline. A valid device reading corrects latitude and longitude and supplies accuracy, altitude and altitude_accuracy in meters when available. The GPS flag indicates that device coordinates are active. These fields update simple current-visitor shortcodes and the existing JavaScript aliases on the current page. On subsequent public page requests they are also available through CFGP_U::api(), individual PHP helper fields and supported server-rendered shortcodes. CFGP_GPS::instance()->device_position() returns the device overrides applied to the current page, so callers can tell which measurements came from the device.

With Google enabled, the current page can also display corrected address, country, country_code, region, region_code, state, district, city, city_code, postcode, street and street_number. The Google city code is the short form of the matching city component. Missing or invalid fields continue using GeoAPI values. IP, ISP, ASN, timezone, currency, additional country codes and other existing fields stay in the baseline.

When Geo Controller JavaScript is enabled, the corrections merge into cfgeo, wp.geo and cf.geoplugin. CFGEO_GPS.result includes the existing client-visible baseline where available and CFGEO_GPS.sources identifies the device and Google Maps overrides. The cfgp-gps:location and cfgp-gps:address events report the corrections to integrations. Keep Google Maps attribution next to any displayed Google fields. Use those address results for attributed display in the application that requested the lookup, subject to the applicable Google Maps terms and map-use restrictions.

Google address results exist only in the current page. PHP and server-side geographic rules continue using GeoAPI for address fields. The terms permit certain user-isolated caching for direct end-user functionality, provided it does not replace an additional Google request. This integration has no fresh Google response when PHP renders the next page. Defender, menu restrictions, checkout and public IP lookup continue to use IP-based data. Client-supplied measurements are suitable for personalization.

= What happens when GPS is disabled? =

GeoAPI continues supplying its normal IP-based location. The extension stops showing visitor controls and applying device measurements. Existing visitor state can still be cleared by an authenticated request and otherwise expires within its original time limit.

= What happens to legacy cached locations? =

The extension removes the old GPS debug option on upgrade. Historical IP-cache entries marked as GPS have their overwritten fields suppressed until the parent cache expires. The original values for those fields were overwritten by older versions and cannot be reconstructed from the entry. Other IP cache fields and unrelated cache entries are kept.

= What does uninstall remove? =

Uninstall removes extension settings, old GPS debug and activation metadata, and extension rate counters. Geo Controller settings such as the Google Map API key, GeoAPI configuration and licensing remain saved. Visitor cookies have their own expiration.

== Changelog ==

= 2.2.0 =
* Integrates with Geo Controller 9.1.0 and supports free and paid plans.
* Uses private browser sessions and guarded AJAX to merge device measurements and optional Google address fields through one visitor action.
* Preserves GPS fields, preloader settings and filters with a smaller lossless preloader animation.
* Updates privacy, translation and uninstall handling.

= 2.1.5 =
* Previous release.

= 2.1.4 =
* Added support for the WordPress version 6.6
* Added new optimized Google Map JavaScript code

= 2.1.3 =
* Moved to new domain wpgeocontroller.com

= 2.1.2 =
* Improved caching
* Support for WP version 6.3.x

= 2.1.1 =
* Added alert for the Google Map API key

= 2.1.0 =
* Removed deprecated code
* Improved code for the PHP 8.1
* Included preloader filters `cfgp_gps/preloader`, `cfgp_gps/preloader/default`, `cfgp_gps/preloader/css/enable`, `cfgp_gps/preloader/css` and `cfgp_gps/preloader/html`

= 2.0.9 =
* Fixed critical error on the pluginactivation
* Improved plugin cache
* Improved GPS code

= 2.0.8 =
* Added support for MU plugins

= 2.0.7 =
* Improving code

= 2.0.6 =
* Added new settings
* Added preloader
* Refactoring files
* Improved security

= 2.0.5 =
* Added support for Geo Controller version 8.3.0

= 2.0.4 =
* Added support for WOrdPress version 6.0
* Fixed bugs from previous version
* Optimized PHP code

= 2.0.3 =
* Added support for Geo Controller version 8.2.5
* Added support for WordPress version 6.0

= 2.0.2 =
* Fixed GPS cache
* Fixed objects
* Improved file includes
* Optimized codes
* Improved security

= 2.0.1 =
* Fixed GPS modules
* Fixed JavaScript objects
* Fixed GPS redirections
* Added new shortcodes and objects for the city code, street name and street number

= 2.0.0 =
* Adapted algorithm for new version of Geo Controller 8.0.0 and above

= 1.1.0 =
* Fixed redirection problem
* Improved session control
* Improved GPS localization

= 1.0.10 =
* Fixed issue with `session_write_close()`

= 1.0.9 =
* IMPORTANT UPDATE: Fixed page redirection
* IMPORTANT UPDATE: Fixed API data merging
* IMPORTANT UPDATE: Fixed missing data

= 1.0.8 =
* IMPORTANT UPDATE: Geocode API update
* IMPORTANT UPDATE: Fixed constant refreshing

= 1.0.7 =
* IMPORTANT UPDATE: Multisite support
* IMPORTANT UPDATE: Translation support
* Enhancement: Error logging
* Enhancement: Geo Controller tags

= 1.0.6 =
* Fixed WP_ADMIN_DIR absolute path
* Improved main plugin connection

= 1.0.5 =
* Fixed Geocode API error
* Fixed Geo Controller absolute path
* Fixed JavaScript console log notifications

= 1.0.4 =
* Added WordPress 5.3 support

= 1.0.3 =
* Improved sanitization

= 1.0.4 =
* Added WordPress 5.3 support

= 1.0.3 =
* Improved sanitization

= 1.0.2 =
* Fixed session problem

= 1.0.1 =
* Fixed parent plugin absolute path

= 1.0.0 =
* Adding GPS support for the Geo Controller

== Upgrade Notice ==

= 2.2.0 =
Requires Geo Controller 9.1.0 or later. Device location starts when a visitor chooses it. Confirm the website-restricted Google Maps key in GPS Extension Settings to offer address lookup.

== Support ==

* [Geo Controller website](https://wpgeocontroller.com/)
* [Geo Controller documentation](https://wpgeocontroller.com/documentation/)
* [WordPress.org extension support](https://wordpress.org/support/plugin/cf-geoplugin-gps/)

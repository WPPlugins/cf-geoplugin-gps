<?php
/**
 * @link              https://wpgeocontroller.com/
 * @since             1.0.0
 * @package           CF_Geoplugin_GPS
 *
 * @wordpress-plugin
 * Plugin Name:       Geo Controller GPS extension
 * Plugin URI:        https://wpgeocontroller.com/
 * Description:       Improve Geo Controller location with visitor-approved browser coordinates and optional reverse geocoding.
 * Version:           2.2.0
 * Author:            INFINITUM FORM
 * Author URI:        https://infinitumform.com/
 * License:           GPL-2.0+
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       cf-geoplugin-gps
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      7.0
 * Requires Plugins:  cf-geoplugin
 * Network:           true
 *
 * Originally developed by Ivijan-Stefan Stipic.
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA  02110-1301  USA
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'CFGP_GPS_FILE' ) ) {
	return;
}

define( 'CFGP_GPS_FILE', __FILE__ );
require_once __DIR__ . '/constants.php';
require_once CFGP_GPS_CLASS . '/Requirements.php';
require_once CFGP_GPS_INC . '/Init.php';

CFGP_GPS_Init::run();

<?php
/**
 * Plugin Name: CalPlugin Event Calendar
 * Plugin URI: https://github.com/charlie409/CalPlugin
 * Description: An event calendar for WordPress with month, week, day, list, grid, masonry, carousel, and slider layouts.
 * Version: 1.2.0
 * Author: Charlie
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: calplugin
 * Requires at least: 6.0
 * Requires PHP: 7.4
 *
 * @package CalPlugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CALPLUGIN_VERSION', '1.2.0' );
define( 'CALPLUGIN_FILE', __FILE__ );
define( 'CALPLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CALPLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'CALPLUGIN_BASENAME', plugin_basename( __FILE__ ) );

require_once CALPLUGIN_DIR . 'includes/class-calplugin-strings.php';
require_once CALPLUGIN_DIR . 'includes/class-calplugin-events.php';
require_once CALPLUGIN_DIR . 'includes/class-calplugin-calendars.php';
require_once CALPLUGIN_DIR . 'includes/class-calplugin-import.php';
require_once CALPLUGIN_DIR . 'includes/class-calplugin-admin.php';
require_once CALPLUGIN_DIR . 'includes/class-calplugin-frontend.php';
require_once CALPLUGIN_DIR . 'includes/class-calplugin-plugin.php';

register_activation_hook( __FILE__, array( 'CalPlugin_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'CalPlugin_Plugin', 'deactivate' ) );

CalPlugin_Plugin::instance()->boot();

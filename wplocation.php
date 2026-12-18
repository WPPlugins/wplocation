<?php
/**
Plugin Name: WPLocation - Geolocation and Country Rules
Plugin URI: https://wplocation.com/
Version: 1.1.15
Requires at least: 6.4
Requires PHP: 7.4
Author: WPLocation
Author URI: https://wplocation.com/about/
Description: Show country-specific content using a locally configured geolocation database.
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html
Text Domain: wplocation
*/

/* Free is distributed through WordPress.org. Country data is supplied by the site owner. */


if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

// Define Constants
define('WPLOCATION_VERSION', '1.1.15');
// Paid extensions may detect the compatible Free API through this marker.
define('WPLOCATION_PRO_COMPAT', true);
define('WPLOCATION_COUNTRY_SOURCE_FILTER', true);
define('WPLOCATION_PLUGIN_FILE', __FILE__);
require_once 'lib/database.php';

// Including Required Files
require_once 'vendor/autoload.php';
require_once 'lib/country-list-array.php';
require_once 'lib/wplocation-functionfiles.php';
require_once 'lib/cache.php';
require_once 'lib/activity.php';
require_once 'lib/settings.php';
require_once 'lib/setup.php';
require_once 'lib/updater.php';
require_once 'lib/iso-to-country.php';
require_once 'lib/cloudflare.php';
require_once 'lib/handler-post.php';
require_once 'lib/rules.php';
require_once 'lib/block.php';
require_once 'lib/shortcode.php';
require_once 'lib/upgrade.php';
require_once 'lib/dashboard.php';

// Adding submenu in option menu
add_action ( 'admin_menu', 'wplocation_create_menu' );

?>

<?php
/**
 * Plugin Name:       Magna Review Booster
 * Description:       Ask customers how their visit went. Everyone can leave a public Google review or send you a private message, and you see the feedback in one inbox.
 * Version:           1.0.1
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Magna WebWorks
 * Author URI:        https://magnawebworks.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       magna-review-booster
 *
 * @package Magna_Review_Booster
 */

defined( 'ABSPATH' ) || exit;

define( 'MAGNA_RB_VERSION', '1.0.1' );
define( 'MAGNA_RB_DB_VERSION', '1' );
define( 'MAGNA_RB_FILE', __FILE__ );
define( 'MAGNA_RB_DIR', plugin_dir_path( __FILE__ ) );
define( 'MAGNA_RB_URL', plugin_dir_url( __FILE__ ) );

require_once MAGNA_RB_DIR . 'includes/class-magna-rb-settings.php';
require_once MAGNA_RB_DIR . 'includes/class-magna-rb-db.php';
require_once MAGNA_RB_DIR . 'includes/class-magna-rb-frontend.php';
require_once MAGNA_RB_DIR . 'includes/class-magna-rb-privacy.php';
require_once MAGNA_RB_DIR . 'includes/class-magna-rb-admin.php';

register_activation_hook( __FILE__, array( 'Magna_RB_DB', 'activate' ) );

add_action( 'plugins_loaded', array( 'Magna_RB_DB', 'maybe_upgrade' ) );
add_action( 'init', array( 'Magna_RB_Frontend', 'init' ) );
add_action( 'rest_api_init', array( 'Magna_RB_Frontend', 'register_rest' ) );
Magna_RB_Privacy::hooks();

if ( is_admin() ) {
	Magna_RB_Admin::hooks();
}

<?php
/**
 * Plugin Name: FalconDebugger
 * Plugin URI:  https://github.com/RichardTheuws/FalconDebugger
 * Description: Autonomous feedback-to-fix pipeline. Users report bugs via widget → CLI agent polls → Claude Code fixes → PR created automatically.
 * Version:     1.0.0
 * Author:      Richard Theuws
 * Author URI:  https://theuws.com
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: falcon-debugger
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * Network:     true
 *
 * Inspired by Joost de Valk's autonomous feedback pipeline at Rondo Club.
 * https://joost.blog/autonomous-feedback-to-fix/
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'FALCON_VERSION', '1.0.0' );
define( 'FALCON_PLUGIN_FILE', __FILE__ );
define( 'FALCON_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'FALCON_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Autoload includes.
$includes = [
    'includes/class-falcon-debugger.php',
    'includes/class-cpt.php',
    'includes/class-security.php',
    'includes/class-rest-api.php',
    'includes/class-admin.php',
    'includes/class-widget.php',
    'includes/class-polylang.php',
    'includes/class-wpml.php',
];

foreach ( $includes as $file ) {
    $path = FALCON_PLUGIN_DIR . $file;
    if ( file_exists( $path ) ) {
        require_once $path;
    }
}

/**
 * Boot the plugin.
 */
function falcon_debugger_init() {
    Falcon_Debugger::instance();
}
add_action( 'plugins_loaded', 'falcon_debugger_init' );

/**
 * Activation hook — network-aware.
 */
function falcon_debugger_activate( $network_wide ) {
    if ( is_multisite() && $network_wide ) {
        switch_to_blog( get_main_site_id() );
        Falcon_Security::generate_api_key();
        restore_current_blog();
    } else {
        Falcon_Security::generate_api_key();
    }
}
register_activation_hook( __FILE__, 'falcon_debugger_activate' );

/**
 * Deactivation hook.
 */
function falcon_debugger_deactivate() {
    // CPT has no public rewrite rules, no flush needed.
}
register_deactivation_hook( __FILE__, 'falcon_debugger_deactivate' );

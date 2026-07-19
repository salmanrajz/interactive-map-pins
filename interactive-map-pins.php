<?php
/**
 * Plugin Name: Interactive Map Pins
 * Plugin URI: https://github.com/salmanrajz/interactive-map-pins
 * Description: Add interactive map pins on any image. Pins and city names highlight on hover with smooth animations. Use shortcode [interactive_map] to display.
 * Version: 1.0.0
 * Author: Salman Ahmed
 * Author URI: https://github.com/salmanrajz
 * License: GPL-2.0-or-later
 * Text Domain: interactive-map-pins
 */

if (!defined('ABSPATH')) {
    exit;
}

define('IMP_VERSION', '1.0.0');
define('IMP_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('IMP_PLUGIN_URL', plugin_dir_url(__FILE__));

// Include admin, frontend, and dealers files
require_once IMP_PLUGIN_DIR . 'includes/class-imp-admin.php';
require_once IMP_PLUGIN_DIR . 'includes/class-imp-frontend.php';
require_once IMP_PLUGIN_DIR . 'includes/class-imp-dealers.php';

/**
 * Initialize the plugin.
 */
function imp_init() {
    if (is_admin()) {
        new IMP_Admin();
    }
    new IMP_Frontend();
    new IMP_Dealers();
}
add_action('plugins_loaded', 'imp_init');

/**
 * Activation hook — set default options.
 */
function imp_activate() {
    if (!get_option('imp_settings')) {
        update_option('imp_settings', array(
            'map_image' => '',
            'pins' => array(),
        ));
    }
    // Create dealers table
    require_once IMP_PLUGIN_DIR . 'includes/class-imp-dealers.php';
    IMP_Dealers::create_table();
}
register_activation_hook(__FILE__, 'imp_activate');

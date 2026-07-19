<?php
/**
 * Admin settings page for Interactive Map Pins.
 * Provides: image upload, click-to-place pin UI, city name + tooltip editor.
 */

if (!defined('ABSPATH')) {
    exit;
}

class IMP_Admin {

    public function __construct() {
        add_action('admin_menu', array($this, 'add_menu_page'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));
        add_action('wp_ajax_imp_save_settings', array($this, 'ajax_save_settings'));
    }

    /**
     * Register the admin menu page.
     */
    public function add_menu_page() {
        add_menu_page(
            __('Interactive Map Pins', 'interactive-map-pins'),
            __('Map Pins', 'interactive-map-pins'),
            'manage_options',
            'interactive-map-pins',
            array($this, 'render_page'),
            'dashicons-location',
            80
        );
    }

    /**
     * Enqueue admin scripts and styles.
     */
    public function enqueue_assets($hook) {
        if ($hook !== 'toplevel_page_interactive-map-pins') {
            return;
        }
        wp_enqueue_media();
        wp_enqueue_style('imp-admin-css', IMP_PLUGIN_URL . 'assets/css/admin.css', array(), IMP_VERSION);
        wp_enqueue_script('imp-admin-js', IMP_PLUGIN_URL . 'assets/js/admin.js', array('jquery'), IMP_VERSION, true);
        wp_localize_script('imp-admin-js', 'impAdmin', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('imp_save_nonce'),
            'settings' => $this->get_settings(),
        ));
    }

    /**
     * Get saved settings.
     */
    private function get_settings() {
        $defaults = array('map_image' => '', 'pins' => array());
        $settings = get_option('imp_settings', $defaults);
        return wp_parse_args($settings, $defaults);
    }

    /**
     * Render admin page.
     */
    public function render_page() {
        $settings = $this->get_settings();
        ?>
        <div class="wrap imp-admin-wrap">
            <h1><?php esc_html_e('Interactive Map Pins', 'interactive-map-pins'); ?></h1>
            <p class="description"><?php esc_html_e('Upload a map image, then click on it to place pins. Add a city name and tooltip for each pin.', 'interactive-map-pins'); ?></p>
            <p class="description"><?php esc_html_e('Shortcode:', 'interactive-map-pins'); ?> <code>[interactive_map]</code></p>

            <div class="imp-admin-controls">
                <button type="button" id="imp-upload-image" class="button button-primary">
                    <?php esc_html_e('Upload / Select Map Image', 'interactive-map-pins'); ?>
                </button>
                <button type="button" id="imp-save" class="button button-secondary">
                    <?php esc_html_e('Save Settings', 'interactive-map-pins'); ?>
                </button>
                <span id="imp-save-status"></span>
            </div>

            <div class="imp-editor-layout">
                <div class="imp-map-container" id="imp-map-container">
                    <?php if (!empty($settings['map_image'])) : ?>
                        <img id="imp-map-image" src="<?php echo esc_url($settings['map_image']); ?>" alt="Map">
                    <?php else : ?>
                        <div class="imp-placeholder">
                            <?php esc_html_e('No map image selected. Click "Upload / Select Map Image" to begin.', 'interactive-map-pins'); ?>
                        </div>
                    <?php endif; ?>
                    <div id="imp-pins-overlay"></div>
                </div>

                <div class="imp-pins-list">
                    <h3><?php esc_html_e('Pins', 'interactive-map-pins'); ?></h3>
                    <p class="description"><?php esc_html_e('Click on the map to add a pin. Edit city names below.', 'interactive-map-pins'); ?></p>
                    <div id="imp-pins-list-inner"></div>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * AJAX handler to save settings.
     */
    public function ajax_save_settings() {
        check_ajax_referer('imp_save_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $map_image = isset($_POST['map_image']) ? esc_url_raw(wp_unslash($_POST['map_image'])) : '';
        $pins_raw  = isset($_POST['pins']) ? wp_unslash($_POST['pins']) : '[]';
        $pins      = json_decode($pins_raw, true);

        if (!is_array($pins)) {
            $pins = array();
        }

        // Sanitize each pin
        $clean_pins = array();
        foreach ($pins as $pin) {
            $clean_pins[] = array(
                'id'      => sanitize_text_field($pin['id'] ?? uniqid('pin_')),
                'city'    => sanitize_text_field($pin['city'] ?? ''),
                'tooltip' => sanitize_text_field($pin['tooltip'] ?? ''),
                'x'       => floatval($pin['x'] ?? 0),
                'y'       => floatval($pin['y'] ?? 0),
                'link'    => esc_url_raw($pin['link'] ?? ''),
            );
        }

        update_option('imp_settings', array(
            'map_image' => $map_image,
            'pins'      => $clean_pins,
        ));

        wp_send_json_success('Saved');
    }
}

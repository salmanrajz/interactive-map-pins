<?php
/**
 * Dealers management for Interactive Map Pins.
 * Uses a custom database table to store dealer records per city.
 * Provides: admin sub-page for CRUD, AJAX endpoint for frontend filtering.
 */

if (!defined('ABSPATH')) {
    exit;
}

class IMP_Dealers {

    const TABLE_SUFFIX = 'imp_dealers';

    public function __construct() {
        add_action('admin_menu', array($this, 'add_submenu_page'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
        add_action('wp_ajax_imp_save_dealer', array($this, 'ajax_save_dealer'));
        add_action('wp_ajax_imp_delete_dealer', array($this, 'ajax_delete_dealer'));
        add_action('wp_ajax_imp_get_dealers', array($this, 'ajax_get_dealers'));
        add_action('wp_ajax_nopriv_imp_get_dealers', array($this, 'ajax_get_dealers'));
    }

    /**
     * Create the custom table on plugin activation.
     */
    public static function create_table() {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_SUFFIX;
        $charset = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            city VARCHAR(200) NOT NULL DEFAULT '',
            trade_type VARCHAR(100) NOT NULL DEFAULT '',
            shop_name VARCHAR(255) NOT NULL DEFAULT '',
            contact_number VARCHAR(50) NOT NULL DEFAULT '',
            address TEXT NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY city_idx (city)
        ) $charset;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    /**
     * Get the table name.
     */
    private function table() {
        global $wpdb;
        return $wpdb->prefix . self::TABLE_SUFFIX;
    }

    /**
     * Add admin submenu.
     */
    public function add_submenu_page() {
        add_submenu_page(
            'interactive-map-pins',
            __('Manage Dealers', 'interactive-map-pins'),
            __('Dealers', 'interactive-map-pins'),
            'manage_options',
            'imp-dealers',
            array($this, 'render_page')
        );
    }

    /**
     * Enqueue scripts on the dealers page.
     */
    public function enqueue_admin_assets($hook) {
        if ($hook !== 'map-pins_page_imp-dealers') {
            return;
        }
        wp_enqueue_style('imp-dealers-admin-css', IMP_PLUGIN_URL . 'assets/css/dealers-admin.css', array(), IMP_VERSION);
        wp_enqueue_script('imp-dealers-admin-js', IMP_PLUGIN_URL . 'assets/js/dealers-admin.js', array('jquery'), IMP_VERSION, true);

        // Get list of cities from pins
        $settings = get_option('imp_settings', array('pins' => array()));
        $cities = array();
        foreach (($settings['pins'] ?? array()) as $pin) {
            if (!empty($pin['city'])) {
                $cities[] = $pin['city'];
            }
        }
        $cities = array_unique($cities);
        sort($cities);

        wp_localize_script('imp-dealers-admin-js', 'impDealers', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('imp_dealers_nonce'),
            'cities'  => array_values($cities),
        ));
    }

    /**
     * Render the dealers admin page.
     */
    public function render_page() {
        global $wpdb;
        $dealers = $wpdb->get_results("SELECT * FROM {$this->table()} ORDER BY city ASC, shop_name ASC", ARRAY_A);
        ?>
        <div class="wrap imp-dealers-wrap">
            <h1><?php esc_html_e('Manage Dealers', 'interactive-map-pins'); ?></h1>
            <p class="description"><?php esc_html_e('Add dealers/retailers for each city. These display when a city is clicked on the map.', 'interactive-map-pins'); ?></p>

            <!-- Add new dealer form -->
            <div class="imp-dealer-form-wrap">
                <h3><?php esc_html_e('Add New Dealer', 'interactive-map-pins'); ?></h3>
                <form id="imp-add-dealer-form" class="imp-dealer-form">
                    <div class="imp-form-row">
                        <label><?php esc_html_e('City', 'interactive-map-pins'); ?></label>
                        <select id="imp-dealer-city" required>
                            <option value=""><?php esc_html_e('— Select City —', 'interactive-map-pins'); ?></option>
                        </select>
                    </div>
                    <div class="imp-form-row">
                        <label><?php esc_html_e('Trade Type', 'interactive-map-pins'); ?></label>
                        <input type="text" id="imp-dealer-trade-type" placeholder="e.g. Retailer, Distributor" required>
                    </div>
                    <div class="imp-form-row">
                        <label><?php esc_html_e('Shop Name', 'interactive-map-pins'); ?></label>
                        <input type="text" id="imp-dealer-shop-name" placeholder="Shop name" required>
                    </div>
                    <div class="imp-form-row">
                        <label><?php esc_html_e('Contact Number', 'interactive-map-pins'); ?></label>
                        <input type="text" id="imp-dealer-contact" placeholder="Phone number">
                    </div>
                    <div class="imp-form-row">
                        <label><?php esc_html_e('Address', 'interactive-map-pins'); ?></label>
                        <input type="text" id="imp-dealer-address" placeholder="Full address">
                    </div>
                    <button type="submit" class="button button-primary"><?php esc_html_e('Add Dealer', 'interactive-map-pins'); ?></button>
                    <span id="imp-dealer-status"></span>
                </form>
            </div>

            <!-- Existing dealers table -->
            <div class="imp-dealers-table-wrap">
                <h3><?php esc_html_e('All Dealers', 'interactive-map-pins'); ?> <span id="imp-dealer-count">(<?php echo count($dealers); ?>)</span></h3>
                <table class="widefat striped imp-dealers-table" id="imp-dealers-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('City', 'interactive-map-pins'); ?></th>
                            <th><?php esc_html_e('Trade Type', 'interactive-map-pins'); ?></th>
                            <th><?php esc_html_e('Shop Name', 'interactive-map-pins'); ?></th>
                            <th><?php esc_html_e('Contact', 'interactive-map-pins'); ?></th>
                            <th><?php esc_html_e('Address', 'interactive-map-pins'); ?></th>
                            <th><?php esc_html_e('Action', 'interactive-map-pins'); ?></th>
                        </tr>
                    </thead>
                    <tbody id="imp-dealers-tbody">
                        <?php if (empty($dealers)) : ?>
                            <tr class="imp-no-dealers"><td colspan="6"><?php esc_html_e('No dealers added yet.', 'interactive-map-pins'); ?></td></tr>
                        <?php else : ?>
                            <?php foreach ($dealers as $d) : ?>
                                <tr data-dealer-id="<?php echo esc_attr($d['id']); ?>">
                                    <td><?php echo esc_html($d['city']); ?></td>
                                    <td><?php echo esc_html($d['trade_type']); ?></td>
                                    <td><?php echo esc_html($d['shop_name']); ?></td>
                                    <td><?php echo esc_html($d['contact_number']); ?></td>
                                    <td><?php echo esc_html($d['address']); ?></td>
                                    <td><button class="button button-small imp-delete-dealer" data-id="<?php echo esc_attr($d['id']); ?>"><?php esc_html_e('Delete', 'interactive-map-pins'); ?></button></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php
    }

    /**
     * AJAX: Save a new dealer.
     */
    public function ajax_save_dealer() {
        check_ajax_referer('imp_dealers_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        global $wpdb;
        $data = array(
            'city'           => sanitize_text_field(wp_unslash($_POST['city'] ?? '')),
            'trade_type'     => sanitize_text_field(wp_unslash($_POST['trade_type'] ?? '')),
            'shop_name'      => sanitize_text_field(wp_unslash($_POST['shop_name'] ?? '')),
            'contact_number' => sanitize_text_field(wp_unslash($_POST['contact_number'] ?? '')),
            'address'        => sanitize_text_field(wp_unslash($_POST['address'] ?? '')),
        );

        if (empty($data['city']) || empty($data['shop_name'])) {
            wp_send_json_error('City and Shop Name are required.');
        }

        $wpdb->insert($this->table(), $data);
        $data['id'] = $wpdb->insert_id;

        wp_send_json_success($data);
    }

    /**
     * AJAX: Delete a dealer.
     */
    public function ajax_delete_dealer() {
        check_ajax_referer('imp_dealers_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        global $wpdb;
        $id = intval($_POST['dealer_id'] ?? 0);
        if (!$id) {
            wp_send_json_error('Invalid ID');
        }

        $wpdb->delete($this->table(), array('id' => $id), array('%d'));
        wp_send_json_success('Deleted');
    }

    /**
     * AJAX: Get dealers for a city (frontend).
     */
    public function ajax_get_dealers() {
        global $wpdb;
        $city = sanitize_text_field(wp_unslash($_GET['city'] ?? $_POST['city'] ?? ''));

        if (empty($city)) {
            wp_send_json_success(array('dealers' => array(), 'count' => 0));
        }

        $dealers = $wpdb->get_results($wpdb->prepare(
            "SELECT trade_type, city, shop_name, contact_number, address FROM {$this->table()} WHERE city = %s ORDER BY shop_name ASC",
            $city
        ), ARRAY_A);

        wp_send_json_success(array(
            'dealers' => $dealers,
            'count'   => count($dealers),
            'city'    => $city,
        ));
    }
}

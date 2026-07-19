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
        add_action('wp_ajax_imp_import_csv', array($this, 'ajax_import_csv'));
        add_action('wp_ajax_imp_clear_dealers', array($this, 'ajax_clear_dealers'));
        add_action('wp_ajax_imp_export_csv', array($this, 'ajax_export_csv'));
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
            province VARCHAR(200) NOT NULL DEFAULT '',
            trade_type VARCHAR(100) NOT NULL DEFAULT '',
            shop_name VARCHAR(255) NOT NULL DEFAULT '',
            contact_number VARCHAR(50) NOT NULL DEFAULT '',
            address TEXT NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY city_idx (city),
            KEY province_idx (province)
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

            <!-- CSV Import/Export section -->
            <div class="imp-import-section">
                <h3><?php esc_html_e('Bulk Import / Export', 'interactive-map-pins'); ?></h3>
                <p class="description">
                    <?php esc_html_e('Upload a CSV file to import dealers in bulk. The CSV should have columns: Dealer Name, Address, Contact-1, City (at minimum). Column names are matched automatically.', 'interactive-map-pins'); ?>
                </p>
                <div class="imp-import-row">
                    <form id="imp-csv-import-form" enctype="multipart/form-data" class="imp-import-form">
                        <input type="file" id="imp-csv-file" name="csv_file" accept=".csv,.txt" required>
                        <label class="imp-checkbox-label">
                            <input type="checkbox" id="imp-clear-existing" value="1">
                            <?php esc_html_e('Clear existing dealers before import', 'interactive-map-pins'); ?>
                        </label>
                        <button type="submit" class="button button-primary">
                            <?php esc_html_e('Import CSV', 'interactive-map-pins'); ?>
                        </button>
                        <span id="imp-import-status"></span>
                    </form>
                    <div class="imp-export-buttons">
                        <a href="<?php echo esc_url(admin_url('admin-ajax.php?action=imp_export_csv&nonce=' . wp_create_nonce('imp_dealers_nonce'))); ?>" class="button button-secondary">
                            <?php esc_html_e('Export CSV', 'interactive-map-pins'); ?>
                        </a>
                        <button type="button" id="imp-clear-all" class="button button-link-delete">
                            <?php esc_html_e('Clear All Dealers', 'interactive-map-pins'); ?>
                        </button>
                    </div>
                </div>
                <div id="imp-import-result" class="imp-import-result" style="display:none;"></div>
            </div>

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
                        <label><?php esc_html_e('Province', 'interactive-map-pins'); ?></label>
                        <input type="text" id="imp-dealer-province" placeholder="e.g. Punjab, Sindh, KPK">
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
                            <th><?php esc_html_e('Province', 'interactive-map-pins'); ?></th>
                            <th><?php esc_html_e('Trade Type', 'interactive-map-pins'); ?></th>
                            <th><?php esc_html_e('Shop Name', 'interactive-map-pins'); ?></th>
                            <th><?php esc_html_e('Contact', 'interactive-map-pins'); ?></th>
                            <th><?php esc_html_e('Address', 'interactive-map-pins'); ?></th>
                            <th><?php esc_html_e('Action', 'interactive-map-pins'); ?></th>
                        </tr>
                    </thead>
                    <tbody id="imp-dealers-tbody">
                        <?php if (empty($dealers)) : ?>
                            <tr class="imp-no-dealers"><td colspan="7"><?php esc_html_e('No dealers added yet.', 'interactive-map-pins'); ?></td></tr>
                        <?php else : ?>
                            <?php foreach ($dealers as $d) : ?>
                                <tr data-dealer-id="<?php echo esc_attr($d['id']); ?>">
                                    <td><?php echo esc_html($d['city']); ?></td>
                                    <td><?php echo esc_html($d['province'] ?? ''); ?></td>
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
            'province'       => sanitize_text_field(wp_unslash($_POST['province'] ?? '')),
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
            "SELECT trade_type, city, province, shop_name, contact_number, address FROM {$this->table()} WHERE city = %s ORDER BY shop_name ASC",
            $city
        ), ARRAY_A);

        wp_send_json_success(array(
            'dealers' => $dealers,
            'count'   => count($dealers),
            'city'    => $city,
        ));
    }

    /**
     * AJAX: Import dealers from CSV.
     * Expected CSV columns (flexible matching):
     *   Dealer Name / Shop Name → shop_name
     *   City → city
     *   Address → address
     *   Contact-1 / Contact Number / Phone → contact_number
     *   Trade Type / Province (optional) → trade_type
     */
    public function ajax_import_csv() {
        check_ajax_referer('imp_dealers_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        if (empty($_FILES['csv_file'])) {
            wp_send_json_error('No file uploaded.');
        }

        $file = $_FILES['csv_file'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            wp_send_json_error('Upload error: ' . $file['error']);
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, array('csv', 'txt'), true)) {
            wp_send_json_error('Only CSV files are accepted. Save your Excel as CSV first.');
        }

        $handle = fopen($file['tmp_name'], 'r');
        if (!$handle) {
            wp_send_json_error('Could not read the file.');
        }

        // Read header row
        $header = fgetcsv($handle);
        if (!$header) {
            fclose($handle);
            wp_send_json_error('CSV is empty or has no header row.');
        }

        // Normalize headers
        $header = array_map(function ($h) {
            return strtolower(trim(preg_replace('/[^a-z0-9]+/i', '_', $h), '_'));
        }, $header);

        // Map columns flexibly
        $col_map = $this->map_columns($header);
        if (empty($col_map['shop_name']) && empty($col_map['city'])) {
            fclose($handle);
            wp_send_json_error('Could not detect required columns. Need at least "Dealer Name" (or "Shop Name") and "City" columns.');
        }

        // Option: clear existing before import
        $clear_existing = !empty($_POST['clear_existing']) && $_POST['clear_existing'] === '1';
        if ($clear_existing) {
            global $wpdb;
            $wpdb->query("TRUNCATE TABLE {$this->table()}");
        }

        // Read rows and insert
        global $wpdb;
        $imported = 0;
        $skipped = 0;

        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) < 2) {
                $skipped++;
                continue;
            }

            $data = array(
                'shop_name'      => $this->get_col_value($row, $header, $col_map, 'shop_name'),
                'city'           => $this->get_col_value($row, $header, $col_map, 'city'),
                'province'       => $this->get_col_value($row, $header, $col_map, 'province'),
                'address'        => $this->get_col_value($row, $header, $col_map, 'address'),
                'contact_number' => $this->get_col_value($row, $header, $col_map, 'contact_number'),
                'trade_type'     => $this->get_col_value($row, $header, $col_map, 'trade_type'),
            );

            // Skip rows without city or shop name
            if (empty($data['city']) || empty($data['shop_name'])) {
                $skipped++;
                continue;
            }

            // Sanitize
            $data = array_map('sanitize_text_field', $data);

            $wpdb->insert($this->table(), $data);
            $imported++;
        }

        fclose($handle);

        // Get unique cities imported
        $cities = $wpdb->get_col("SELECT DISTINCT city FROM {$this->table()} ORDER BY city ASC");

        wp_send_json_success(array(
            'imported' => $imported,
            'skipped'  => $skipped,
            'total'    => $wpdb->get_var("SELECT COUNT(*) FROM {$this->table()}"),
            'cities'   => $cities,
            'message'  => sprintf('Imported %d dealers (%d rows skipped). Total dealers: %d across %d cities.',
                $imported, $skipped, $imported + ($clear_existing ? 0 : count($cities)), count($cities)),
        ));
    }

    /**
     * Map CSV header columns to our DB fields.
     */
    private function map_columns($header) {
        $map = array(
            'shop_name'      => null,
            'city'           => null,
            'province'       => null,
            'address'        => null,
            'contact_number' => null,
            'trade_type'     => null,
        );

        foreach ($header as $index => $col) {
            // Shop name
            if (preg_match('/dealer.?name|shop.?name|name/i', $col) && $map['shop_name'] === null) {
                $map['shop_name'] = $index;
            }
            // City
            if (preg_match('/^city$/i', $col)) {
                $map['city'] = $index;
            }
            // Province
            if (preg_match('/province|state|region/i', $col) && $map['province'] === null) {
                $map['province'] = $index;
            }
            // Address
            if (preg_match('/address/i', $col) && $map['address'] === null) {
                $map['address'] = $index;
            }
            // Contact (take first contact column)
            if (preg_match('/contact|phone|mobile/i', $col) && $map['contact_number'] === null) {
                $map['contact_number'] = $index;
            }
            // Trade type
            if (preg_match('/trade.?type|type|category/i', $col)) {
                $map['trade_type'] = $index;
            }
        }

        return $map;
    }

    /**
     * Get a column value from a CSV row using the column map.
     */
    private function get_col_value($row, $header, $col_map, $field) {
        $index = $col_map[$field] ?? null;
        if ($index === null || !isset($row[$index])) {
            return '';
        }
        return trim($row[$index]);
    }

    /**
     * AJAX: Clear all dealers (or by city).
     */
    public function ajax_clear_dealers() {
        check_ajax_referer('imp_dealers_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        global $wpdb;
        $city = sanitize_text_field(wp_unslash($_POST['city'] ?? ''));

        if (!empty($city)) {
            $deleted = $wpdb->delete($this->table(), array('city' => $city), array('%s'));
            wp_send_json_success(array('deleted' => $deleted, 'message' => "Deleted all dealers for $city."));
        } else {
            $wpdb->query("TRUNCATE TABLE {$this->table()}");
            wp_send_json_success(array('message' => 'All dealers cleared.'));
        }
    }

    /**
     * AJAX: Export all dealers as CSV (triggers download).
     */
    public function ajax_export_csv() {
        check_ajax_referer('imp_dealers_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }

        global $wpdb;
        $dealers = $wpdb->get_results("SELECT city, province, trade_type, shop_name, contact_number, address FROM {$this->table()} ORDER BY city ASC, shop_name ASC", ARRAY_A);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=dealers-export-' . date('Y-m-d') . '.csv');
        header('Pragma: no-cache');
        header('Expires: 0');

        $output = fopen('php://output', 'w');
        fputcsv($output, array('City', 'Province', 'Trade Type', 'Shop Name', 'Contact Number', 'Address'));
        foreach ($dealers as $d) {
            fputcsv($output, array_values($d));
        }
        fclose($output);
        exit;
    }
}

<?php
/**
 * Frontend rendering for Interactive Map Pins.
 * Registers the [interactive_map] shortcode and enqueues assets.
 */

if (!defined('ABSPATH')) {
    exit;
}

class IMP_Frontend {

    public function __construct() {
        add_shortcode('interactive_map', array($this, 'render_shortcode'));
        add_action('wp_enqueue_scripts', array($this, 'register_assets'));
    }

    /**
     * Register (but don't enqueue) assets — only load when shortcode is on page.
     */
    public function register_assets() {
        wp_register_style('imp-frontend-css', IMP_PLUGIN_URL . 'assets/css/frontend.css', array(), IMP_VERSION);
        wp_register_script('imp-frontend-js', IMP_PLUGIN_URL . 'assets/js/frontend.js', array(), IMP_VERSION, true);
    }

    /**
     * Render the shortcode output.
     */
    public function render_shortcode($atts) {
        $atts = shortcode_atts(array(
            'title'    => '',
            'subtitle' => '',
            'columns'  => '2',
        ), $atts, 'interactive_map');

        $settings = get_option('imp_settings', array('map_image' => '', 'pins' => array()));
        $map_image = $settings['map_image'] ?? '';
        $pins = $settings['pins'] ?? array();

        if (empty($map_image)) {
            return '<!-- Interactive Map Pins: No map image configured -->';
        }

        wp_enqueue_style('imp-frontend-css');
        wp_enqueue_script('imp-frontend-js');

        // Pass AJAX URL to frontend for dealer lookups
        wp_localize_script('imp-frontend-js', 'impFront', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
        ));

        ob_start();
        ?>
        <div class="imp-wrapper" data-columns="<?php echo esc_attr($atts['columns']); ?>">
            <?php if (!empty($atts['title'])) : ?>
                <h2 class="imp-title"><?php echo esc_html($atts['title']); ?></h2>
            <?php endif; ?>
            <?php if (!empty($atts['subtitle'])) : ?>
                <p class="imp-subtitle"><?php echo esc_html($atts['subtitle']); ?></p>
            <?php endif; ?>

            <div class="imp-layout">
                <!-- Map with pins -->
                <div class="imp-map-section">
                    <div class="imp-map-container">
                        <img class="imp-map-image" src="<?php echo esc_url($map_image); ?>" alt="<?php esc_attr_e('Coverage Map', 'interactive-map-pins'); ?>">
                        <div class="imp-pins">
                            <?php foreach ($pins as $pin) : ?>
                                <div class="imp-pin"
                                     data-pin-id="<?php echo esc_attr($pin['id']); ?>"
                                     data-city="<?php echo esc_attr($pin['city']); ?>"
                                     style="left: <?php echo esc_attr($pin['x']); ?>%; top: <?php echo esc_attr($pin['y']); ?>%;"
                                     aria-label="<?php echo esc_attr($pin['city']); ?>">
                                    <svg class="imp-pin-icon" viewBox="0 0 24 36" fill="none" xmlns="http://www.w3.org/2000/svg">
                                        <path d="M12 0C5.373 0 0 5.373 0 12c0 9 12 24 12 24s12-15 12-24c0-6.627-5.373-12-12-12z" fill="currentColor"/>
                                        <circle cx="12" cy="12" r="5" fill="#fff"/>
                                    </svg>
                                    <?php if (!empty($pin['tooltip'])) : ?>
                                        <span class="imp-pin-tooltip"><?php echo esc_html($pin['tooltip']); ?></span>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- City list -->
                <div class="imp-city-list">
                    <?php foreach ($pins as $pin) : ?>
                        <?php if (!empty($pin['city'])) : ?>
                            <a class="imp-city-item"
                               data-pin-id="<?php echo esc_attr($pin['id']); ?>"
                               data-city="<?php echo esc_attr($pin['city']); ?>"
                               <?php if (!empty($pin['link'])) : ?>
                                   href="<?php echo esc_url($pin['link']); ?>"
                               <?php else : ?>
                                   href="#" role="button"
                               <?php endif; ?>>
                                <svg class="imp-city-icon" viewBox="0 0 24 36" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M12 0C5.373 0 0 5.373 0 12c0 9 12 24 12 24s12-15 12-24c0-6.627-5.373-12-12-12z" fill="currentColor"/>
                                    <circle cx="12" cy="12" r="5" fill="#fff"/>
                                </svg>
                                <span class="imp-city-name"><?php echo esc_html($pin['city']); ?></span>
                            </a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Dealers table (shown on city click) -->
            <div class="imp-dealers-section" id="imp-dealers-section" style="display: none;">
                <div class="imp-dealers-header">
                    <h3 class="imp-dealers-title">
                        <span id="imp-dealers-city-name"></span>
                        <span class="imp-dealers-count" id="imp-dealers-count"></span>
                    </h3>
                    <button type="button" class="imp-dealers-close" id="imp-dealers-close" aria-label="<?php esc_attr_e('Close', 'interactive-map-pins'); ?>">&times;</button>
                </div>
                <div class="imp-dealers-table-wrap">
                    <table class="imp-dealers-table">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Trade Type', 'interactive-map-pins'); ?></th>
                                <th><?php esc_html_e('City', 'interactive-map-pins'); ?></th>
                                <th><?php esc_html_e('Province', 'interactive-map-pins'); ?></th>
                                <th><?php esc_html_e('Shop Name', 'interactive-map-pins'); ?></th>
                                <th><?php esc_html_e('Contact Number', 'interactive-map-pins'); ?></th>
                                <th><?php esc_html_e('Address', 'interactive-map-pins'); ?></th>
                            </tr>
                        </thead>
                        <tbody id="imp-dealers-tbody">
                        </tbody>
                    </table>
                    <div class="imp-dealers-loading" id="imp-dealers-loading" style="display: none;">
                        <?php esc_html_e('Loading dealers...', 'interactive-map-pins'); ?>
                    </div>
                    <div class="imp-dealers-empty" id="imp-dealers-empty" style="display: none;">
                        <?php esc_html_e('No dealers found for this city.', 'interactive-map-pins'); ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}

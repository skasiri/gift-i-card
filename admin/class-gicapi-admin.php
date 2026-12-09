<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * The admin-specific functionality of the plugin.
 *
 * @link       https://gift-i-card.com
 * @since      1.0.0
 *
 * @package    GICAPI
 * @subpackage GICAPI/admin
 */

/**
 * The admin-specific functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the admin-specific stylesheet and JavaScript.
 *
 * @package    GICAPI
 * @subpackage GICAPI/admin
 * @author     Gift-i-Card <info@gift-i-card.com>
 */
class GICAPI_Admin
{
    /**
     * The ID of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $plugin_name    The ID of this plugin.
     */
    private $plugin_name;

    /**
     * The version of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $version    The current version of this plugin.
     */
    private $version;

    /**
     * Initialize the class and set its properties.
     *
     * @since    1.0.0
     * @param      string    $plugin_name       The name of this plugin.
     * @param      string    $version    The version of this plugin.
     */
    public function __construct($plugin_name, $version)
    {
        $this->plugin_name = $plugin_name;
        $this->version = $version;

        add_action('admin_menu', array($this, 'add_plugin_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_styles'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_order_admin_assets'));
        add_action('admin_notices', array($this, 'display_connection_status'));
        add_action('wp_ajax_gicapi_force_refresh_token', array($this, 'ajax_force_refresh_token'));
        add_action('wp_ajax_gicapi_map_variant', array($this, 'ajax_map_variant'));
    }

    /**
     * Register the stylesheets for the admin area.
     *
     * @since    1.0.0
     */
    public function enqueue_styles()
    {
        // Only load styles on plugin pages
        if (!$this->is_plugin_page()) {
            return;
        }

        // Register and enqueue admin CSS
        wp_register_style(
            'gicapi-admin',
            plugin_dir_url(__FILE__) . 'css/gicapi-admin.css',
            array(),
            $this->version,
            'all'
        );
        wp_enqueue_style('gicapi-admin');

        // Register and enqueue Select2 CSS
        wp_register_style(
            'gicapi-select2',
            plugin_dir_url(__FILE__) . 'css/select2.min.css',
            array(),
            '4.1.0',
            'all'
        );
        wp_enqueue_style('gicapi-select2');
    }

    /**
     * Register the JavaScript for the admin area.
     *
     * @since    1.0.0
     */
    public function enqueue_scripts()
    {
        // Only load scripts on plugin pages
        if (!$this->is_plugin_page()) {
            return;
        }

        // Register and enqueue admin JS
        wp_register_script(
            'gicapi-admin',
            plugin_dir_url(__FILE__) . 'js/gicapi-admin.js',
            array('jquery'),
            $this->version,
            false
        );
        wp_enqueue_script('gicapi-admin');

        // Register and enqueue Select2 JS
        wp_register_script(
            'gicapi-select2',
            plugin_dir_url(__FILE__) . 'js/select2.min.js',
            array('jquery'),
            '4.1.0',
            true
        );
        wp_enqueue_script('gicapi-select2');

        // Register and enqueue public JS for admin area (for gift card buttons)
        wp_register_script(
            'gicapi-public-admin',
            plugin_dir_url(dirname(__FILE__)) . 'public/js/gicapi-public.js',
            array('jquery'),
            $this->version,
            false
        );
        wp_enqueue_script('gicapi-public-admin');

        // Localize public script for AJAX
        wp_localize_script('gicapi-public-admin', 'gicapi_ajax', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('gicapi_create_order_manually')
        ));

        // Prepare parameters for JavaScript, including nonces and localized text
        $script_params = array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('gicapi_admin_nonce'),
            'force_refresh_token_nonce' => wp_create_nonce('gicapi_force_refresh_token_action'),
            'map_variant_nonce' => wp_create_nonce('gicapi_map_variant'),
            'view_products_nonce' => wp_create_nonce('gicapi_view_products'),
            'manual_update_orders_nonce' => wp_create_nonce('gicapi_manual_update_orders'),
            'manual_sync_products_nonce' => wp_create_nonce('gicapi_manual_sync_products'),
            'reschedule_cron_nonce' => wp_create_nonce('gicapi_reschedule_cron'),
            'check_repair_cron_nonce' => wp_create_nonce('gicapi_check_repair_cron'),
            'add_mapping_nonce' => wp_create_nonce('gicapi_add_mapping'),
            'remove_mapping_nonce' => wp_create_nonce('gicapi_remove_mapping'),
            'create_simple_product_nonce' => wp_create_nonce('gicapi_create_simple_product'),
            'create_variable_product_nonce' => wp_create_nonce('gicapi_create_variable_product'),
            'get_variants_for_variable_product_nonce' => wp_create_nonce('gicapi_get_variants_for_variable_product'),
            'check_sku_uniqueness_nonce' => wp_create_nonce('gicapi_check_sku_uniqueness'),
            'search_products_nonce' => wp_create_nonce('gicapi_search_products'),
            'save_variant_price_sync_nonce' => wp_create_nonce('gicapi_save_variant_price_sync'),
            'save_product_price_sync_nonce' => wp_create_nonce('gicapi_save_product_price_sync'),
            'save_product_stock_sync_nonce' => wp_create_nonce('gicapi_save_product_stock_sync'),
            'text_refreshing_token' => __('Refreshing token...', 'gift-i-card'),
            'text_error_unknown' => __('An unknown error occurred.', 'gift-i-card'),
            'text_error_server_communication' => __('Error communicating with server: ', 'gift-i-card'),
            'text_search_product' => __('Search for a product...', 'gift-i-card'),
            'text_select_product' => __('Please select a product', 'gift-i-card'),
            'text_error_mapping' => __('Error adding mapping', 'gift-i-card'),
            'text_confirm_remove' => __('Are you sure you want to remove this mapping?', 'gift-i-card'),
            'text_error_removing' => __('Error removing mapping', 'gift-i-card'),
            'text_confirm_create_product' => __('Are you sure you want to create a simple product for this variant?', 'gift-i-card'),
            'text_error_creating_product' => __('Error creating simple product', 'gift-i-card'),
            'text_error_creating_variable_product' => __('Error creating variable product', 'gift-i-card'),
            'text_product_name_required' => __('Product name is required', 'gift-i-card'),
            'text_product_sku_required' => __('Product SKU is required', 'gift-i-card'),
            'text_product_price_required' => __('Valid product price is required', 'gift-i-card'),
            'text_at_least_one_variant' => __('At least one variant must be selected', 'gift-i-card'),
            'text_variant_name_required' => __('Variant name is required for all selected variants', 'gift-i-card'),
            'text_variant_price_required' => __('Valid variant price is required for all selected variants', 'gift-i-card'),
            'text_loading_variants' => __('Loading variants...', 'gift-i-card'),
            'text_select_all' => __('Select All', 'gift-i-card'),
            'text_variant_name' => __('Name:', 'gift-i-card'),
            'text_variant_price' => __('Price:', 'gift-i-card'),
            'text_variant_value' => __('Value:', 'gift-i-card'),
            'text_variation_sku' => __('Variation SKU:', 'gift-i-card'),
            'text_placeholder_variation_sku' => __('e.g., VAR-001', 'gift-i-card'),
            'text_error_loading_variants' => __('Error loading variants.', 'gift-i-card'),
            'text_updating' => __('Updating...', 'gift-i-card'),
            'text_error_updating' => __('An error occurred while updating orders.', 'gift-i-card'),
            'text_update_orders' => __('Update Pending/Processing Orders Now', 'gift-i-card'),
            'text_syncing' => __('Syncing...', 'gift-i-card'),
            'text_error_syncing' => __('An error occurred while syncing products.', 'gift-i-card'),
            'text_sync_products' => __('Sync All Products Now', 'gift-i-card'),
            'text_rescheduling' => __('Rescheduling...', 'gift-i-card'),
            'text_error_rescheduling' => __('An error occurred while rescheduling cron job.', 'gift-i-card'),
            'text_reschedule_cron' => __('Reschedule Cron Job', 'gift-i-card'),
            'text_checking' => __('Checking...', 'gift-i-card'),
            'text_error_checking' => __('An error occurred while checking cron job.', 'gift-i-card'),
            'text_check_repair_cron' => __('Check & Repair Cron Job', 'gift-i-card')
        );

        // انتقال پارامترها به اسکریپت gicapi-admin
        wp_localize_script('gicapi-admin', 'gicapi_admin_params', $script_params);
    }

    public function add_plugin_admin_menu()
    {
        $api = GICAPI_API::get_instance();
        $response = $api->get_balance();
        $is_connected = ($response && isset($response['success']) && $response['success']);

        $menu_title = $is_connected ?
            'Gift-i-Card <span class="update-plugins count-1"><span class="update-count">LIVE</span></span>' :
            'Gift-i-Card';

        add_menu_page(
            'Gift-i-Card Settings',
            $menu_title,
            'manage_options',
            $this->plugin_name,
            array($this, 'display_plugin_setup_page'),
            'dashicons-tickets-alt',
            56
        );

        add_submenu_page(
            $this->plugin_name,
            'Products',
            'Products',
            'manage_options',
            $this->plugin_name . '-products',
            array($this, 'display_plugin_products_page')
        );
    }

    public function display_connection_status()
    {
        // Only show on plugin pages
        $screen = get_current_screen();

        // Safely get the page parameter for display purposes
        $current_page = '';
        if (isset($_GET['page'])) {
            // For display purposes, we can safely use the page parameter
            // as it's only used to determine if we're on a plugin page
            $current_page = sanitize_text_field(wp_unslash($_GET['page']));
        }

        // Check if we're on a plugin page
        $is_plugin_page = false;
        if ($screen && strpos($screen->id, 'gift-i-card') !== false) {
            $is_plugin_page = true;
        }
        if (strpos($current_page, 'gift-i-card') !== false) {
            $is_plugin_page = true;
        }

        // If not on plugin page, don't show the notice
        if (!$is_plugin_page) {
            return;
        }

        $api = GICAPI_API::get_instance();
        $response = $api->get_balance();
        // echo 'response: ' . json_encode($response);
        $is_connected = ($response && isset($response['currency']) && $response['currency']);

        if ($is_connected) {
            $balance = number_format($response['balance'], 0, '.', ',');
            $currency = $response['currency'];
            echo '<div class="notice notice-success is-dismissible">
                <p>Gift-i-Card API: <strong style="color: green;">' . esc_html__('Connected', 'gift-i-card') . '</strong> | ' . esc_html__('Balance', 'gift-i-card') . ': <strong>' . esc_html($balance) . ' ' . esc_html($currency) . '</strong></p>
            </div>';
        } else {
            echo '<div class="notice notice-error is-dismissible">
                <p>Gift-i-Card API: <strong style="color: red;">' . esc_html__('Disconnected', 'gift-i-card') . '</strong></p>
            </div>';
        }
    }

    public function register_settings()
    {
        register_setting('gicapi_settings', 'gicapi_base_url', array(
            'type' => 'string',
            'sanitize_callback' => array($this, 'sanitize_base_url')
        ));
        register_setting('gicapi_settings', 'gicapi_consumer_key', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ));
        register_setting('gicapi_settings', 'gicapi_consumer_secret', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ));
        register_setting('gicapi_settings', 'gicapi_complete_orders', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ));
        // register_setting('gicapi_settings', 'gicapi_ignore_other_orders');
        register_setting('gicapi_settings', 'gicapi_add_to_email', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ));
        register_setting('gicapi_settings', 'gicapi_add_to_order_details', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ));
        register_setting('gicapi_settings', 'gicapi_add_to_thank_you', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ));

        // New order processing settings
        register_setting('gicapi_settings', 'gicapi_enable', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ));
        register_setting('gicapi_settings', 'gicapi_gift_i_card_create_order_status', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ));
        register_setting('gicapi_settings', 'gicapi_gift_i_card_confirm_order_status', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ));
        register_setting('gicapi_settings', 'gicapi_auto_complete_orders', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ));
        register_setting('gicapi_settings', 'gicapi_change_failed_status', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ));
        register_setting('gicapi_settings', 'gicapi_failed_status', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ));
        register_setting('gicapi_settings', 'gicapi_hook_priority', array(
            'type' => 'integer',
            'default' => 10,
            'sanitize_callback' => array($this, 'sanitize_hook_priority')
        ));

        // Cron job settings
        register_setting('gicapi_settings', 'gicapi_enable_cron_updates', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ));
        register_setting('gicapi_settings', 'gicapi_cron_interval', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ));
        register_setting('gicapi_settings', 'gicapi_change_cancelled_status', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ));
        register_setting('gicapi_settings', 'gicapi_cancelled_status', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ));

        // Products synchronization settings
        register_setting('gicapi_settings', 'gicapi_products_sync_enabled', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ));
        register_setting('gicapi_settings', 'gicapi_products_sync_interval', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ));
        register_setting('gicapi_settings', 'gicapi_instant_status', array(
            'type' => 'string',
            'default' => 'no_change',
            'sanitize_callback' => 'sanitize_text_field'
        ));
        register_setting('gicapi_settings', 'gicapi_manual_status', array(
            'type' => 'string',
            'default' => 'no_change',
            'sanitize_callback' => 'sanitize_text_field'
        ));
        register_setting('gicapi_settings', 'gicapi_outofstock_status', array(
            'type' => 'string',
            'default' => 'no_change',
            'sanitize_callback' => 'sanitize_text_field'
        ));
        register_setting('gicapi_settings', 'gicapi_deleted_status', array(
            'type' => 'string',
            'default' => 'no_change',
            'sanitize_callback' => 'sanitize_text_field'
        ));
        register_setting('gicapi_settings', 'gicapi_auto_sync_enabled', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ));
        register_setting('gicapi_settings', 'gicapi_sync_batch_size', array(
            'type' => 'integer',
            'sanitize_callback' => array($this, 'sanitize_sync_batch_size')
        ));

        // Price sync settings
        register_setting('gicapi_settings', 'gicapi_price_sync_enabled', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ));
        register_setting('gicapi_settings', 'gicapi_default_profit_margin', array(
            'type' => 'float',
            'sanitize_callback' => array($this, 'sanitize_profit_margin')
        ));
        register_setting('gicapi_settings', 'gicapi_profit_margin_type', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ));

        // Stock sync settings
        register_setting('gicapi_settings', 'gicapi_stock_sync_enabled', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ));
    }

    public function sanitize_profit_margin($margin)
    {
        $margin = floatval($margin);
        return max(0, $margin); // Ensure margin is not negative
    }

    public function sanitize_sync_batch_size($size)
    {
        $size = intval($size);
        return max(1, min(50, $size)); // Ensure size is between 1 and 50
    }

    public function sanitize_base_url($url)
    {
        $url = trim((string) $url);
        $url = esc_url_raw($url);
        $url = rtrim($url, '/');

        if ($url === '') {
            return '';
        }

        $notices = array();

        // Legacy WordPress REST prefix is intentionally 404 on the Gifticard API.
        if (stripos($url, '/wp-json') !== false) {
            $url = preg_replace('#/wp-json(?:/api)?#i', '', $url);
            $url = rtrim($url, '/');
            $notices[] = __('Removed legacy /wp-json path from Base URL. Gifticard API uses /v1 directly.', 'gift-i-card');
        }

        // Normalize older /api/v1 mounts to /v1.
        if (preg_match('#/api/v1$#i', $url)) {
            $url = preg_replace('#/api/v1$#i', '/v1', $url);
            $notices[] = __('Normalized Base URL from /api/v1 to /v1.', 'gift-i-card');
        }

        if (!preg_match('#/v1$#i', $url)) {
            $url = $url . '/v1';
            $notices[] = __('Appended /v1 to Base URL. Example: https://api.gifticard.ir/v1', 'gift-i-card');
        }

        foreach ($notices as $notice) {
            add_settings_error(
                'gicapi_base_url',
                'gicapi_base_url_normalized',
                $notice,
                'updated'
            );
        }

        return rtrim($url, '/');
    }

    public function sanitize_hook_priority($priority)
    {
        $priority = intval($priority);
        return max(1, min(100, $priority)); // Ensure priority is between 1 and 100
    }

    public function sanitize_sync_interval($interval)
    {
        $interval = intval($interval);
        return max(30, min(1440, $interval)); // Ensure interval is between 30 and 1440 minutes
    }

    /**
     * Generate nonce for admin page access
     *
     * @param string $action The action name for the nonce
     * @return string The nonce value
     */
    public function get_admin_nonce($action)
    {
        return wp_create_nonce($action);
    }

    /**
     * Check if current admin page is a plugin page
     *
     * @return bool True if current page is a plugin page
     */
    private function is_plugin_page()
    {
        $screen = get_current_screen();

        // Check if we're on a plugin page by screen ID
        if ($screen && strpos($screen->id, 'gift-i-card') !== false) {
            return true;
        }

        // Check if we're on a plugin page by page parameter
        if (isset($_GET['page'])) {
            $current_page = sanitize_text_field(wp_unslash($_GET['page']));
            if (strpos($current_page, 'gift-i-card') !== false) {
                return true;
            }
        }

        return false;
    }

    public function display_plugin_setup_page()
    {
        // Determine connection status to pass to the view
        $api = GICAPI_API::get_instance();
        $response = $api->get_balance();
        // Use the same logic as in display_connection_status for consistency
        // Assuming 'balance' key indicates successful connection and contains balance.
        // If 'success' => true is the indicator, adjust accordingly.
        $is_connected = ($response && isset($response['balance']) && is_numeric($response['balance']));

        include_once 'partials/gicapi-admin-display.php'; // $is_connected will be available in this partial
    }

    public function display_plugin_products_page()
    {
        // Get parameters safely - nonce verification is handled in the partial files
        $category_sku = isset($_GET['category']) ? sanitize_text_field(wp_unslash($_GET['category'])) : '';
        $product_sku = isset($_GET['product']) ? sanitize_text_field(wp_unslash($_GET['product'])) : '';

        // echo 'product_sku: ' . $product_sku . '<br>';
        // echo 'category_sku: ' . $category_sku . '<br>';

        if ($product_sku) {
            include_once plugin_dir_path(__FILE__) . 'partials/gicapi-variants-display.php';
        } elseif ($category_sku) {
            include_once plugin_dir_path(__FILE__) . 'partials/gicapi-products-display.php';
        } else {
            include_once plugin_dir_path(__FILE__) . 'partials/gicapi-categories-display.php';
        }
    }

    /**
     * Syncs items from an API response with local WordPress posts.
     * Updates existing posts, creates new ones, and marks missing posts as deleted.
     *
     * @param array    $api_items The array of items from the API.
     * @param string   $post_type The post type to sync.
     * @param string   $sku_meta_key The meta key storing the unique SKU.
     * @param callable $map_api_to_post_args_callback A callback function that takes an API item and an optional parent ID,
     *                                                and returns an array: [$post_args, $meta_input].
     * @param string|null $parent_meta_key Optional. The meta key on the post type that links to a parent post.
     * @param int|null    $parent_id Optional. The ID of the parent post if syncing child items.
     */
    private function sync_items($api_items, $post_type, $sku_meta_key, $map_api_to_post_args_callback, $parent_meta_key = null, $parent_sku = null)
    {
        $processed_skus = [];
        $local_items_query_args = [
            'post_type' => $post_type,
            'posts_per_page' => -1,
            'meta_query' => [
                'relation' => 'AND',
                [
                    'key' => $sku_meta_key,
                    'compare' => 'EXISTS'
                ]
            ],
            'fields' => 'ids' // We only need IDs and then get meta
        ];

        if ($parent_meta_key && $parent_sku) {
            $local_items_query_args['meta_query'][] = [
                'key' => $parent_meta_key,
                'value' => $parent_sku,
                'compare' => '='
            ];
        }

        $local_items_query = new WP_Query($local_items_query_args);
        $local_items_by_sku = [];
        if ($local_items_query->have_posts()) {
            foreach ($local_items_query->posts as $local_post_id) {
                $sku = get_post_meta($local_post_id, $sku_meta_key, true);
                if ($sku) {
                    // Trim the SKU from local meta
                    $local_items_by_sku[trim($sku)] = $local_post_id;
                }
            }
        }
        wp_reset_postdata();

        if (!is_array($api_items)) {
            // Ensure it's an array to prevent errors
        }

        foreach ($api_items as $api_item) {
            list($post_args_base, $meta_input_base) = call_user_func($map_api_to_post_args_callback, $api_item, $parent_sku);

            // Trim the SKU from API item's mapped meta
            $sku_value = isset($meta_input_base[$sku_meta_key]) ? trim($meta_input_base[$sku_meta_key]) : null;

            if (!$sku_value) { // Skip if SKU is not present or empty after trim
                continue;
            }
            $processed_skus[] = $sku_value;

            $post_args = array_merge($post_args_base, [
                'post_type'   => $post_type,
                'post_status' => 'publish',
            ]);

            $meta_input = $meta_input_base;
            // Ensure the SKU in meta_input is also trimmed for consistency if it's re-saved
            if (isset($meta_input[$sku_meta_key])) {
                $meta_input[$sku_meta_key] = $sku_value;
            }

            if (isset($local_items_by_sku[$sku_value])) {
                // Update existing
                $post_id_to_update = $local_items_by_sku[$sku_value];
                $post_args['ID'] = $post_id_to_update;
                wp_update_post(wp_slash($post_args)); // wp_slash for data from external source before DB
                foreach ($meta_input as $key => $value) {
                    update_post_meta($post_id_to_update, $key, wp_slash($value));
                }
                delete_post_meta($post_id_to_update, '_gicapi_is_deleted');
            } else {
                // Insert new
                $new_post_id = wp_insert_post(wp_slash($post_args));
                if (!is_wp_error($new_post_id)) {
                    foreach ($meta_input as $key => $value) {
                        add_post_meta($new_post_id, $key, wp_slash($value), true);
                    }
                    delete_post_meta($new_post_id, '_gicapi_is_deleted');
                }
            }
        }

        // Mark local items not in API response as deleted
        foreach ($local_items_by_sku as $sku => $local_post_id_to_check) {
            if (!in_array($sku, $processed_skus)) {
                update_post_meta($local_post_id_to_check, '_gicapi_is_deleted', 'true');
            }
        }
    }

    /**
     * Helper function to delete ALL posts of a specific type.
     *
     * @param string $post_type Post type to delete.
     */
    private function delete_all_posts($post_type)
    {
        $post_ids = get_posts(array(
            'post_type' => $post_type,
            'posts_per_page' => -1,
            'post_status' => 'any', // Include trashed posts if any
            'fields' => 'ids', // Only get IDs for efficiency
        ));

        if (!empty($post_ids)) {
            foreach ($post_ids as $post_id) {
                wp_delete_post($post_id, true); // Force delete
            }
        }
    }

    /**
     * Helper function to get product IDs based on category ID.
     *
     * @param int $category_id The category post ID.
     * @return array Array of product post IDs.
     */
    // private function get_product_ids_by_category($category_id) {
    //    // ... (code is now commented out or removed as it's not directly used in the simplified delete logic)
    // }

    /**
     * Handles the AJAX request to force refresh the API token.
     */
    public function ajax_force_refresh_token()
    {
        // Verify the nonce for security
        check_ajax_referer('gicapi_force_refresh_token_action', '_ajax_nonce');

        // Check user capabilities
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('You do not have permission to perform this action.', 'gift-i-card')), 403);
            return;
        }

        $api = GICAPI_API::get_instance();
        $new_token = $api->force_refresh_token();

        if ($new_token) {
            // Optionally, you can try to verify the new token by making a quick call, e.g., get_balance
            wp_send_json_success(array('message' => __('Token refreshed successfully. Please refresh the page or save the settings to see the new connection status.', 'gift-i-card')));
        } else {
            wp_send_json_error(array('message' => __('Error refreshing token. Please check the API settings and try again.', 'gift-i-card')));
        }
    }



    public function ajax_map_variant()
    {
        // Verify nonce for security
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'gicapi_map_variant')) {
            wp_send_json_error(__('Security check failed. Please try again.', 'gift-i-card'));
            return;
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('You do not have permission to perform this action.', 'gift-i-card'));
            return;
        }

        $wc_product_id = isset($_POST['wc_product_id']) ? absint(wp_unslash($_POST['wc_product_id'])) : 0;
        $gic_variant_id = isset($_POST['gic_variant_id']) ? sanitize_text_field(wp_unslash($_POST['gic_variant_id'])) : '';

        if (!$wc_product_id || !$gic_variant_id) {
            wp_send_json_error(__('Invalid product or variant ID.', 'gift-i-card'));
            return;
        }

        update_post_meta($gic_variant_id, '_gicapi_mapped_wc_product_id', $wc_product_id);
        wp_send_json_success(__('Variant mapped successfully.', 'gift-i-card'));
    }

    public function enqueue_order_admin_assets($hook)
    {
        global $pagenow;
        // فقط در صفحه ویرایش سفارش ووکامرس
        if ($pagenow === 'post.php' && isset($_GET['post'])) {
            $post_id = intval($_GET['post']);
            if (get_post_type($post_id) === 'shop_order') {
                wp_enqueue_style('gicapi-order-admin', plugin_dir_url(__FILE__) . 'css/gicapi-order-admin.css', [], $this->version);
                wp_enqueue_script('gicapi-order-admin', plugin_dir_url(__FILE__) . 'js/gicapi-order-admin.js', ['jquery'], $this->version, true);
                // پارامتر ajaxurl و nonce را برای اسکریپت ارسال کن
                wp_localize_script('gicapi-order-admin', 'gicapi_ajax', [
                    'ajaxurl' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('gicapi_create_order_manually')
                ]);
            }
        }
    }
}

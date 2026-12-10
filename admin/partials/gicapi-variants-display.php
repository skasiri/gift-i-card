<?php

/**
 * Displays the variants table for a selected product.
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin name for this file
$plugin_name = 'gift-i-card';

$category_sku = isset($_GET['category']) ? sanitize_text_field(wp_unslash($_GET['category'])) : '';
$product_sku = isset($_GET['product']) ? sanitize_text_field(wp_unslash($_GET['product'])) : '';

// Get product info from API
$api = GICAPI_API::get_instance();

// Get category info from API
$categories = $api->get_categories();
$category_name = __('Unknown Category', 'gift-i-card');

if (!is_wp_error($categories)) {
    foreach ($categories as $cat) {
        if ($cat['sku'] === $category_sku) {
            $category_name = $cat['name'];
            break;
        }
    }
}

// Build from admin.php so current product/paged query args are not kept in the breadcrumb.
$products_page_url = add_query_arg(
    array(
        'page' => $plugin_name . '-products',
        'category' => $category_sku,
    ),
    admin_url('admin.php')
);
$categories_page_url = admin_url('admin.php?page=' . $plugin_name . '-products');

// Get variants from API first (needed for fallback)
$variants = $api->get_variants($product_sku);

// Get product name from API products list
$product_name = __('Unknown Product', 'gift-i-card');
$found_product = false;
$unknown_product_text = __('Unknown Product', 'gift-i-card');

// Try to find product in first few pages
for ($page = 1; $page <= 5 && !$found_product; $page++) {
    $products_response = $api->get_products($category_sku, $page, 20); // Get 20 products per page
    if ($products_response && isset($products_response['products']) && is_array($products_response['products'])) {
        foreach ($products_response['products'] as $product) {
            if (isset($product['sku']) && $product['sku'] === $product_sku) {
                $product_name = isset($product['name']) ? $product['name'] : $unknown_product_text;
                $found_product = true;
                break;
            }
        }
        // If no more products, stop searching
        if (empty($products_response['products'])) {
            break;
        }
    } else {
        // If API returns error, stop searching
        break;
    }
}

// Fallback: Extract product name from first variant if not found in products list
if (!$found_product && !empty($variants) && isset($variants[0])) {
    $value = isset($variants[0]['value']) ? $variants[0]['value'] : '';
    $variant_name = isset($variants[0]['name']) ? $variants[0]['name'] : '';
    if ($value && $variant_name) {
        // Try to extract product name by removing value from variant name
        $product_name = str_replace($value . ' - ', '', $variant_name);
        // If replacement didn't work, try other patterns
        if ($product_name === $variant_name) {
            $product_name = str_replace(' - ' . $value, '', $variant_name);
        }
        if ($product_name === $variant_name) {
            $product_name = str_replace($value, '', $variant_name);
            $product_name = trim(str_replace(' -', '', $product_name));
        }
    }
}

if (!$variants) {
    echo '<div class="notice notice-error"><p>' . esc_html__('Error fetching variants from API', 'gift-i-card') . '</p></div>';
    return;
}

if (empty($variants)) {
    echo '<div class="wrap gicapi-admin-page">';
    echo '<h1>' . esc_html__('No variants found for this product.', 'gift-i-card') . '</h1>';
    echo '</div>';
    return;
}
?>

<div class="wrap gicapi-admin-page">
    <h1>
        <a href="<?php echo esc_url($categories_page_url); ?>"><?php echo esc_html(get_admin_page_title()); ?></a> &raquo;
        <a href="<?php echo esc_url($products_page_url); ?>"><?php echo esc_html($category_name); ?></a> &raquo;
        <?php echo esc_html($product_name); ?> - <?php esc_html_e('Variants', 'gift-i-card'); ?>
    </h1>

    <div class="gicapi-page-actions">
        <button type="button" class="button button-primary gicapi-create-variable-product" data-category-sku="<?php echo esc_attr($category_sku); ?>" data-product-sku="<?php echo esc_attr($product_sku); ?>" data-product-name="<?php echo esc_attr($product_name); ?>">
            <?php esc_html_e('Create Variable Product', 'gift-i-card'); ?>
        </button>
    </div>

    <table class="wp-list-table widefat fixed striped table-view-list posts">
        <thead>
            <tr>
                <th scope="col" class="manage-column column-title column-primary"><?php esc_html_e('Name', 'gift-i-card'); ?></th>
                <th scope="col" class="manage-column"><?php esc_html_e('SKU', 'gift-i-card'); ?></th>
                <th scope="col" class="manage-column"><?php esc_html_e('Price', 'gift-i-card'); ?></th>
                <th scope="col" class="manage-column"><?php esc_html_e('Value', 'gift-i-card'); ?></th>
                <th scope="col" class="manage-column"><?php esc_html_e('Stock Status', 'gift-i-card'); ?></th>
                <th scope="col" class="manage-column"><?php esc_html_e('Mapped WC Products', 'gift-i-card'); ?> <span class="mapped-count"></span></th>
                <th scope="col" class="manage-column"><?php esc_html_e('Actions', 'gift-i-card'); ?></th>
            </tr>
        </thead>
        <tbody id="the-list">
            <?php foreach ($variants as $variant) :
                $variant_name = $variant['name'];
                $variant_sku = $variant['sku'];
                $variant_price = isset($variant['price']) ? $variant['price'] : '';
                $variant_value = isset($variant['value']) ? $variant['value'] : '';
                $variant_max_order = isset($variant['max_order_per_item']) ? $variant['max_order_per_item'] : 0;
                $variant_stock_status = isset($variant['stock_status']) ? $variant['stock_status'] : '';

                // Get mapped products based on product meta
                $args = array(
                    'post_type' => array('product', 'product_variation'),
                    'post_status' => 'publish',
                    'posts_per_page' => -1,
                    'meta_query' => array(
                        'relation' => 'AND',
                        array(
                            'key' => '_gicapi_mapped_category_skus',
                            'value' => $category_sku,
                            'compare' => 'LIKE'
                        ),
                        array(
                            'key' => '_gicapi_mapped_product_skus',
                            'value' => $product_sku,
                            'compare' => 'LIKE'
                        ),
                        array(
                            'key' => '_gicapi_mapped_variant_skus',
                            'value' => $variant_sku,
                            'compare' => 'LIKE'
                        )
                    )
                );

                $query = new WP_Query($args);
                $mapped_products = array();
                $mapped_count = 0;

                if ($query->have_posts()) {
                    while ($query->have_posts()) {
                        $query->the_post();
                        $product = wc_get_product(get_the_ID());
                        if ($product) {
                            $mapped_products[] = $product;
                            $mapped_count++;
                        }
                    }
                }
                wp_reset_postdata();
            ?>
                <tr>
                    <td class="column-title column-primary">
                        <strong><?php echo esc_html($variant_name); ?></strong>
                    </td>
                    <td class="column-sku"><?php echo esc_html($variant_sku); ?></td>
                    <td class="column-price"><?php echo esc_html($variant_price); ?></td>
                    <td class="column-value"><?php echo esc_html($variant_value); ?></td>
                    <td class="column-stock-status"><?php echo esc_html($variant_stock_status); ?></td>
                    <td class="column-mapped-products">
                        <div class="gicapi-mapped-products">
                            <div class="gicapi-mapped-products-list">
                                <?php
                                if (!empty($mapped_products)) :
                                ?>
                                    <?php foreach ($mapped_products as $product) :
                                        $product_id = $product->get_id();
                                        $product_price_sync_enabled = get_post_meta($product_id, '_gicapi_price_sync_enabled', true);
                                        $product_profit_margin = get_post_meta($product_id, '_gicapi_profit_margin', true);
                                        $product_profit_margin_type = get_post_meta($product_id, '_gicapi_profit_margin_type', true);
                                        $product_stock_sync_enabled = get_post_meta($product_id, '_gicapi_stock_sync_enabled', true);
                                        if ($product_price_sync_enabled === '') {
                                            $product_price_sync_enabled = get_option('gicapi_price_sync_enabled', 'no');
                                        }
                                        if ($product_profit_margin === '') {
                                            $product_profit_margin = get_option('gicapi_default_profit_margin', 0);
                                        }
                                        if ($product_profit_margin_type === '') {
                                            $product_profit_margin_type = get_option('gicapi_profit_margin_type', 'percentage');
                                        }
                                        if ($product_stock_sync_enabled === '') {
                                            $product_stock_sync_enabled = get_option('gicapi_stock_sync_enabled', 'yes');
                                        }
                                    ?>
                                        <div class="gicapi-mapped-product-item">
                                            <div class="gicapi-product-info">
                                                <a href="<?php echo esc_url(get_permalink($product_id)); ?>" target="_blank">
                                                    <?php echo esc_html($product->get_name()); ?><?php if ($product->is_type('variation')) : ?> (<?php echo esc_html($product->get_sku()); ?>)<?php endif; ?>
                                                </a>
                                            </div>
                                            <div class="gicapi-product-price-sync-controls">
                                                <label class="gicapi-product-price-sync-toggle">
                                                    <input type="checkbox" class="gicapi-product-price-sync-toggle-input" data-product-id="<?php echo esc_attr($product_id); ?>" data-variant-sku="<?php echo esc_attr($variant_sku); ?>" <?php checked($product_price_sync_enabled, 'yes'); ?> />
                                                    <span class="toggle-label"><?php esc_html_e('Price Sync', 'gift-i-card'); ?></span>
                                                </label>
                                                <label class="gicapi-product-stock-sync-toggle">
                                                    <input type="checkbox" class="gicapi-product-stock-sync-toggle-input" data-product-id="<?php echo esc_attr($product_id); ?>" data-variant-sku="<?php echo esc_attr($variant_sku); ?>" <?php checked($product_stock_sync_enabled, 'yes'); ?> />
                                                    <span class="toggle-label"><?php esc_html_e('Stock Sync', 'gift-i-card'); ?></span>
                                                </label>
                                                <button type="button" class="button-link gicapi-customize-product-price-sync" data-product-id="<?php echo esc_attr($product_id); ?>" data-variant-sku="<?php echo esc_attr($variant_sku); ?>" data-price-sync-enabled="<?php echo esc_attr($product_price_sync_enabled); ?>" data-profit-margin="<?php echo esc_attr($product_profit_margin); ?>" data-profit-margin-type="<?php echo esc_attr($product_profit_margin_type); ?>" title="<?php esc_attr_e('Customize price sync settings', 'gift-i-card'); ?>">
                                                    <span class="dashicons dashicons-admin-generic"></span>
                                                </button>
                                                <span class="gicapi-remove-mapping" data-variant-sku="<?php echo esc_attr($variant_sku); ?>" data-product-id="<?php echo esc_attr($product_id); ?>" data-category-sku="<?php echo esc_attr($category_sku); ?>" data-product-sku="<?php echo esc_attr($product_sku); ?>">
                                                    <span class="dashicons dashicons-no-alt"></span>
                                                </span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                            <div class="gicapi-mapped-products-footer">
                                <span class="mapped-count"><?php
                                                            /* translators: %d: number of products mapped */
                                                            echo esc_html(sprintf(_n('%d product mapped', '%d products mapped', $mapped_count, 'gift-i-card'), $mapped_count));
                                                            ?>
                                </span>
                            </div>
                        </div>
                    </td>
                    <td class="column-actions">
                        <div class="gicapi-actions">
                            <button type="button" class="button gicapi-add-mapping" data-variant-sku="<?php echo esc_attr($variant_sku); ?>" data-category-sku="<?php echo esc_attr($category_sku); ?>" data-product-sku="<?php echo esc_attr($product_sku); ?>">
                                <?php esc_html_e('Add Mapping', 'gift-i-card'); ?>
                            </button>
                            <button type="button" class="button gicapi-create-simple-product" data-variant-sku="<?php echo esc_attr($variant_sku); ?>" data-variant-name="<?php echo esc_attr($variant_name); ?>" data-category-sku="<?php echo esc_attr($category_sku); ?>" data-product-sku="<?php echo esc_attr($product_sku); ?>" data-price="<?php echo esc_attr($variant_price); ?>" data-value="<?php echo esc_attr($variant_value); ?>">
                                <?php esc_html_e('Create Simple Product', 'gift-i-card'); ?>
                            </button>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<!-- Modal for mapping -->
<div id="gicapi-mapping-modal" class="gicapi-modal" style="display:none;">
    <div class="gicapi-modal-content">
        <div class="gicapi-modal-header">
            <h2><?php esc_html_e('Map Gift-i-Card Variant to WooCommerce Product', 'gift-i-card'); ?></h2>
            <span class="gicapi-modal-close">&times;</span>
        </div>
        <div class="gicapi-modal-body">
            <input type="hidden" id="modal-variant-id">
            <div class="gicapi-product-search-wrapper">
                <select id="wc-product-search" class="wc-product-search" data-placeholder="<?php esc_attr_e('Search for a product...', 'gift-i-card'); ?>" data-allow_clear="true">
                    <option></option>
                </select>
            </div>
        </div>
        <div class="gicapi-modal-footer">
            <button id="save-mapping" class="button button-primary"><?php esc_html_e('Add Mapping', 'gift-i-card'); ?></button>
            <button id="close-modal" class="button button-secondary"><?php esc_html_e('Cancel', 'gift-i-card'); ?></button>
            <span class="spinner"></span>
        </div>
    </div>
</div>

<!-- Modal for creating simple product -->
<div id="gicapi-create-product-modal" class="gicapi-modal" style="display:none;">
    <div class="gicapi-modal-content">
        <div class="gicapi-modal-header">
            <h2><?php esc_html_e('Create Simple Product from Gift-i-Card Variant', 'gift-i-card'); ?></h2>
            <span class="gicapi-create-product-modal-close">&times;</span>
        </div>
        <div class="gicapi-modal-body">
            <!-- Hidden fields for mapping data -->
            <input type="hidden" id="create-product-variant-sku">
            <input type="hidden" id="create-product-category-sku">
            <input type="hidden" id="create-product-product-sku">
            <input type="hidden" id="create-product-variant-value">

            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="create-product-name"><?php esc_html_e('Product Name', 'gift-i-card'); ?> <span class="required">*</span></label>
                    </th>
                    <td>
                        <input type="text" id="create-product-name" class="regular-text" required>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="create-product-sku"><?php esc_html_e('SKU', 'gift-i-card'); ?></label>
                    </th>
                    <td>
                        <input type="text" id="create-product-sku" class="regular-text" placeholder="<?php esc_attr_e('e.g., MY-SKU-001', 'gift-i-card'); ?>">
                        <p class="description"><?php esc_html_e('Optional unique identifier for the product.', 'gift-i-card'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="create-product-price"><?php esc_html_e('Regular Price', 'gift-i-card'); ?> <span class="required">*</span></label>
                    </th>
                    <td>
                        <input type="number" id="create-product-price" class="regular-text" step="0.01" min="0" required>
                        <p class="description"><?php esc_html_e('Price of the product.', 'gift-i-card'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="create-product-status"><?php esc_html_e('Product Status', 'gift-i-card'); ?></label>
                    </th>
                    <td>
                        <select id="create-product-status" class="regular-text">
                            <option value="draft"><?php esc_html_e('Draft', 'gift-i-card'); ?></option>
                            <option value="publish"><?php esc_html_e('Published', 'gift-i-card'); ?></option>
                        </select>
                        <p class="description"><?php esc_html_e('Choose whether to publish the product immediately or save as draft.', 'gift-i-card'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label><?php esc_html_e('Mapping Information', 'gift-i-card'); ?></label>
                    </th>
                    <td>
                        <div class="mapping-info">
                            <p><strong><?php esc_html_e('Category SKU:', 'gift-i-card'); ?></strong> <span id="mapping-category-sku"></span></p>
                            <p><strong><?php esc_html_e('Product SKU:', 'gift-i-card'); ?></strong> <span id="mapping-product-sku"></span></p>
                            <p><strong><?php esc_html_e('Variant SKU:', 'gift-i-card'); ?></strong> <span id="mapping-variant-sku"></span></p>
                            <p><strong><?php esc_html_e('Variant Value:', 'gift-i-card'); ?></strong> <span id="mapping-variant-value"></span></p>
                        </div>
                        <p class="description"><?php esc_html_e('These mapping fields are automatically set based on the selected variant and cannot be changed.', 'gift-i-card'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="create-product-price-sync-enabled"><?php esc_html_e('Enable Price Sync', 'gift-i-card'); ?></label>
                    </th>
                    <td>
                        <input type="checkbox" id="create-product-price-sync-enabled" value="yes" <?php checked(get_option('gicapi_price_sync_enabled', 'no'), 'yes'); ?> />
                        <p class="description"><?php esc_html_e('Enable automatic price synchronization from Gift-i-Card API. Price will be calculated based on variant price plus profit margin.', 'gift-i-card'); ?></p>
                    </td>
                </tr>
                <tr id="create-product-price-sync-settings" style="display:none;">
                    <th scope="row">
                        <label for="create-product-price-sync-margin-type"><?php esc_html_e('Profit Margin Type', 'gift-i-card'); ?></label>
                    </th>
                    <td>
                        <select id="create-product-price-sync-margin-type">
                            <option value="percentage" <?php selected(get_option('gicapi_profit_margin_type', 'percentage'), 'percentage'); ?>><?php esc_html_e('Percentage (%)', 'gift-i-card'); ?></option>
                            <option value="fixed" <?php selected(get_option('gicapi_profit_margin_type', 'percentage'), 'fixed'); ?>><?php esc_html_e('Fixed Amount', 'gift-i-card'); ?></option>
                        </select>
                    </td>
                </tr>
                <tr id="create-product-price-sync-margin-row" style="display:none;">
                    <th scope="row">
                        <label for="create-product-price-sync-margin"><?php esc_html_e('Profit Margin', 'gift-i-card'); ?></label>
                    </th>
                    <td>
                        <input type="number" id="create-product-price-sync-margin" step="0.01" min="0" value="<?php echo esc_attr(get_option('gicapi_default_profit_margin', 0)); ?>" />
                        <p class="description"><?php esc_html_e('Profit margin to add to variant price from API.', 'gift-i-card'); ?></p>
                    </td>
                </tr>
            </table>
        </div>
        <div class="gicapi-modal-footer">
            <button id="create-simple-product" class="button button-primary"><?php esc_html_e('Create Product', 'gift-i-card'); ?></button>
            <button id="close-create-product-modal" class="button button-secondary"><?php esc_html_e('Cancel', 'gift-i-card'); ?></button>
            <span class="spinner"></span>
        </div>
    </div>
</div>

<!-- Modal for creating variable product -->
<div id="gicapi-create-variable-product-modal" class="gicapi-modal" style="display:none;">
    <div class="gicapi-modal-content" style="max-width: 900px;">
        <div class="gicapi-modal-header">
            <h2><?php esc_html_e('Create Variable Product from Gift-i-Card Variants', 'gift-i-card'); ?></h2>
            <span class="gicapi-create-variable-product-modal-close">&times;</span>
        </div>
        <div class="gicapi-modal-body">
            <!-- Hidden fields for mapping data -->
            <input type="hidden" id="create-variable-product-category-sku">
            <input type="hidden" id="create-variable-product-product-sku">

            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="create-variable-product-name"><?php esc_html_e('Product Name', 'gift-i-card'); ?> <span class="required">*</span></label>
                    </th>
                    <td>
                        <input type="text" id="create-variable-product-name" class="regular-text" required>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="create-variable-product-sku"><?php esc_html_e('Product SKU', 'gift-i-card'); ?></label>
                    </th>
                    <td>
                        <input type="text" id="create-variable-product-sku" class="regular-text" placeholder="<?php esc_attr_e('e.g., MY-VARIABLE-PRODUCT', 'gift-i-card'); ?>">
                        <p class="description"><?php esc_html_e('Optional unique identifier for the variable product.', 'gift-i-card'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="create-variable-product-status"><?php esc_html_e('Product Status', 'gift-i-card'); ?></label>
                    </th>
                    <td>
                        <select id="create-variable-product-status" class="regular-text">
                            <option value="draft"><?php esc_html_e('Draft', 'gift-i-card'); ?></option>
                            <option value="publish"><?php esc_html_e('Published', 'gift-i-card'); ?></option>
                        </select>
                        <p class="description"><?php esc_html_e('Choose whether to publish the variable product immediately or save as draft.', 'gift-i-card'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="create-variable-product-attribute-name"><?php esc_html_e('Attribute Name', 'gift-i-card'); ?></label>
                    </th>
                    <td>
                        <input type="text" id="create-variable-product-attribute-name" class="regular-text" value="<?php esc_attr_e('Variant Value', 'gift-i-card'); ?>" placeholder="<?php esc_attr_e('e.g., Amount, Value, Size', 'gift-i-card'); ?>">
                        <p class="description"><?php esc_html_e('Name of the attribute that will be used for variations (e.g., Amount, Value, Size).', 'gift-i-card'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label><?php esc_html_e('Select Variants', 'gift-i-card'); ?></label>
                    </th>
                    <td>
                        <div id="variants-selection-container">
                            <p><?php esc_html_e('Loading variants...', 'gift-i-card'); ?></p>
                        </div>
                        <p class="description"><?php esc_html_e('Select which variants to include in the variable product. You can edit details for each selected variant.', 'gift-i-card'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label><?php esc_html_e('Mapping Information', 'gift-i-card'); ?></label>
                    </th>
                    <td>
                        <div class="mapping-info">
                            <p><strong><?php esc_html_e('Category SKU:', 'gift-i-card'); ?></strong> <span id="variable-mapping-category-sku"></span></p>
                            <p><strong><?php esc_html_e('Product SKU:', 'gift-i-card'); ?></strong> <span id="variable-mapping-product-sku"></span></p>
                        </div>
                        <p class="description"><?php esc_html_e('These mapping fields are automatically set and cannot be changed.', 'gift-i-card'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="create-variable-product-price-sync-enabled"><?php esc_html_e('Enable Price Sync', 'gift-i-card'); ?></label>
                    </th>
                    <td>
                        <input type="checkbox" id="create-variable-product-price-sync-enabled" value="yes" <?php checked(get_option('gicapi_price_sync_enabled', 'no'), 'yes'); ?> />
                        <p class="description"><?php esc_html_e('Enable automatic price synchronization from Gift-i-Card API. Prices will be calculated based on variant prices plus profit margin.', 'gift-i-card'); ?></p>
                    </td>
                </tr>
                <tr id="create-variable-product-price-sync-settings" style="display:none;">
                    <th scope="row">
                        <label for="create-variable-product-price-sync-margin-type"><?php esc_html_e('Profit Margin Type', 'gift-i-card'); ?></label>
                    </th>
                    <td>
                        <select id="create-variable-product-price-sync-margin-type">
                            <option value="percentage" <?php selected(get_option('gicapi_profit_margin_type', 'percentage'), 'percentage'); ?>><?php esc_html_e('Percentage (%)', 'gift-i-card'); ?></option>
                            <option value="fixed" <?php selected(get_option('gicapi_profit_margin_type', 'percentage'), 'fixed'); ?>><?php esc_html_e('Fixed Amount', 'gift-i-card'); ?></option>
                        </select>
                    </td>
                </tr>
                <tr id="create-variable-product-price-sync-margin-row" style="display:none;">
                    <th scope="row">
                        <label for="create-variable-product-price-sync-margin"><?php esc_html_e('Profit Margin', 'gift-i-card'); ?></label>
                    </th>
                    <td>
                        <input type="number" id="create-variable-product-price-sync-margin" step="0.01" min="0" value="<?php echo esc_attr(get_option('gicapi_default_profit_margin', 0)); ?>" />
                        <p class="description"><?php esc_html_e('Profit margin to add to variant prices from API.', 'gift-i-card'); ?></p>
                    </td>
                </tr>
            </table>
        </div>
        <div class="gicapi-modal-footer">
            <button id="create-variable-product-confirm" class="button button-primary"><?php esc_html_e('Create Variable Product', 'gift-i-card'); ?></button>
            <button id="close-create-variable-product-modal" class="button button-secondary"><?php esc_html_e('Cancel', 'gift-i-card'); ?></button>
            <span class="spinner"></span>
        </div>
    </div>
</div>

<!-- Modal for customizing product price sync -->
<div id="gicapi-product-price-sync-modal" class="gicapi-modal" style="display:none;">
    <div class="gicapi-modal-content">
        <div class="gicapi-modal-header">
            <h2><?php esc_html_e('Customize Product Price Sync', 'gift-i-card'); ?></h2>
            <span class="gicapi-modal-close">&times;</span>
        </div>
        <div class="gicapi-modal-body">
            <input type="hidden" id="product-price-sync-product-id">
            <input type="hidden" id="product-price-sync-variant-sku">
            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="product-price-sync-enabled"><?php esc_html_e('Enable Price Sync', 'gift-i-card'); ?></label>
                    </th>
                    <td>
                        <input type="checkbox" id="product-price-sync-enabled" value="yes" />
                        <p class="description"><?php esc_html_e('Enable price synchronization for this product.', 'gift-i-card'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="product-price-sync-margin-type"><?php esc_html_e('Profit Margin Type', 'gift-i-card'); ?></label>
                    </th>
                    <td>
                        <select id="product-price-sync-margin-type">
                            <option value="percentage"><?php esc_html_e('Percentage (%)', 'gift-i-card'); ?></option>
                            <option value="fixed"><?php esc_html_e('Fixed Amount', 'gift-i-card'); ?></option>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="product-price-sync-margin"><?php esc_html_e('Profit Margin', 'gift-i-card'); ?></label>
                    </th>
                    <td>
                        <input type="number" id="product-price-sync-margin" step="0.01" min="0" />
                        <p class="description"><?php esc_html_e('Profit margin to add to variant price from API.', 'gift-i-card'); ?></p>
                    </td>
                </tr>
            </table>
        </div>
        <div class="gicapi-modal-footer">
            <button id="save-product-price-sync" class="button button-primary"><?php esc_html_e('Save', 'gift-i-card'); ?></button>
            <button id="close-product-price-sync-modal" class="button button-secondary"><?php esc_html_e('Cancel', 'gift-i-card'); ?></button>
            <span class="spinner"></span>
        </div>
    </div>
</div>
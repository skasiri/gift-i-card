<?php

class GICAPI_Webhook
{
    private static $order_manager = null;

    public static function handle_webhook($request)
    {
        // Check if WordPress functions are available
        if (!function_exists('wp_send_json_error') || !function_exists('__')) {
            http_response_code(500);
            exit('WordPress functions not available');
        }

        // Verify request method
        if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            wp_send_json_error(__('Only POST method is allowed', 'gift-i-card'), 405);
        }

        // Prefer REST JSON params; fall back to raw body without sanitizing the whole JSON.
        $data = null;
        if (is_object($request) && method_exists($request, 'get_json_params')) {
            $data = $request->get_json_params();
        }

        if (empty($data) || !is_array($data)) {
            $input = file_get_contents('php://input');
            if (empty($input)) {
                wp_send_json_error(__('Empty request body', 'gift-i-card'), 400);
            }
            $data = json_decode($input, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
                wp_send_json_error(__('Invalid JSON format', 'gift-i-card'), 400);
            }
        }

        if (empty($data['order_id'])) {
            wp_send_json_error(__('Order ID is required', 'gift-i-card'), 400);
        }

        // Sanitize scalar fields only; keep redeem_data structure and sanitize per field later.
        $order_id = sanitize_text_field((string) $data['order_id']);
        $status = isset($data['status']) ? sanitize_text_field((string) $data['status']) : '';

        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $order_id)) {
            wp_send_json_error(__('Invalid order ID format', 'gift-i-card'), 400);
        }

        $secret = is_object($request) ? $request->get_param('secret') : '';
        if (empty($secret)) {
            wp_send_json_error(__('Webhook secret is missing', 'gift-i-card'), 400);
        }
        $secret = sanitize_text_field((string) $secret);

        if (self::$order_manager === null) {
            self::$order_manager = GICAPI_Order_Manager::get_instance();
        }

        $wc_orders = self::$order_manager->find_wc_orders_by_gic_order_id($order_id);

        if (empty($wc_orders)) {
            wp_send_json_error(__('No WooCommerce orders found for this Gift-i-Card order', 'gift-i-card'), 404);
        }

        $payload = array(
            'order_id' => $order_id,
            'status' => $status,
        );

        foreach (array('price', 'total', 'currency', 'completed_at', 'expiration_time', 'expires_at') as $field) {
            if (isset($data[$field])) {
                $payload[$field] = is_scalar($data[$field]) ? sanitize_text_field((string) $data[$field]) : $data[$field];
            }
        }

        if (isset($data['redeem_data'])) {
            $payload['redeem_data'] = self::sanitize_redeem_data($data['redeem_data']);
        }

        $updated_orders = array();
        $errors = array();
        $matched_any = false;

        foreach ($wc_orders as $wc_order_id) {
            $order = wc_get_order($wc_order_id);
            if (!$order) {
                continue;
            }

            $order_secret = $order->get_meta('_gicapi_webhook_secret', true);
            if ($order_secret !== $secret) {
                continue;
            }

            $matched_any = true;
            $result = self::$order_manager->update_single_order($wc_order_id, $payload, 'webhook');
            if (!empty($result['success'])) {
                $updated_orders[] = $wc_order_id;
            } else {
                $errors[] = isset($result['error']) ? $result['error'] : 'Update failed';
            }
        }

        if (!$matched_any) {
            wp_send_json_error(__('Invalid webhook secret', 'gift-i-card'), 403);
        }

        // Fast 2xx acknowledgement; processing above is idempotent by order_id.
        wp_send_json_success(array(
            'message' => __('Webhook processed successfully', 'gift-i-card'),
            'order_id' => $order_id,
            'status' => $status,
            'updated_wc_orders' => $updated_orders,
            'errors' => $errors,
        ));
    }

    /**
     * Sanitize redeem_data field-by-field without mangling license keys.
     *
     * @param mixed $redeem_data
     * @return array
     */
    private static function sanitize_redeem_data($redeem_data)
    {
        $normalized = GICAPI_Order_Manager::normalize_redeem_data($redeem_data);
        $clean = array();

        foreach ($normalized as $item) {
            if (!is_array($item)) {
                continue;
            }

            $row = array();
            $text_fields = array(
                'variant',
                'name',
                'variant_sku',
                'variation_sku',
                'license_key',
                'redeem_serial_number',
                'redeem_card_code',
                'expiration_date',
            );

            foreach ($text_fields as $field) {
                if (isset($item[$field]) && is_scalar($item[$field])) {
                    // Keep keys intact; only strip tags / null bytes style issues.
                    $row[$field] = sanitize_text_field((string) $item[$field]);
                }
            }

            if (!empty($item['redeem_link']) && is_scalar($item['redeem_link'])) {
                $row['redeem_link'] = esc_url_raw((string) $item['redeem_link']);
            }

            if (!empty($row)) {
                $clean[] = GICAPI_Order_Manager::normalize_redeem_item($row);
            }
        }

        return $clean;
    }

    public static function register_webhook_endpoint()
    {
        register_rest_route('gicapi/v1', '/webhook/(?P<secret>[a-zA-Z0-9]+)', array(
            'methods' => 'POST',
            'callback' => array('GICAPI_Webhook', 'handle_webhook'),
            'permission_callback' => array('GICAPI_Webhook', 'check_webhook_permission'),
            'args' => array(
                'secret' => array(
                    'required' => true,
                    'type' => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ),
                // order_id comes from JSON body from the Gifticard API server.
                'order_id' => array(
                    'required' => false,
                    'type' => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ),
                'status' => array(
                    'required' => false,
                    'type' => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ),
            ),
        ));
    }

    public static function check_webhook_permission($request)
    {
        // Basic security check - you can enhance this based on your needs
        // For example, check for a secret token or IP whitelist

        // Check if the request is coming from a trusted source
        $user_agent = $request->get_header('User-Agent');
        $content_type = $request->get_header('Content-Type');

        // Log webhook access for security monitoring
        $remote_addr = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : 'unknown';

        return true;
    }
}

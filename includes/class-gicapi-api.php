<?php

/**
 * The API functionality of the plugin.
 *
 * @link       https://gift-i-card.com
 * @since      1.0.0
 *
 * @package    GICAPI
 * @subpackage GICAPI/includes
 */

/**
 * The API functionality of the plugin.
 *
 * @package    GICAPI
 * @subpackage GICAPI/includes
 * @author     Gift-i-Card <info@gift-i-card.com>
 */
class GICAPI_API
{
    private static $instance = null;
    private $base_url;
    private $consumer_key;
    private $consumer_secret;
    private $jwt;

    /** @var int|null */
    private $last_response_code = null;

    /** @var array|null */
    private $last_error = null;

    /**
     * Initialize the class and set its properties.
     *
     * @since    1.0.0
     */
    public function __construct()
    {
        $this->base_url = get_option('gicapi_base_url');
        $this->consumer_key = get_option('gicapi_consumer_key');
        $this->consumer_secret = get_option('gicapi_consumer_secret');
        $this->jwt = GICAPI_JWT::get_instance();
    }

    public static function get_instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Reload credentials from options (e.g. after settings save).
     */
    public function reload_credentials()
    {
        $this->base_url = get_option('gicapi_base_url');
        $this->consumer_key = get_option('gicapi_consumer_key');
        $this->consumer_secret = get_option('gicapi_consumer_secret');
    }

    /**
     * Join base URL and endpoint without double/missing slashes.
     *
     * @param string $endpoint
     * @return string
     */
    private function build_url($endpoint)
    {
        return rtrim((string) $this->base_url, '/') . '/' . ltrim((string) $endpoint, '/');
    }

    /**
     * Extract JWT from Authorization response header (case-insensitive).
     *
     * @param array|object $response
     * @return string|false
     */
    private function extract_token_from_response($response)
    {
        $auth_header = wp_remote_retrieve_header($response, 'authorization');
        if (empty($auth_header)) {
            $headers = wp_remote_retrieve_headers($response);
            if (is_object($headers) && method_exists($headers, 'getAll')) {
                $all = $headers->getAll();
                foreach ($all as $name => $value) {
                    if (strtolower((string) $name) === 'authorization') {
                        $auth_header = is_array($value) ? reset($value) : $value;
                        break;
                    }
                }
            } elseif (is_array($headers)) {
                foreach ($headers as $name => $value) {
                    if (strtolower((string) $name) === 'authorization') {
                        $auth_header = is_array($value) ? reset($value) : $value;
                        break;
                    }
                }
            }
        }

        if (empty($auth_header) || !is_string($auth_header)) {
            return false;
        }

        if (stripos($auth_header, 'Bearer ') === 0) {
            $auth_header = trim(substr($auth_header, 7));
        }

        return $auth_header !== '' ? $auth_header : false;
    }

    /**
     * Cache TTL: prefer JWT exp claim, else 3600 - 300.
     *
     * @param string $token
     * @return int
     */
    private function get_token_cache_ttl($token)
    {
        $expiry = $this->jwt->get_token_exp_from_payload($token);
        if ($expiry && $expiry > time()) {
            $ttl = $expiry - time() - 300;
            return max(60, $ttl);
        }

        return max(60, $this->jwt->get_token_expiry() - 300);
    }

    private function store_token($token)
    {
        set_transient('gicapi_token', $token, $this->get_token_cache_ttl($token));
    }

    private function clear_token()
    {
        delete_transient('gicapi_token');
    }

    /**
     * @return string|false
     */
    private function request_new_token()
    {
        if (empty($this->base_url) || empty($this->consumer_key) || empty($this->consumer_secret)) {
            $this->last_error = array(
                'code' => 'missing_credentials',
                'message' => 'API credentials are not configured',
            );
            return false;
        }

        $response = wp_remote_post($this->build_url('/auth/get-token'), array(
            'timeout' => 30,
            'body' => array(
                'consumer_key' => $this->consumer_key,
                'consumer_secret' => $this->consumer_secret,
            ),
        ));

        if (is_wp_error($response)) {
            $this->last_error = array(
                'code' => 'http_error',
                'message' => $response->get_error_message(),
            );
            return false;
        }

        $response_code = (int) wp_remote_retrieve_response_code($response);
        $this->last_response_code = $response_code;

        if ($response_code < 200 || $response_code >= 300) {
            $body = json_decode(wp_remote_retrieve_body($response), true);
            $this->last_error = array(
                'code' => isset($body['code']) ? $body['code'] : 'token_http_' . $response_code,
                'message' => isset($body['message']) ? $body['message'] : 'Failed to obtain token',
                'data' => isset($body['data']) ? $body['data'] : array('status' => $response_code),
            );
            return false;
        }

        $token = $this->extract_token_from_response($response);
        if (!$token) {
            $this->last_error = array(
                'code' => 'missing_authorization_header',
                'message' => 'Token response did not include Authorization header',
            );
            return false;
        }

        $this->store_token($token);
        $this->last_error = null;

        return $token;
    }

    private function get_token()
    {
        $token = get_transient('gicapi_token');

        // Use cached token if present and not expired by payload (signature may be server-side).
        if ($token && $this->jwt->is_token_usable($token)) {
            return $token;
        }

        $this->clear_token();
        return $this->request_new_token();
    }

    public function force_refresh_token()
    {
        $this->clear_token();
        return $this->request_new_token();
    }

    /**
     * @return int|null
     */
    public function get_last_response_code()
    {
        return $this->last_response_code;
    }

    /**
     * @return array|null
     */
    public function get_last_error()
    {
        return $this->last_error;
    }

    /**
     * Format last API error for order notes / logs.
     *
     * @return string
     */
    public function get_last_error_message()
    {
        if (empty($this->last_error) || !is_array($this->last_error)) {
            return '';
        }

        $code = isset($this->last_error['code']) ? $this->last_error['code'] : '';
        $message = isset($this->last_error['message']) ? $this->last_error['message'] : '';

        if ($code && $message) {
            return $code . ': ' . $message;
        }

        return $message ? $message : $code;
    }

    /**
     * Perform an authenticated API request.
     *
     * @param string $endpoint
     * @param string $method
     * @param array  $body
     * @param bool   $is_retry Internal flag for 401 single retry.
     * @param int    $rate_limit_attempt Current 429 attempt (0-based).
     * @return array|false Decoded JSON on success, false on failure.
     */
    private function make_request($endpoint, $method = 'GET', $body = array(), $is_retry = false, $rate_limit_attempt = 0)
    {
        $this->last_error = null;
        $this->last_response_code = null;

        $token = $this->get_token();
        if (!$token) {
            return false;
        }

        $method = strtoupper($method);
        $url = $this->build_url($endpoint);
        $args = array(
            'method' => $method,
            'timeout' => 30,
            'headers' => array(
                'Authorization' => 'Bearer ' . $token,
                'Content-Type' => 'application/json',
                'Cache-Control' => 'no-cache, no-store, must-revalidate',
                'Pragma' => 'no-cache',
                'Expires' => '0',
            ),
        );

        $request_body = is_array($body) ? $body : array();

        if ($method === 'GET') {
            $request_body['_t'] = time();
            $url = add_query_arg($request_body, $url);
        } elseif (!empty($request_body)) {
            $args['body'] = wp_json_encode($request_body);
        }

        $response = wp_remote_request($url, $args);

        if (is_wp_error($response)) {
            $this->last_error = array(
                'code' => 'http_error',
                'message' => $response->get_error_message(),
            );
            return false;
        }

        $response_code = (int) wp_remote_retrieve_response_code($response);
        $this->last_response_code = $response_code;
        $raw_body = wp_remote_retrieve_body($response);
        $decoded = null;
        if ($raw_body !== '' && $raw_body !== null) {
            $decoded = json_decode($raw_body, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $decoded = null;
            }
        }

        if ($response_code === 401 && !$is_retry) {
            $this->clear_token();
            if ($this->request_new_token()) {
                return $this->make_request($endpoint, $method, $body, true, $rate_limit_attempt);
            }
            $this->last_response_code = 401;
            if (is_array($decoded)) {
                $this->last_error = array(
                    'code' => isset($decoded['code']) ? $decoded['code'] : 'unauthorized',
                    'message' => isset($decoded['message']) ? $decoded['message'] : 'Unauthorized',
                    'data' => isset($decoded['data']) ? $decoded['data'] : array('status' => 401),
                );
            } else {
                $this->last_error = array(
                    'code' => 'unauthorized',
                    'message' => 'Unauthorized and token refresh failed',
                );
            }
            return false;
        }

        if ($response_code === 429 && $rate_limit_attempt < 3) {
            $retry_after = (int) wp_remote_retrieve_header($response, 'retry-after');
            $sleep_seconds = $retry_after > 0 ? min($retry_after, 30) : (int) pow(2, $rate_limit_attempt);
            if ($sleep_seconds > 0) {
                sleep($sleep_seconds);
            }
            return $this->make_request($endpoint, $method, $body, $is_retry, $rate_limit_attempt + 1);
        }

        if ($response_code < 200 || $response_code >= 300) {
            if (is_array($decoded)) {
                $this->last_error = array(
                    'code' => isset($decoded['code']) ? $decoded['code'] : 'http_' . $response_code,
                    'message' => isset($decoded['message']) ? $decoded['message'] : 'API request failed',
                    'data' => isset($decoded['data']) ? $decoded['data'] : array('status' => $response_code),
                );
            } else {
                $this->last_error = array(
                    'code' => 'http_' . $response_code,
                    'message' => 'API request failed with HTTP ' . $response_code,
                    'data' => array('status' => $response_code),
                );
            }
            return false;
        }

        // Successful empty body (e.g. 204) — treat as empty array for list endpoints.
        if ($raw_body === '' || $raw_body === null) {
            return array();
        }

        if (!is_array($decoded)) {
            $this->last_error = array(
                'code' => 'invalid_json',
                'message' => 'API returned invalid JSON',
            );
            return false;
        }

        $this->last_error = null;
        return $decoded;
    }

    /**
     * Resolve catalog image URL from an API item.
     * New API uses image_url; legacy responses may still send thumbnail_url / thumbnail.
     *
     * @param array $item Category, product, or variant payload.
     * @return string Empty string when no image is available.
     */
    public static function get_catalog_image_url($item)
    {
        if (!is_array($item)) {
            return '';
        }

        foreach (array('image_url', 'thumbnail_url', 'thumbnail') as $key) {
            if (!empty($item[$key]) && is_string($item[$key])) {
                return $item[$key];
            }
        }

        return '';
    }

    public function get_balance()
    {
        return $this->make_request('/auth/status');
    }

    public function get_categories()
    {
        return $this->make_request('/giftcard/category-list');
    }

    public function get_products($category_sku, $page = 1, $page_size = 10)
    {
        return $this->make_request('/giftcard/product-list', 'GET', array(
            'category_sku' => $category_sku,
            'page' => $page,
            'page_size' => $page_size,
        ));
    }

    public function get_variants($product_sku)
    {
        return $this->make_request('/giftcard/variant-list', 'GET', array(
            'sku' => $product_sku,
        ));
    }

    public function buy_product($sku, $quantity, $webhook_url = null)
    {
        if ($webhook_url === null) {
            $webhook_url = '';
            if (is_ssl()) {
                $webhook_url = rest_url('gicapi/v1/webhook');
            }
        }

        $payload = array(
            'sku' => $sku,
            'quantity' => $quantity,
        );

        if (!empty($webhook_url)) {
            $payload['webhook_url'] = $webhook_url;
        }

        return $this->make_request('/giftcard/buy', 'POST', $payload);
    }

    public function confirm_order($order_id)
    {
        if (empty($order_id)) {
            return false;
        }

        return $this->make_request('/giftcard/confirm', 'POST', array(
            'order_id' => $order_id,
        ));
    }

    public function get_order($order_id)
    {
        if (empty($order_id)) {
            return false;
        }

        return $this->make_request('/giftcard/retrieve', 'GET', array(
            'order_id' => $order_id,
        ));
    }
}

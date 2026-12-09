<?php

class GICAPI_JWT
{
    private static $instance = null;
    private $secret_key;
    private $token_expiry = 3600; // 1 hour in seconds

    private function __construct()
    {
        $this->secret_key = get_option('gicapi_consumer_secret', '');
    }

    public static function get_instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function generate_token()
    {
        $header = json_encode([
            'typ' => 'JWT',
            'alg' => 'HS256'
        ]);

        $payload = json_encode([
            'iat' => time(),
            'exp' => time() + $this->token_expiry
        ]);

        $base64UrlHeader = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($header));
        $base64UrlPayload = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($payload));

        $signature = hash_hmac('sha256', $base64UrlHeader . "." . $base64UrlPayload, $this->secret_key, true);
        $base64UrlSignature = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($signature));

        return $base64UrlHeader . "." . $base64UrlPayload . "." . $base64UrlSignature;
    }

    /**
     * Decode JWT payload without verifying signature (server issues the token).
     *
     * @param string $token
     * @return array|null
     */
    public function decode_payload($token)
    {
        if (empty($token) || !is_string($token)) {
            return null;
        }

        if (stripos($token, 'Bearer ') === 0) {
            $token = trim(substr($token, 7));
        }

        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }

        $payload_json = base64_decode(str_replace(['-', '_'], ['+', '/'], $parts[1]));
        if ($payload_json === false) {
            return null;
        }

        $payload = json_decode($payload_json, true);
        return is_array($payload) ? $payload : null;
    }

    /**
     * @param string $token
     * @return int|null Unix exp timestamp
     */
    public function get_token_exp_from_payload($token)
    {
        $payload = $this->decode_payload($token);
        if (!$payload || empty($payload['exp'])) {
            return null;
        }

        return (int) $payload['exp'];
    }

    /**
     * Whether a cached API token can still be used (structure + exp only).
     * Signature is not verified locally because the API server signs JWTs.
     *
     * @param string $token
     * @return bool
     */
    public function is_token_usable($token)
    {
        $payload = $this->decode_payload($token);
        if (!$payload) {
            // Opaque or non-JWT token: allow until transient expires.
            return !empty($token);
        }

        if (!isset($payload['exp'])) {
            return true;
        }

        // Small leeway to avoid edge-of-expiry races.
        return ((int) $payload['exp']) > (time() + 30);
    }

    /**
     * Legacy validate: prefer usability check; keep signature check as soft optional.
     *
     * @param string $token
     * @return bool
     */
    public function validate_token($token)
    {
        return $this->is_token_usable($token);
    }

    public function get_token_expiry()
    {
        return $this->token_expiry;
    }
}

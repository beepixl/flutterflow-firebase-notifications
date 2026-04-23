<?php

if (! defined('ABSPATH')) {
    exit;
}

class Flutterflow_Push_FCM_Service
{
    private Flutterflow_Push_Failure_Logger $failure_logger;

    public function __construct(Flutterflow_Push_Failure_Logger $failure_logger)
    {
        $this->failure_logger = $failure_logger;
    }

    public function send_to_token(string $device_token, string $title, string $message, array $meta = []): array
    {
        $config = get_option('flutterflow_push_fcm_config', []);
        $project_id = trim((string) ($config['project_id'] ?? ''));
        $client_email = trim((string) ($config['client_email'] ?? ''));
        $private_key = (string) ($config['private_key'] ?? '');

        if (($project_id === '' || $client_email === '' || $private_key === '') && ! empty($config['service_account_file'])) {
            $file_path = (string) $config['service_account_file'];
            if (file_exists($file_path)) {
                $decoded = json_decode((string) file_get_contents($file_path), true);
                if (is_array($decoded)) {
                    $project_id = $project_id !== '' ? $project_id : trim((string) ($decoded['project_id'] ?? ''));
                    $client_email = $client_email !== '' ? $client_email : trim((string) ($decoded['client_email'] ?? ''));
                    $private_key = $private_key !== '' ? $private_key : (string) ($decoded['private_key'] ?? '');
                }
            }
        }

        if ($project_id === '' || $client_email === '' || $private_key === '') {
            $this->failure_logger->log_failure([
                'user_id' => $meta['user_id'] ?? null,
                'order_id' => $meta['order_id'] ?? null,
                'device_token' => $device_token,
                'message_title' => $title,
                'message_body' => $message,
                'http_status' => 0,
                'error_code' => 'missing_fcm_config',
                'error_message' => 'FCM settings are not configured.',
            ]);

            return ['success' => false, 'error' => 'FCM settings are not configured.'];
        }

        $access_token = $this->get_access_token($client_email, $private_key);
        if (is_wp_error($access_token)) {
            $this->failure_logger->log_failure([
                'user_id' => $meta['user_id'] ?? null,
                'order_id' => $meta['order_id'] ?? null,
                'device_token' => $device_token,
                'message_title' => $title,
                'message_body' => $message,
                'http_status' => 0,
                'error_code' => 'fcm_auth_failed',
                'error_message' => $access_token->get_error_message(),
            ]);

            return ['success' => false, 'error' => $access_token->get_error_message()];
        }

        $url = "https://fcm.googleapis.com/v1/projects/{$project_id}/messages:send";
        $payload = [
            'message' => [
                'token' => $device_token,
                'notification' => [
                    'title' => $title,
                    'body' => $message,
                ],
                'data' => array_map('strval', $meta),
            ],
        ];

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . $access_token,
                'Content-Type' => 'application/json',
            ],
            'body' => wp_json_encode($payload),
            'timeout' => 20,
        ]);

        if (is_wp_error($response)) {
            $this->failure_logger->log_failure([
                'user_id' => $meta['user_id'] ?? null,
                'order_id' => $meta['order_id'] ?? null,
                'device_token' => $device_token,
                'message_title' => $title,
                'message_body' => $message,
                'http_status' => 0,
                'error_code' => 'request_error',
                'error_message' => $response->get_error_message(),
                'payload' => $payload,
            ]);

            return ['success' => false, 'error' => $response->get_error_message()];
        }

        $status_code = (int) wp_remote_retrieve_response_code($response);
        $body = (string) wp_remote_retrieve_body($response);
        $decoded = json_decode($body, true);

        if ($status_code < 200 || $status_code >= 300) {
            $this->failure_logger->log_failure([
                'user_id' => $meta['user_id'] ?? null,
                'order_id' => $meta['order_id'] ?? null,
                'device_token' => $device_token,
                'message_title' => $title,
                'message_body' => $message,
                'http_status' => $status_code,
                'error_code' => $decoded['error']['status'] ?? 'fcm_send_failed',
                'error_message' => $decoded['error']['message'] ?? 'FCM send failed',
                'payload' => $payload,
            ]);

            return ['success' => false, 'error' => $decoded['error']['message'] ?? 'FCM send failed'];
        }

        return ['success' => true, 'response' => $decoded];
    }

    private function get_access_token(string $client_email, string $private_key): string|WP_Error
    {
        $jwt = $this->build_jwt($client_email, $private_key);
        if (is_wp_error($jwt)) {
            return $jwt;
        }

        $response = wp_remote_post('https://oauth2.googleapis.com/token', [
            'body' => [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ],
            'timeout' => 20,
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('oauth_error', $response->get_error_message());
        }

        $status_code = (int) wp_remote_retrieve_response_code($response);
        $body = (string) wp_remote_retrieve_body($response);
        $decoded = json_decode($body, true);

        if ($status_code < 200 || $status_code >= 300 || empty($decoded['access_token'])) {
            return new WP_Error('oauth_invalid', $decoded['error_description'] ?? 'Unable to fetch access token.');
        }

        return (string) $decoded['access_token'];
    }

    private function build_jwt(string $client_email, string $private_key): string|WP_Error
    {
        $now = time();
        $header = ['alg' => 'RS256', 'typ' => 'JWT'];
        $claims = [
            'iss' => $client_email,
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ];

        $header_encoded = $this->base64url_encode(wp_json_encode($header));
        $claims_encoded = $this->base64url_encode(wp_json_encode($claims));
        $signature_input = $header_encoded . '.' . $claims_encoded;

        $normalized_private_key = str_replace("\\n", "\n", $private_key);
        $signature = '';
        $sign_ok = openssl_sign($signature_input, $signature, $normalized_private_key, OPENSSL_ALGO_SHA256);
        if (! $sign_ok) {
            return new WP_Error('jwt_sign_failed', 'Unable to sign JWT. Check private key format.');
        }

        return $signature_input . '.' . $this->base64url_encode($signature);
    }

    private function base64url_encode(string $input): string
    {
        return rtrim(strtr(base64_encode($input), '+/', '-_'), '=');
    }
}

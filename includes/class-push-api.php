<?php

if (! defined('ABSPATH')) {
    exit;
}

class Flutterflow_Push_API
{
    private Flutterflow_Push_FCM_Service $fcm_service;
    private Flutterflow_Push_Failure_Logger $failure_logger;

    public function __construct(
        Flutterflow_Push_FCM_Service $fcm_service,
        Flutterflow_Push_Failure_Logger $failure_logger
    ) {
        $this->fcm_service = $fcm_service;
        $this->failure_logger = $failure_logger;
    }

    public function register(): void
    {
        add_action('rest_api_init', function (): void {
            register_rest_route('flutterflow-push/v1', '/token', [
                'methods' => 'POST',
                'permission_callback' => '__return_true',
                'callback' => [$this, 'save_token'],
            ]);

            register_rest_route('flutterflow-push/v1', '/test', [
                'methods' => 'POST',
                'permission_callback' => fn (): bool => current_user_can('manage_options'),
                'callback' => [$this, 'test_notification'],
            ]);
        });
    }

    public function save_token(WP_REST_Request $request): WP_REST_Response
    {
        $user_id = (int) $request->get_param('user_id');
        $token = sanitize_text_field((string) ($request->get_param('firebase_token') ?: $request->get_param('device_token')));
        $consumer_key = sanitize_text_field((string) $request->get_param('consumer_key'));
        $consumer_secret = sanitize_text_field((string) $request->get_param('consumer_secret'));

        if ($user_id <= 0) {
            return new WP_REST_Response(['success' => false, 'message' => 'user_id is required.'], 422);
        }

        if ($token === '') {
            return new WP_REST_Response(['success' => false, 'message' => 'firebase_token is required.'], 422);
        }

        if ($consumer_key === '' || $consumer_secret === '') {
            return new WP_REST_Response(['success' => false, 'message' => 'consumer_key and consumer_secret are required.'], 422);
        }

        $auth_result = $this->validate_api_credentials($consumer_key, $consumer_secret);
        if (! $auth_result['valid']) {
            return new WP_REST_Response(['success' => false, 'message' => 'Invalid consumer key or secret.'], 401);
        }

        if (! get_user_by('id', $user_id)) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Invalid user_id.',
            ], 404);
        }

        update_user_meta($user_id, 'flutterflow_device_token', $token);

        return new WP_REST_Response([
            'success' => true,
            'message' => 'Firebase token saved.',
            'user_id' => $user_id,
        ], 200);
    }

    public function test_notification(WP_REST_Request $request): WP_REST_Response
    {
        $token = sanitize_text_field((string) $request->get_param('device_token'));
        $title = sanitize_text_field((string) $request->get_param('title'));
        $message = sanitize_textarea_field((string) $request->get_param('message'));

        if ($token === '' || $title === '' || $message === '') {
            return new WP_REST_Response(['success' => false, 'message' => 'device_token, title, message are required.'], 422);
        }

        $result = $this->fcm_service->send_to_token($token, $title, $message, [
            'trigger' => 'manual_test',
            'sent_by' => (string) get_current_user_id(),
        ]);

        $status = $result['success'] ? 200 : 500;
        return new WP_REST_Response($result, $status);
    }

    private function validate_api_credentials(string $consumer_key, string $consumer_secret): array
    {
        global $wpdb;

        if (! isset($wpdb->prefix)) {
            return ['valid' => false, 'user_id' => 0];
        }

        $keys_table = $wpdb->prefix . 'woocommerce_api_keys';
        $key_hash = function_exists('wc_api_hash') ? wc_api_hash($consumer_key) : hash('sha256', $consumer_key);
        $secret_hash = function_exists('wc_api_hash') ? wc_api_hash($consumer_secret) : hash('sha256', $consumer_secret);

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT user_id, permissions FROM {$keys_table}
                WHERE (consumer_key = %s OR consumer_key = %s)
                  AND (consumer_secret = %s OR consumer_secret = %s)",
                $consumer_key,
                $key_hash,
                $consumer_secret,
                $secret_hash
            ),
            ARRAY_A
        );

        if (! is_array($row)) {
            return ['valid' => false, 'user_id' => 0];
        }

        $permission = (string) ($row['permissions'] ?? '');
        if (! in_array($permission, ['write', 'read_write'], true)) {
            return ['valid' => false, 'user_id' => 0];
        }

        return ['valid' => true, 'user_id' => (int) $row['user_id']];
    }
}

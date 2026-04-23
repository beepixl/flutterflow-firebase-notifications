<?php

if (! defined('ABSPATH')) {
    exit;
}

class Flutterflow_Push_Failure_Logger
{
    public static function table_name(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'flutterflow_push_failures';
    }

    public static function create_table(): void
    {
        global $wpdb;

        $table_name = self::table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NULL,
            order_id BIGINT UNSIGNED NULL,
            device_token TEXT NOT NULL,
            message_title VARCHAR(255) NULL,
            message_body TEXT NULL,
            http_status INT NULL,
            error_code VARCHAR(100) NULL,
            error_message TEXT NULL,
            payload_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY user_id (user_id),
            KEY order_id (order_id),
            KEY created_at (created_at)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    public function log_failure(array $data): void
    {
        global $wpdb;

        $wpdb->insert(
            self::table_name(),
            [
                'user_id' => $data['user_id'] ?? null,
                'order_id' => $data['order_id'] ?? null,
                'device_token' => (string) ($data['device_token'] ?? ''),
                'message_title' => $data['message_title'] ?? null,
                'message_body' => $data['message_body'] ?? null,
                'http_status' => $data['http_status'] ?? null,
                'error_code' => $data['error_code'] ?? null,
                'error_message' => $data['error_message'] ?? null,
                'payload_json' => isset($data['payload']) ? wp_json_encode($data['payload']) : null,
                'created_at' => current_time('mysql'),
            ],
            ['%d', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s']
        );
    }

    public function get_recent_failures(int $limit = 50): array
    {
        global $wpdb;

        $table_name = self::table_name();
        $prepared = $wpdb->prepare("SELECT * FROM {$table_name} ORDER BY id DESC LIMIT %d", $limit);

        return $wpdb->get_results($prepared, ARRAY_A) ?: [];
    }
}

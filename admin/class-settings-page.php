<?php

if (! defined('ABSPATH')) {
    exit;
}

class Flutterflow_Push_Settings_Page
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
        add_action('admin_menu', [$this, 'register_menu']);
        add_action('admin_post_flutterflow_push_save_settings', [$this, 'save_settings']);
        add_action('admin_post_flutterflow_push_send_test', [$this, 'send_test']);
    }

    public function register_menu(): void
    {
        add_menu_page(
            'Flutterflow Push',
            'Flutterflow Push',
            'manage_options',
            'flutterflow-push',
            [$this, 'render_page'],
            'dashicons-megaphone',
            58
        );
    }

    public function save_settings(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }

        check_admin_referer('flutterflow_push_save_settings');

        $project_id = sanitize_text_field((string) ($_POST['project_id'] ?? ''));
        $client_email = sanitize_email((string) ($_POST['client_email'] ?? ''));
        $private_key = sanitize_textarea_field((string) ($_POST['private_key'] ?? ''));
        $service_account_file = '';

        if (! empty($_FILES['service_account_file']['name'])) {
            if (! function_exists('wp_handle_upload')) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
            }

            $upload = wp_handle_upload($_FILES['service_account_file'], [
                'test_form' => false,
                'mimes' => ['json' => 'application/json'],
            ]);

            if (! empty($upload['error'])) {
                wp_safe_redirect(add_query_arg([
                    'page' => 'flutterflow-push',
                    'settings_error' => rawurlencode($upload['error']),
                ], admin_url('admin.php')));
                exit;
            }

            $service_account_file = (string) ($upload['file'] ?? '');
            $file_contents = $service_account_file !== '' && file_exists($service_account_file)
                ? file_get_contents($service_account_file)
                : false;
            $decoded = is_string($file_contents) ? json_decode($file_contents, true) : null;

            if (! is_array($decoded)) {
                wp_safe_redirect(add_query_arg([
                    'page' => 'flutterflow-push',
                    'settings_error' => rawurlencode('Uploaded file is not valid JSON.'),
                ], admin_url('admin.php')));
                exit;
            }

            $project_id = sanitize_text_field((string) ($decoded['project_id'] ?? $project_id));
            $client_email = sanitize_email((string) ($decoded['client_email'] ?? $client_email));
            $private_key = sanitize_textarea_field((string) ($decoded['private_key'] ?? $private_key));
        }

        $existing = get_option('flutterflow_push_fcm_config', []);
        update_option('flutterflow_push_fcm_config', [
            'project_id' => $project_id,
            'client_email' => $client_email,
            'private_key' => $private_key,
            'service_account_file' => $service_account_file !== '' ? $service_account_file : (string) ($existing['service_account_file'] ?? ''),
        ]);

        wp_safe_redirect(add_query_arg('settings_updated', '1', admin_url('admin.php?page=flutterflow-push')));
        exit;
    }

    public function send_test(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }

        check_admin_referer('flutterflow_push_send_test');

        $device_token = sanitize_text_field((string) ($_POST['device_token'] ?? ''));
        $title = sanitize_text_field((string) ($_POST['title'] ?? ''));
        $message = sanitize_textarea_field((string) ($_POST['message'] ?? ''));

        $result = $this->fcm_service->send_to_token($device_token, $title, $message, [
            'trigger' => 'admin_test_form',
            'sent_by' => (string) get_current_user_id(),
        ]);

        $args = ['page' => 'flutterflow-push'];
        $args['test_status'] = $result['success'] ? 'success' : 'failed';
        if (! $result['success']) {
            $args['test_error'] = rawurlencode((string) ($result['error'] ?? 'Unknown error'));
        }

        wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
        exit;
    }

    public function render_page(): void
    {
        $settings = get_option('flutterflow_push_fcm_config', []);
        $failures = $this->failure_logger->get_recent_failures(20);
        ?>
        <div class="wrap">
            <h1>Flutterflow Firebase Notifications</h1>

            <?php if (isset($_GET['settings_updated'])) : ?>
                <div class="notice notice-success is-dismissible"><p>Settings saved.</p></div>
            <?php endif; ?>
            <?php if (isset($_GET['settings_error'])) : ?>
                <div class="notice notice-error is-dismissible"><p><?php echo esc_html(urldecode((string) $_GET['settings_error'])); ?></p></div>
            <?php endif; ?>
            <?php if (isset($_GET['test_status'])) : ?>
                <div class="notice <?php echo esc_attr($_GET['test_status'] === 'success' ? 'notice-success' : 'notice-error'); ?> is-dismissible">
                    <p>
                        <?php echo esc_html($_GET['test_status'] === 'success' ? 'Test notification sent.' : 'Test notification failed: ' . urldecode((string) ($_GET['test_error'] ?? 'Unknown'))); ?>
                    </p>
                </div>
            <?php endif; ?>

            <h2>FCM Settings</h2>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data">
                <?php wp_nonce_field('flutterflow_push_save_settings'); ?>
                <input type="hidden" name="action" value="flutterflow_push_save_settings">
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="service_account_file">Service Account JSON</label></th>
                        <td>
                            <input name="service_account_file" id="service_account_file" type="file" accept=".json,application/json">
                            <?php if (! empty($settings['service_account_file'])) : ?>
                                <p class="description">Current file: <?php echo esc_html((string) $settings['service_account_file']); ?></p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="project_id">Project ID</label></th>
                        <td><input name="project_id" id="project_id" type="text" class="regular-text" value="<?php echo esc_attr((string) ($settings['project_id'] ?? '')); ?>"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="client_email">Client Email</label></th>
                        <td><input name="client_email" id="client_email" type="email" class="regular-text" value="<?php echo esc_attr((string) ($settings['client_email'] ?? '')); ?>"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="private_key">Private Key</label></th>
                        <td><textarea name="private_key" id="private_key" rows="10" class="large-text code"><?php echo esc_textarea((string) ($settings['private_key'] ?? '')); ?></textarea></td>
                    </tr>
                </table>
                <?php submit_button('Save Settings'); ?>
            </form>

            <hr>

            <h2>Test Notification</h2>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('flutterflow_push_send_test'); ?>
                <input type="hidden" name="action" value="flutterflow_push_send_test">
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="device_token">Device Token</label></th>
                        <td><textarea name="device_token" id="device_token" rows="3" class="large-text code"></textarea></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="title">Title</label></th>
                        <td><input name="title" id="title" type="text" class="regular-text" value="Test Notification"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="message">Message</label></th>
                        <td><textarea name="message" id="message" rows="3" class="large-text">Testing push notification from WordPress.</textarea></td>
                    </tr>
                </table>
                <?php submit_button('Send Test Notification'); ?>
            </form>

            <hr>

            <h2>Recent Failed Notifications</h2>
            <table class="widefat striped">
                <thead>
                <tr>
                    <th>ID</th>
                    <th>User</th>
                    <th>Order</th>
                    <th>Error Code</th>
                    <th>Error Message</th>
                    <th>Created At</th>
                </tr>
                </thead>
                <tbody>
                <?php if (empty($failures)) : ?>
                    <tr><td colspan="6">No failed notifications yet.</td></tr>
                <?php else : ?>
                    <?php foreach ($failures as $failure) : ?>
                        <tr>
                            <td><?php echo esc_html((string) $failure['id']); ?></td>
                            <td><?php echo esc_html((string) $failure['user_id']); ?></td>
                            <td><?php echo esc_html((string) $failure['order_id']); ?></td>
                            <td><?php echo esc_html((string) $failure['error_code']); ?></td>
                            <td><?php echo esc_html((string) $failure['error_message']); ?></td>
                            <td><?php echo esc_html((string) $failure['created_at']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
}
